<?php

declare(strict_types=1);

namespace App\Services\AI\Adapters;

use App\DTO\AgentRequest;
use App\DTO\AgentTurn;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class OpenAiCompatibleAdapter extends BaseAdapter
{
    protected function getProviderName(): string
    {
        return 'openai-compatible';
    }

    protected function getBaseUrl(string $model): string
    {
        return (string) config('bendaharaku.ai.openai_compatible.base_url');
    }

    protected function buildRequestBody(string $model, string $prompt, ?array $responseSchema = null, ?int $maxOutputTokens = null): array
    {
        $body = $this->buildOpenAiBody($model, $prompt, $responseSchema, $maxOutputTokens);
        $body['stream'] = false;

        return $body;
    }

    protected function downgradeSchemaBody(array $body, string $model, string $prompt, ?int $maxOutputTokens): ?array
    {
        if (($body['response_format']['type'] ?? null) === 'json_schema') {
            $downgraded = $this->buildOpenAiBody($model, $prompt, null, $maxOutputTokens);
            $downgraded['stream'] = false;

            return $downgraded;
        }

        return null;
    }

    protected function buildAgentRequestBody(AgentRequest $request): array
    {
        return $this->buildOpenAiAgentRequestBody($request, stream: true);
    }

    protected function extractAgentTurn(array $responseData): AgentTurn
    {
        return $this->extractOpenAiAgentTurn($responseData);
    }

    protected function extractResponseContent(array $responseData): ?string
    {
        return $responseData['choices'][0]['message']['content'] ?? null;
    }

    protected function extractUsage(array $responseData): array
    {
        return [
            'prompt' => $responseData['usage']['prompt_tokens'] ?? 0,
            'completion' => $responseData['usage']['completion_tokens'] ?? 0,
            'total' => $responseData['usage']['total_tokens'] ?? 0,
        ];
    }

    protected function sendRequest(string $url, string $apiKey, array $body, int $timeout): Response
    {
        // Fail-closed terhadap redirect (base_url milik pengguna; cegah 302 ke internal/metadata).
        // Endpoint API sah merespons 200 langsung; jika provider me-redirect, user perbaiki base_url.
        $request = Http::timeout($timeout)->withoutRedirecting()->withToken($apiKey);

        $headerName = (string) config('bendaharaku.ai.openai_compatible.secret_header_name');
        $headerValue = (string) config('bendaharaku.ai.openai_compatible.secret_header_value');

        if ($headerName !== '' && $headerValue !== '') {
            $request = $request->withHeaders([$headerName => $headerValue]);
        }

        return $request->post($url, $body);
    }
}
