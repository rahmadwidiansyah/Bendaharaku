<?php

declare(strict_types=1);

namespace App\Services\AI\Schema;

use App\Services\AI\Assistant\AssistantResponse;

/**
 * Skema respons percakapan asisten LLM (JSON {type,message,status}).
 */
final class AssistantResponseSchema
{
    public static function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'const' => AssistantResponse::TYPE],
                'message' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
                'status' => ['type' => 'string', 'enum' => AssistantResponse::STATUSES],
            ],
            'required' => ['type', 'message', 'status'],
            'additionalProperties' => false,
        ];
    }
}
