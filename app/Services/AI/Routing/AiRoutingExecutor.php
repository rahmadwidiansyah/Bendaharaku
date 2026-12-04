<?php

declare(strict_types=1);

namespace App\Services\AI\Routing;

use App\DTO\AgentTurn;
use App\DTO\AIParseResult;
use App\DTO\AIParseResultMulti;
use App\Enums\AiProvider;
use App\Exceptions\AiProviderException;
use App\Exceptions\AiRoutingExhaustedException;
use App\Models\AiModelCatalog;
use App\Models\AiProviderAccount;
use App\Models\AiRoutingPreference;
use App\Models\User;
use App\Services\AI\AiProviderFactory;
use Illuminate\Support\Facades\Log;

/**
 * Eksekutor routing: coba kandidat berurutan dengan batas ketat.
 * - Batas kandidat unik per pesan (default 8, retry tidak dihitung) + batas waktu total (70s).
 * - Retry same-pair hanya untuk timeout/server/network (1x + backoff+jitter), dibatasi 2x max_attempts HTTP call.
 * - Kandidat disebar lintas akun oleh ModelResolver; akun yang masuk cooldown langsung dilewati.
 * - NEXT_ACCOUNT/NEXT_PROVIDER skip sisa kandidat akun/provider tsb.
 * - PERMANENT (request invalid) hentikan semua.
 * - Tidak menimbulkan efek samping bisnis (hanya AI generation); caller yang simpan draft/log sekali.
 */
class AiRoutingExecutor
{
    public const TOTAL_BUDGET_SECONDS = 70;

    private ProviderConcurrencyGuard $concurrency;

    public function __construct(
        private AiProviderFactory $factory,
        private ProviderHealthTracker $health,
        private ModelResolver $resolver,
        ?ProviderConcurrencyGuard $concurrency = null,
    ) {
        $this->concurrency = $concurrency ?? new ProviderConcurrencyGuard;
    }

    /**
     * Akuisisi slot konkurensi per akun untuk satu kandidat (termasuk retry same-pair).
     * Akun virtual (id=0) selalu lolos; cap RPM proaktif dibaca dari metadata akun.
     *
     * @return int|null index slot; null bila akun sibuk / cap RPM tercapai.
     */
    private function acquireAccountSlot(AiProviderAccount $account): ?int
    {
        if (! $this->concurrency->rpmAllows($account)) {
            return null;
        }

        return $this->concurrency->acquire($account, $this->concurrency->concurrencyLimit($account));
    }

