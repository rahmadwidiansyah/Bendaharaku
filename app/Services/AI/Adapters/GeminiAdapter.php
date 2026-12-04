<?php

declare(strict_types=1);

namespace App\Services\AI\Adapters;

use App\DTO\AgentRequest;
use App\DTO\AgentTurn;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiAdapter extends BaseAdapter
{
    protected function getProviderName(): string
    {
        return 'gemini';
    }

    protected function getBaseUrl(string $model): string
    {
        return "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
    }

    protected function buildRequestBody(string $model, string $prompt, ?array $responseSchema = null, ?int $maxOutputTokens = null): array
    {
        $body = [
            'contents' => [['parts' => [['text' => $prompt]]]],
        ];

        $generationConfig = [];
        if ($responseSchema !== null) {
            $generationConfig['responseMimeType'] = 'application/json';
            $generationConfig['responseSchema'] = $responseSchema;
        }
        if ($maxOutputTokens !== null) {
            $generationConfig['maxOutputTokens'] = $maxOutputTokens;
        }

        if ($generationConfig !== []) {
            $body['generationConfig'] = $generationConfig;
        }

        return $body;
    }

    protected function downgradeSchemaBody(array $body, string $model, string $prompt, ?int $maxOutputTokens): ?array
    {
        if (array_key_exists('responseSchema', $body['generationConfig'] ?? [])) {
            return $this->buildRequestBody($model, $prompt, null, $maxOutputTokens);
        }

        return null;
    }

    protected function buildAgentRequestBody(AgentRequest $request): array
    {
        return $this->buildGeminiAgentRequestBody($request);
    }

    protected function extractAgentTurn(array $responseData): AgentTurn
    {
        return $this->extractGeminiAgentTurn($responseData);
    }

    protected function sendRequest(string $url, string $apiKey, array $body, int $timeout): Response
    {
        $connectTimeout = (int) config('services.gemini.connect_timeout', 10);
        // Hormati timeout dari BaseAdapter (15 single / 20 multi) kecuali config eksplisit lebih besar.
        // Key services.gemini.timeout memang tidak ada di config/services.php → fallback ke param agar multi tidak terpotong.
        $configured = (int) config('services.gemini.timeout', 0);
        $timeout = $configured > 0 ? max($timeout, $configured) : $timeout;

        $start = microtime(true);
        $status = null;
        $model = preg_match('#/models/([^:]+):generateContent#', $url, $matches) ? $matches[1] : null;
        // SPEC §19: Redact API key from logs
        $redactedUrl = $url.'?key=[REDACTED]';

        try {
            $response = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->acceptJson()
                ->asJson()
                // Satu retry adapter saja: executor sudah menangani 1x retry same-pair dengan
                // backoff+jitter untuk timeout/server/network. Total per kandidat ≤2 HTTP calls,
                // total per pesan ≤ max_attempts(8)×2 dalam budget 70 dtk. Jangan naikkan tanpa
                // meninjau ulang batas biaya (429/5xx TIDAK di-retry di sini, hanya ConnectionException).
                ->retry(
                    1,
                    function (int $attempt) {
                        $delayMs = 2000 * (2 ** ($attempt - 1));
                        Log::warning('Gemini Connection Retrying', [
                            'attempt' => $attempt,
                            'delay_ms' => $delayMs,
                            // Do not log URL with key
                        ]);

                        return $delayMs;
                    },
                    function (Throwable $exception) {
                        return $exception instanceof ConnectionException;
                    },
                    false
                )
                ->post($url.'?key='.$apiKey, $body);

            $status = $response->status();

            return $response;
        } finally {
            Log::info('Gemini Request Finished', [
                'provider' => 'gemini',
                'model' => $model,
                'status' => $status,
                'success' => $status !== null && $status >= 200 && $status < 300,
                'timeout' => $timeout,
                'elapsed_ms' => round((microtime(true) - $start) * 1000),
                'url' => $redactedUrl,
            ]);
            // Ensure no apiKey leakage in exception traces — already stripped
        }
    }

    protected function extractResponseContent(array $responseData): ?string
    {
        return $responseData['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    protected function extractUsage(array $responseData): array
    {
        $usage = $responseData['usageMetadata'] ?? [];
        $prompt = (int) ($usage['promptTokenCount'] ?? 0);
        $completion = (int) ($usage['candidatesTokenCount'] ?? 0);

        return [
            'prompt' => $prompt,
            'completion' => $completion,
            'total' => $usage['totalTokenCount'] ?? ($prompt + $completion),
        ];
    }
}
