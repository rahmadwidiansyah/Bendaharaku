<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Satu pintu pencatatan pemakaian token AI.
 *
 * Sebelumnya hanya AIManager dan MultiTransactionProcessor yang menulis
 * ai_usage_logs; percakapan assistant, evidence, budget, dan laporan bulanan
 * tidak tercatat sehingga biaya dan volume token undercount. Semua jalur
 * sekarang memakai logger ini.
 */
class AiUsageLogger
{
    /**
     * @param  array<string, mixed>  $routing  metadata dari AiRoutingExecutor
     * @param  array{prompt?:int, completion?:int, total?:int}  $usage
     */
    public function log(User $user, array $routing, array $usage): void
    {
        $total = (int) ($usage['total'] ?? 0);
        if ($total <= 0) {
            return;
        }

        $provider = (string) ($routing['selected_provider'] ?? 'unknown');
        $model = (string) ($routing['selected_model'] ?? 'unknown');

        try {
            AiUsageLog::create([
                'user_id' => $user->id,
                'provider' => $provider,
                'model' => $model,
                'account_id' => ((int) ($routing['selected_account_id'] ?? 0)) > 0
                    ? (int) $routing['selected_account_id']
                    : null,
                'trace_id' => $routing['trace_id'] ?? null,
                'attempt_count' => (int) ($routing['attempt_count'] ?? 1),
                'selection_method' => $routing['selection_method'] ?? null,
                'prompt_tokens' => (int) ($usage['prompt'] ?? 0),
                'completion_tokens' => (int) ($usage['completion'] ?? 0),
                'total_tokens' => $total,
                'cost_usd' => $this->estimateCost($provider, $model, $usage),
            ]);
        } catch (Throwable $e) {
            // Logging tidak boleh menggagalkan alur bisnis.
            Log::warning('AiUsageLogger: gagal menulis usage log', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Estimasi biaya memakai tarif per provider/model dari config (USD per 1 juta token). */
    private function estimateCost(string $provider, string $model, array $usage): ?float
    {
        $rates = config('bendaharaku.ai.pricing.'.$provider);
        if (! is_array($rates)) {
            return null;
        }

        $modelRates = $rates['models'][$model] ?? null;
        $input = (float) ($modelRates['input'] ?? $rates['input'] ?? 0.0);
        $output = (float) ($modelRates['output'] ?? $rates['output'] ?? 0.0);

        if ($input <= 0.0 && $output <= 0.0) {
            return null;
        }

        $prompt = (int) ($usage['prompt'] ?? 0);
        $completion = (int) ($usage['completion'] ?? 0);

        return round(($prompt / 1_000_000) * $input + ($completion / 1_000_000) * $output, 8);
    }
}