    /**
     * Eksekusi parseTransaction lintas kandidat.
     *
     * @param  callable(AiProviderAccount, string $model, AiProvider $provider): AIParseResult  $attempt
     * @return array{result:AIParseResult, routing:array}
     *
     * @throws AiProviderException jika semua kandidat habis
     */
    public function executeParse(User $user, callable $attempt, ?AiRoutingPreference $routing = null, ?callable $sleepFn = null): array
    {
        $sleepFn ??= fn (float $seconds) => usleep((int) round($seconds * 1_000_000));
        $routing ??= AiRoutingPreference::where('user_id', $user->id)->first();
        $maxAttempts = max(1, min(12, (int) ($routing?->max_attempts ?? 8)));

        $resolved = $this->resolver->resolve($user, $routing);
        $candidates = $resolved['candidates'];
        $traceId = (string) \Str::uuid();
        $started = microtime(true);
        $attempts = [];
        $failures = [];
        $skippedAccounts = [];
        $skippedProviders = [];
        $tried = 0; // kandidat unik (dibatasi max_attempts)
        $calls = 0; // HTTP call aktual (termasuk retry same-pair)
        $maxCalls = $maxAttempts * 2;

        if ($candidates === []) {
            throw $this->exhausted(
                'Tidak ada kandidat model yang layak (semua akun cooldown/invalid atau terfilter kebijakan).',
                $traceId,
                $attempts,
                $failures,
                $resolved['skipped'] ?? [],
                $started,
                'no_candidates',
            );
        }

        foreach ($candidates as $index => $candidate) {
            /** @var AiProviderAccount $account */
            $account = $candidate['account'];
            /** @var AiProvider $provider */
            $provider = $candidate['provider'];
            $modelId = (string) $candidate['model_id'];
            /** @var AiModelCatalog|string|null $catalogOrId */
            $catalogOrId = $candidate['model'];
            $catalog = $catalogOrId instanceof AiModelCatalog ? $catalogOrId : null;
            // Akun virtual id=0 tidak punya baris DB — buat objek katalog virtual untuk health tracking (no-op).
            if ($catalog === null && is_string($catalogOrId)) {
                $catalog = null;
            }

            if (isset($skippedAccounts[$account->id]) || isset($skippedProviders[$provider->value])) {
                $attempts[] = $this->attemptRecord($provider, $account, $modelId, 0, 'SKIPPED', 'dilewati (akun/provider sudah dinyatakan habis)', $index);

                continue;
            }
            if ($tried >= $maxAttempts) {
                break;
            }
            if ((microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                $failures[] = ['provider' => $provider->value, 'account_id' => $account->id, 'model' => $modelId, 'category' => 'TIMEOUT', 'message' => 'Batas waktu routing total tercapai.'];
                break;
            }

            $slot = $this->acquireAccountSlot($account);
            if ($slot === null) {
                $attempts[] = $this->attemptRecord($provider, $account, $modelId, 0, 'CONCURRENCY', 'Akun sibuk (konkurensi penuh / cap RPM) — dicoba kandidat lain.', $index);
                $skippedAccounts[$account->id] = true;

                continue;
            }
            $tried++;
            $accountCoolingDown = false;
            // Percobaan pertama + maksimal 1 retry same-pair untuk retryable.
            // Retry tidak menghabiskan jatah kandidat (max_attempts), hanya jatah HTTP call.
            $retriesLeft = 1;
            $attemptNo = 0;
            while (true) {
                if ($calls >= $maxCalls || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                    $this->concurrency->release($account, $slot);
                    break 2;
                }
                $calls++;
                $attemptNo++;
                $t0 = microtime(true);
                try {
                    // Akun virtual: api_key dari .env (AiAccountManager pattern).
                    $result = $attempt($account, $modelId, $provider);
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, 'OK', null, $index, $attemptNo);
                    if ($account->id > 0) {
                        $this->health->recordSuccess($account->fresh(), $catalog?->exists ? $catalog->fresh() : null, $latency);
                    }
                    $routingMeta = [
                        'trace_id' => $traceId,
                        'selected_provider' => $provider->value,
                        'selected_account_id' => $account->id,
                        'selected_account_alias' => $account->alias ?? null,
                        'selected_model' => $modelId,
                        'selection_method' => $candidate['source'] ?? 'unknown',
                        'resolver_method' => $resolved['method'] ?? 'unknown',
                        'attempt_count' => $calls,
                        'fallback_from' => isset($failures[count($failures) - 1])
                            ? ($failures[count($failures) - 1]['provider'].'/'.$failures[count($failures) - 1]['model'])
                            : null,
                        'fallback_to' => $provider->value.'/'.$modelId,
                        'fallback_reason' => $failures !== [] ? ($failures[count($failures) - 1]['category'] ?? null) : null,
                        'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                        'attempts' => $attempts,
                        'failures' => $failures,
                        'skipped' => $resolved['skipped'] ?? [],
                        'final_status' => 'success',
                    ];

                    $this->concurrency->release($account, $slot);

                    return ['result' => $result, 'routing' => $routingMeta];
                } catch (\Throwable $e) {
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $classified = AiErrorClassifier::classify($e);
                    $category = $classified['category'];
                    $action = $classified['action'];
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, $category, $classified['safe_message'], $index, $attemptNo);
                    $failures[] = ['provider' => $provider->value, 'account_id' => $account->id, 'model' => $modelId, 'category' => $category, 'action' => $action, 'message' => $classified['safe_message']];
                    if ($account->id > 0) {
                        $freshAccount = $account->fresh();
                        $this->health->recordFailure($freshAccount, $catalog?->exists ? $catalog->fresh() : null, $classified, $e->getMessage());
                        if (! $this->health->isUsable($freshAccount)) {
                            // Akun masuk cooldown: jangan coba model lain di akun yang sama.
                            $accountCoolingDown = true;
                        }
                    }

                    Log::warning('AI routing: attempt failed', [
                        'trace_id' => $traceId,
                        'user_id' => $user->id,
                        'provider' => $provider->value,
                        'account_id' => $account->id,
                        'model' => $modelId,
                        'category' => $category,
                        'action' => $action,
                        'attempt' => $attemptNo,
                    ]);

                    if ($action === AiErrorClassifier::ACTION_PERMANENT) {
                        // Request invalid: hentikan semua, jangan habiskan kandidat.
                        $this->concurrency->release($account, $slot);
                        throw $this->exhausted(
                            $classified['safe_message'].' (tidak dicoba ke kandidat lain).',
                            $traceId,
                            $attempts,
                            $failures,
                            $resolved['skipped'] ?? [],
                            $started,
                            'permanent',
                        );
                    }
                    if ($action === AiErrorClassifier::ACTION_NEXT_PROVIDER) {
                        $skippedProviders[$provider->value] = true;
                        break;
                    }
                    if ($action === AiErrorClassifier::ACTION_NEXT_ACCOUNT) {
                        $skippedAccounts[$account->id] = true;
                        break;
                    }
                    if ($action === AiErrorClassifier::ACTION_RETRY_SAME && $classified['retryable'] && $retriesLeft > 0) {
                        $retriesLeft--;
                        $delay = $this->backoffSeconds($attemptNo, $classified['retry_after_s']);
                        $sleepFn($delay);

                        continue;
                    }
                    // NEXT_MODEL atau retry habis → kandidat berikutnya.
                    break;
                }
            }

            $this->concurrency->release($account, $slot);
            if ($accountCoolingDown) {
                $skippedAccounts[$account->id] = true;
            }
        }

