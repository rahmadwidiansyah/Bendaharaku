<?php

declare(strict_types=1);

namespace App\Services\AI\Adapters;

use App\DTO\AgentRequest;
use App\DTO\AgentTurn;

class DeepSeekAdapter extends BaseAdapter
{
    protected function getProviderName(): string
    {
        return 'deepseek';
    }

    protected function getBaseUrl(string $model): string
    {
        return 'https://api.deepseek.com/chat/completions';
    }

    protected function buildRequestBody(string $model, string $prompt, ?array $responseSchema = null, ?int $maxOutputTokens = null): array
    {
        return $this->buildOpenAiBody($model, $prompt, $responseSchema, $maxOutputTokens);
    }

    protected function downgradeSchemaBody(array $body, string $model, string $prompt, ?int $maxOutputTokens): ?array
    {
        if (($body['response_format']['type'] ?? null) === 'json_schema') {
            return $this->buildOpenAiBody($model, $prompt, null, $maxOutputTokens);
        }

        return null;
    }

    protected function buildAgentRequestBody(AgentRequest $request): array
    {
        return $this->buildOpenAiAgentRequestBody($request);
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
}
