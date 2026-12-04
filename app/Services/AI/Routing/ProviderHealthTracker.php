<?php

declare(strict_types=1);

namespace App\Services\AI\Routing;

use App\Models\AiModelCatalog;
use App\Models\AiProviderAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pelacak kesehatan per akun + per model, dengan circuit breaker ringan.
 *
 * Selain cooldown biasa, akun yang gagal berulang (>= 3) membuka circuit.
 * Saat cooldown habis, satu probe half-open diizinkan (dibatasi lock Cache)
 * agar akun yang pulih kembali tanpa menunggu tes manual.
 */
class ProviderHealthTracker
{
    private const FAILURE_THRESHOLD_OPEN = 3;

    private const OPEN_COOLDOWN_SECONDS = 90;

    public function isUsable(AiProviderAccount $account): bool
    {
        if (! $account->is_active || ! $account->is_valid) {
            return false;
        }
        if (in_array($account->health_status, ['invalid', 'disabled'], true)) {
            return false;
        }
        if ($account->isInCooldown()) {
            return false;
        }

        // Cooldown habis & circuit open → izinkan satu probe half-open.
        if ($account->circuitState() === 'open') {
            if (! $this->acquireProbeLock((int) $account->id)) {
                return false;
            }
            $account->update(['circuit_state' => 'half_open']);
        }

        return true;
    }

    public function recordSuccess(AiProviderAccount $account, ?AiModelCatalog $model = null, ?int $latencyMs = null): void
    {
        $avg = $this->movingAverageLatency($account->avg_latency_ms, $latencyMs);
        $account->update([
            'consecutive_failures' => 0,
            'cooldown_until' => null,
            'health_status' => 'healthy',
            'last_test_status' => 'ok',
            'circuit_state' => 'closed',
            'success_count' => (int) $account->success_count + 1,
            'last_success_at' => now(),
            'avg_latency_ms' => $avg,
        ]);
        if ($model) {
            $model->update([
                'failure_count' => 0,
                'last_error' => null,
                'last_validated_at' => now(),
            ]);
        }
    }

    /** @param array{category:string,retry_after_s:?float} $classification */
    public function recordFailure(AiProviderAccount $account, ?AiModelCatalog $model, array $classification, string $rawMessage = ''): void
    {
        $category = (string) ($classification['category'] ?? AiErrorClassifier::CAT_UNKNOWN);
        $retryAfter = $classification['retry_after_s'] ?? null;

        $failures = (int) $account->consecutive_failures + 1;
        $patch = [
            'consecutive_failures' => $failures,
            'failure_count' => (int) $account->failure_count + 1,
            'last_failure_at' => now(),
        ];

        switch ($category) {
            case AiErrorClassifier::CAT_AUTH:
                $patch['is_valid'] = false;
                $patch['health_status'] = 'invalid';
                $patch['last_test_status'] = 'auth_error';
                $patch['last_test_message'] = 'API key tidak valid atau revoked (otomatis ditandai).';
                $patch['circuit_state'] = 'closed'; // invalid, bukan circuit; is_valid=false sudah memblokir.
                break;
            case AiErrorClassifier::CAT_QUOTA:
            case AiErrorClassifier::CAT_RATE_LIMIT_ACCOUNT:
            case AiErrorClassifier::CAT_RATE_LIMIT_MODEL:
                $patch['health_status'] = 'rate_limited';
                $patch['cooldown_until'] = now()->addSeconds((int) ($retryAfter ?? 60));
                break;
            case AiErrorClassifier::CAT_SERVER:
                $patch['health_status'] = $failures >= 3 ? 'unavailable' : 'degraded';
                $patch['cooldown_until'] = now()->addSeconds((int) ($retryAfter ?? 30));
                if ($failures >= self::FAILURE_THRESHOLD_OPEN) {
                    $this->openCircuit($patch, $failures);
                }
                break;
            case AiErrorClassifier::CAT_TIMEOUT:
            case AiErrorClassifier::CAT_NETWORK:
                $patch['health_status'] = $failures >= 3 ? 'degraded' : ($account->health_status ?? 'unknown');
                $patch['cooldown_until'] = now()->addSeconds(15);
                if ($failures >= self::FAILURE_THRESHOLD_OPEN) {
                    $this->openCircuit($patch, $failures);
                }
                break;
            case AiErrorClassifier::CAT_MODEL_NOT_FOUND:
                $patch['health_status'] = $account->health_status ?? 'unknown';
                break;
            default:
                $patch['health_status'] = $failures >= 5 ? 'degraded' : ($account->health_status ?? 'unknown');
                if ($failures >= self::FAILURE_THRESHOLD_OPEN) {
                    $this->openCircuit($patch, $failures);
                }
                break;
        }

        $account->update($patch);

        if ($model) {
            $modelPatch = ['failure_count' => (int) $model->failure_count + 1];
            if (in_array($category, [AiErrorClassifier::CAT_MODEL_NOT_FOUND, AiErrorClassifier::CAT_CONTEXT_LIMIT], true)) {
                // Model terbukti tak cocok → nonaktifkan agar tak dipilih terus.
                $modelPatch['is_enabled'] = false;
                $modelPatch['last_error'] = $category === AiErrorClassifier::CAT_MODEL_NOT_FOUND
                    ? 'Model tidak ditemukan / tidak mendukung generate (otomatis dinonaktifkan).'
                    : 'Model menolak konteks (otomatis dinonaktifkan untuk request serupa).';
            } else {
                $modelPatch['last_error'] = mb_substr($rawMessage !== '' ? $rawMessage : $category, 0, 500);
            }
            $model->update($modelPatch);
        }

        Log::warning('AI health: failure recorded', [
            'user_id' => $account->user_id,
            'provider' => (string) ($account->provider->value ?? $account->provider),
            'account_id' => $account->id,
            'model' => $model?->model_id,
            'category' => $category,
            'failures' => $failures,
            'circuit_state' => $patch['circuit_state'] ?? $account->circuit_state,
        ]);
    }

    public function resetAccount(AiProviderAccount $account): void
    {
        $account->update([
            'consecutive_failures' => 0,
            'cooldown_until' => null,
            'health_status' => 'unknown',
            'is_valid' => true,
            'circuit_state' => 'closed',
            'circuit_opened_at' => null,
            'last_test_status' => 'unknown',
        ]);
    }

    /** @param array<string, mixed> $patch */
    private function openCircuit(array &$patch, int $failures): void
    {
        // Cooldown makin panjang seiring kegagalan berulang agar tidak probe berlebihan.
        $window = min(self::OPEN_COOLDOWN_SECONDS * 2, self::OPEN_COOLDOWN_SECONDS + ($failures - self::FAILURE_THRESHOLD_OPEN) * 30);
        $patch['circuit_state'] = 'open';
        $patch['circuit_opened_at'] = now();
        $patch['cooldown_until'] = now()->addSeconds($window);
    }

    /** Satu probe per akun: lock Cache membatasi agar tidak thundering herd. */
    private function acquireProbeLock(int $accountId): bool
    {
        $lock = Cache::lock('ai:circuit:probe:'.$accountId, 10);
        $acquired = (bool) $lock->get();
        if (! $acquired) {
            return false;
        }
        $lock->release();

        return true;
    }

    private function movingAverageLatency(?int $previous, ?int $newSample): ?int
    {
        if ($newSample === null) {
            return $previous;
        }
        if ($previous === null) {
            return $newSample;
        }

        return (int) round(($previous + $newSample) / 2);
    }
}