        $summary = implode('; ', array_map(fn ($f) => ($f['provider'] ?? '?').'/'.($f['model'] ?? '?').':'.$f['category'], array_slice($failures, 0, 5)));
        Log::error('AI routing: exhausted', ['trace_id' => $traceId, 'user_id' => $user->id, 'attempts' => $calls, 'failures' => $failures]);

        throw $this->exhausted(
            'Semua kandidat AI gagal ('.$calls.' percobaan'.($summary !== '' ? ': '.$summary : '').').',
            $traceId,
            $attempts,
            $failures,
            $resolved['skipped'] ?? [],
            $started,
        );
    }

    /**
     * Eksekusi parseMultiTransaction lintas kandidat (dipakai MultiTransactionProcessor).
     *
     * @param  callable(AiProviderAccount, string $model, AiProvider $provider): AIParseResultMulti  $attempt
     * @return array{result:AIParseResultMulti, routing:array}
     *
     * @throws AiProviderException jika semua kandidat habis
     */
    public function executeMulti(User $user, callable $attempt, ?AiRoutingPreference $routing = null, ?callable $sleepFn = null): array
    {
        $sleepFn ??= fn (float $seconds) => usleep((int) round($seconds * 1_000_000));
        $routing ??= AiRoutingPreference::where('user_id', $user->id)->first();
        $maxAttempts = max(1, min(12, (int) ($routing?->max_attempts ?? 8)));

        $resolved = $this->resolver->resolve($user, $routing);
        $candidates = $resolved['candidates'];
        $traceId = (string) \Str::uuid();
        $started = microtime(true);
        $attempts = [];
        $failures = [];
        $skippedAccounts = [];
        $skippedProviders = [];
        $tried = 0; // kandidat unik
        $calls = 0; // HTTP call aktual (termasuk retry)
        $maxCalls = $maxAttempts * 2;

        if ($candidates === []) {
            throw $this->exhausted(
                'Tidak ada kandidat model yang layak untuk multi-transaksi.',
                $traceId,
                $attempts,
                $failures,
                $resolved['skipped'] ?? [],
                $started,
                'no_candidates',
            );
        }

        foreach ($candidates as $index => $candidate) {
            $account = $candidate['account'];
            $provider = $candidate['provider'];
            $modelId = (string) $candidate['model_id'];
            $catalog = $candidate['model'] instanceof AiModelCatalog ? $candidate['model'] : null;

            if (isset($skippedAccounts[$account->id]) || isset($skippedProviders[$provider->value])) {
                continue;
            }
            if ($tried >= $maxAttempts || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                break;
            }
            $slot = $this->acquireAccountSlot($account);
            if ($slot === null) {
                $attempts[] = $this->attemptRecord($provider, $account, $modelId, 0, 'CONCURRENCY', 'Akun sibuk (konkurensi penuh / cap RPM) — dicoba kandidat lain.', $index);
                $skippedAccounts[$account->id] = true;

                continue;
            }
            $tried++;
            $accountCoolingDown = false;
            $retriesLeft = 1;
            $attemptNo = 0;
            while (true) {
                if ($calls >= $maxCalls || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                    $this->concurrency->release($account, $slot);
                    break 2;
                }
                $calls++;
                $attemptNo++;
                $t0 = microtime(true);
                try {
                    $result = $attempt($account, $modelId, $provider);
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, 'OK', null, $index, $attemptNo);
                    if ($account->id > 0) {
                        $this->health->recordSuccess($account->fresh(), $catalog?->exists ? $catalog->fresh() : null, $latency);
                    }

                    $this->concurrency->release($account, $slot);

                    return ['result' => $result, 'routing' => [
                        'trace_id' => $traceId,
                        'selected_provider' => $provider->value,
                        'selected_account_id' => $account->id,
                        'selected_account_alias' => $account->alias ?? null,
                        'selected_model' => $modelId,
                        'selection_method' => $candidate['source'] ?? 'unknown',
                        'resolver_method' => $resolved['method'] ?? 'unknown',
                        'attempt_count' => $calls,
                        'fallback_from' => isset($failures[count($failures) - 1])
                            ? ($failures[count($failures) - 1]['provider'].'/'.$failures[count($failures) - 1]['model'])
                            : null,
                        'fallback_to' => $provider->value.'/'.$modelId,
                        'fallback_reason' => $failures !== [] ? ($failures[count($failures) - 1]['category'] ?? null) : null,
                        'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                        'attempts' => $attempts,
                        'failures' => $failures,
                        'skipped' => $resolved['skipped'] ?? [],
                        'final_status' => 'success',
                    ]];
                } catch (\Throwable $e) {
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $classified = AiErrorClassifier::classify($e);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, $classified['category'], $classified['safe_message'], $index, $attemptNo);
                    $failures[] = ['provider' => $provider->value, 'account_id' => $account->id, 'model' => $modelId, 'category' => $classified['category'], 'action' => $classified['action']];
                    if ($account->id > 0) {
                        $freshAccount = $account->fresh();
                        $this->health->recordFailure($freshAccount, $catalog?->exists ? $catalog->fresh() : null, $classified, $e->getMessage());
                        if (! $this->health->isUsable($freshAccount)) {
                            $accountCoolingDown = true;
                        }
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_PERMANENT) {
                        $this->concurrency->release($account, $slot);
                        throw $this->exhausted(
                            $classified['safe_message'].' (tidak dicoba ke kandidat lain).',
                            $traceId,
                            $attempts,
                            $failures,
                            $resolved['skipped'] ?? [],
                            $started,
                            'permanent',
                        );
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_PROVIDER) {
                        $skippedProviders[$provider->value] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_ACCOUNT) {
                        $skippedAccounts[$account->id] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_RETRY_SAME && $classified['retryable'] && $retriesLeft > 0) {
                        $retriesLeft--;
                        $sleepFn($this->backoffSeconds($attemptNo, $classified['retry_after_s']));

                        continue;
                    }
                    break;
                }
            }

            $this->concurrency->release($account, $slot);
            if ($accountCoolingDown) {
                $skippedAccounts[$account->id] = true;
            }
        }
        throw $this->exhausted(
            'Semua kandidat multi-transaksi gagal ('.$calls.' percobaan).',
            $traceId,
            $attempts,
            $failures,
            $resolved['skipped'] ?? [],
            $started,
        );
    }

    /**
     * Eksekusi generateText lintas kandidat (untuk budget/laporan/evidence).
     *
     * @param  callable(AiProviderAccount, string $model, AiProvider $provider): string  $attempt
     * @return array{text:string, routing:array}
     */
    public function executeText(User $user, callable $attempt, ?AiRoutingPreference $routing = null, ?callable $sleepFn = null): array
    {
        $resolved = $this->resolver->resolve($user, $routing);
        $candidates = $resolved['candidates'];
        $traceId = (string) \Str::uuid();
        $started = microtime(true);
        $maxAttempts = max(1, min(12, (int) ($routing?->max_attempts ?? 8)));
        $attempts = [];
        $failures = [];
        $skippedAccounts = [];
        $skippedProviders = [];
        $tried = 0; // kandidat unik
        $calls = 0; // HTTP call aktual (termasuk retry)
        $maxCalls = $maxAttempts * 2;
        $sleepFn ??= fn (float $s) => usleep((int) round($s * 1_000_000));

        if ($candidates === []) {
            throw $this->exhausted(
                'Tidak ada kandidat model yang layak.',
                $traceId,
                $attempts,
                $failures,
                $resolved['skipped'] ?? [],
                $started,
                'no_candidates',
            );
        }

        foreach ($candidates as $index => $candidate) {
            $account = $candidate['account'];
            $provider = $candidate['provider'];
            $modelId = (string) $candidate['model_id'];
            if (isset($skippedAccounts[$account->id]) || isset($skippedProviders[$provider->value])) {
                continue;
            }
            if ($tried >= $maxAttempts || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                break;
            }
            $slot = $this->acquireAccountSlot($account);
            if ($slot === null) {
                $attempts[] = $this->attemptRecord($provider, $account, $modelId, 0, 'CONCURRENCY', 'Akun sibuk (konkurensi penuh / cap RPM) — dicoba kandidat lain.', $index);
                $skippedAccounts[$account->id] = true;

                continue;
            }
            $tried++;
            $accountCoolingDown = false;
            $retriesLeft = 1;
            $attemptNo = 0;
            while (true) {
                if ($calls >= $maxCalls || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                    $this->concurrency->release($account, $slot);
                    break 2;
                }
                $calls++;
                $attemptNo++;
                $t0 = microtime(true);
                try {
                    $text = $attempt($account, $modelId, $provider);
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, 'OK', null, $index, $attemptNo);
                    if ($account->id > 0) {
                        $this->health->recordSuccess($account->fresh(), null);
                    }

                    $this->concurrency->release($account, $slot);

                    return ['text' => $text, 'routing' => [
                        'trace_id' => $traceId,
                        'selected_provider' => $provider->value,
                        'selected_account_id' => $account->id,
                        'selected_model' => $modelId,
                        'attempt_count' => $calls,
                        'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                        'attempts' => $attempts,
                        'failures' => $failures,
                        'final_status' => 'success',
                    ]];
                } catch (\Throwable $e) {
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $classified = AiErrorClassifier::classify($e);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, $classified['category'], $classified['safe_message'], $index, $attemptNo);
                    $failures[] = ['provider' => $provider->value, 'account_id' => $account->id, 'model' => $modelId, 'category' => $classified['category'], 'action' => $classified['action']];
                    if ($account->id > 0) {
                        $freshAccount = $account->fresh();
                        $this->health->recordFailure($freshAccount, null, $classified, $e->getMessage());
                        if (! $this->health->isUsable($freshAccount)) {
                            $accountCoolingDown = true;
                        }
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_PERMANENT) {
                        $this->concurrency->release($account, $slot);
                        throw $this->exhausted(
                            $classified['safe_message'],
                            $traceId,
                            $attempts,
                            $failures,
                            $resolved['skipped'] ?? [],
                            $started,
                            'permanent',
                        );
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_PROVIDER) {
                        $skippedProviders[$provider->value] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_ACCOUNT) {
                        $skippedAccounts[$account->id] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_RETRY_SAME && $classified['retryable'] && $retriesLeft > 0) {
                        $retriesLeft--;
                        $sleepFn($this->backoffSeconds($attemptNo, $classified['retry_after_s']));

                        continue;
                    }
                    break;
                }
            }

            $this->concurrency->release($account, $slot);
            if ($accountCoolingDown) {
                $skippedAccounts[$account->id] = true;
            }
        }
        throw $this->exhausted(
            'Semua kandidat generateText gagal ('.$calls.' percobaan).',
            $traceId,
            $attempts,
            $failures,
            $resolved['skipped'] ?? [],
            $started,
        );
    }

    /**
     * Eksekusi agent loop lintas kandidat yang mendukung tool-calling.
     *
     * Closure $attempt menjalankan SATU loop agent penuh untuk kandidat tsb.
     * Jika kandidat gagal mid-loop, executor pindah kandidat dan loop diulang
     * dari messages awal (tool read-only, aman).
     *
     * @param  callable(AiProviderAccount, string $model, AiProvider $provider): AgentTurn  $attempt
     * @return array{turn:AgentTurn, routing:array}
     *
     * @throws AiProviderException jika semua kandidat habis
     */
    public function executeAgent(User $user, callable $attempt, ?AiRoutingPreference $routing = null, ?callable $sleepFn = null): array
    {
        $sleepFn ??= fn (float $seconds) => usleep((int) round($seconds * 1_000_000));
        $routing ??= AiRoutingPreference::where('user_id', $user->id)->first();
        $maxAttempts = max(1, min(12, (int) ($routing?->max_attempts ?? 8)));

        $resolved = $this->resolver->resolve($user, $routing, true);
        $candidates = $resolved['candidates'];
        $traceId = (string) \Str::uuid();
        $started = microtime(true);
        $attempts = [];
        $failures = [];
        $skippedAccounts = [];
        $skippedProviders = [];
        $tried = 0;
        $calls = 0;
        $maxCalls = $maxAttempts * 2;

        if ($candidates === []) {
            throw $this->exhausted(
                'Tidak ada kandidat model yang mendukung tool-calling.',
                $traceId,
                $attempts,
                $failures,
                $resolved['skipped'] ?? [],
                $started,
                'no_candidates',
            );
        }

        foreach ($candidates as $index => $candidate) {
            /** @var AiProviderAccount $account */
            $account = $candidate['account'];
            /** @var AiProvider $provider */
            $provider = $candidate['provider'];
            $modelId = (string) $candidate['model_id'];
            /** @var AiModelCatalog|string|null $catalogOrId */
            $catalogOrId = $candidate['model'];
            $catalog = $catalogOrId instanceof AiModelCatalog ? $catalogOrId : null;

            if (isset($skippedAccounts[$account->id]) || isset($skippedProviders[$provider->value])) {
                continue;
            }
            if ($tried >= $maxAttempts || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                break;
            }

            $slot = $this->acquireAccountSlot($account);
            if ($slot === null) {
                $attempts[] = $this->attemptRecord($provider, $account, $modelId, 0, 'CONCURRENCY', 'Akun sibuk (konkurensi penuh / cap RPM) — dicoba kandidat lain.', $index);
                $skippedAccounts[$account->id] = true;

                continue;
            }
            $tried++;
            $accountCoolingDown = false;
            $retriesLeft = 1;
            $attemptNo = 0;

            while (true) {
                if ($calls >= $maxCalls || (microtime(true) - $started) > self::TOTAL_BUDGET_SECONDS) {
                    $this->concurrency->release($account, $slot);
                    break 2;
                }
                $calls++;
                $attemptNo++;
                $t0 = microtime(true);

                try {
                    $turn = $attempt($account, $modelId, $provider);
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, 'OK', null, $index, $attemptNo);
                    if ($account->id > 0) {
                        $this->health->recordSuccess($account->fresh(), $catalog?->exists ? $catalog->fresh() : null, $latency);
                    }

                    $this->concurrency->release($account, $slot);

                    return ['turn' => $turn, 'routing' => [
                        'trace_id' => $traceId,
                        'selected_provider' => $provider->value,
                        'selected_account_id' => $account->id,
                        'selected_model' => $modelId,
                        'attempt_count' => $calls,
                        'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                        'attempts' => $attempts,
                        'failures' => $failures,
                        'final_status' => 'success',
                    ]];
                } catch (\Throwable $e) {
                    $latency = (int) round((microtime(true) - $t0) * 1000);
                    $classified = AiErrorClassifier::classify($e);
                    $attempts[] = $this->attemptRecord($provider, $account, $modelId, $latency, $classified['category'], $classified['safe_message'], $index, $attemptNo);
                    $failures[] = ['provider' => $provider->value, 'account_id' => $account->id, 'model' => $modelId, 'category' => $classified['category'], 'action' => $classified['action']];

                    if ($account->id > 0) {
                        $freshAccount = $account->fresh();
                        $this->health->recordFailure($freshAccount, $catalog?->exists ? $catalog->fresh() : null, $classified, $e->getMessage());
                        if (! $this->health->isUsable($freshAccount)) {
                            $accountCoolingDown = true;
                        }
                    }

                    if ($classified['action'] === AiErrorClassifier::ACTION_PERMANENT) {
                        $this->concurrency->release($account, $slot);
                        throw $this->exhausted(
                            $classified['safe_message'],
                            $traceId,
                            $attempts,
                            $failures,
                            $resolved['skipped'] ?? [],
                            $started,
                            'permanent',
                        );
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_PROVIDER) {
                        $skippedProviders[$provider->value] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_NEXT_ACCOUNT) {
                        $skippedAccounts[$account->id] = true;
                        break;
                    }
                    if ($classified['action'] === AiErrorClassifier::ACTION_RETRY_SAME && $classified['retryable'] && $retriesLeft > 0) {
                        $retriesLeft--;
                        $sleepFn($this->backoffSeconds($attemptNo, $classified['retry_after_s']));

                        continue;
                    }
                    break;
                }
            }

            $this->concurrency->release($account, $slot);
            if ($accountCoolingDown) {
                $skippedAccounts[$account->id] = true;
            }
        }

        throw $this->exhausted(
            'Semua kandidat agent gagal ('.$calls.' percobaan).',
            $traceId,
            $attempts,
            $failures,
            $resolved['skipped'] ?? [],
            $started,
        );
    }

    private function exhausted(
        string $message,
        string $traceId,
        array $attempts,
        array $failures,
        array $skipped,
        float $started,
        string $finalStatus = 'failed',
    ): AiRoutingExhaustedException {
        $lastFailure = $failures !== [] ? $failures[array_key_last($failures)] : [];

        return new AiRoutingExhaustedException('ai-router', $message, [
            'trace_id' => $traceId,
            'attempts' => $attempts,
            'failures' => $failures,
            'skipped' => $skipped,
            'fallback_from' => $lastFailure !== [] ? ($lastFailure['provider'].'/'.$lastFailure['model']) : null,
            'fallback_reason' => $lastFailure['category'] ?? $finalStatus,
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            'final_status' => $finalStatus,
        ]);
    }

    private function backoffSeconds(int $attemptNo, ?float $retryAfter): float
    {
        if ($retryAfter !== null && $retryAfter > 0) {
            return min($retryAfter, 2.0);
        }
        // Exponential backoff kecil + jitter agar tidak thundering herd, tetap dalam budget chat.
        $base = 0.2 * (2 ** max(0, $attemptNo - 1)); // 0.2s, 0.4s
        $jitter = mt_rand(0, 100) / 1000.0;

        return min(1.0, $base + $jitter);
    }

    private function attemptRecord(AiProvider $provider, AiProviderAccount $account, string $model, int $latencyMs, string $category, ?string $message, int $index, int $attemptNo = 1): array
    {
        return [
            'provider' => $provider->value,
            'account_id' => $account->id,
            'account_alias' => $account->alias ?? null,
            'model' => $model,
            'latency_ms' => $latencyMs,
            'category' => $category,
            'message' => $message,
            'fallback_index' => $index,
            'attempt' => $attemptNo,
        ];
    }
}
