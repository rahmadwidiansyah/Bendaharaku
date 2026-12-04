<?php

declare(strict_types=1);

namespace App\Services\AI\Schema;

/**
 * Skema output multi-transaksi LLM (wrapper array transaksi).
 */
final class TransactionMultiSchema
{
    /** Field wrapper yang wajib ada di tingkat luar. */
    public static function requiredFields(): array
    {
        return ['is_transaction', 'out_of_scope', 'transactions'];
    }

    /** JSON Schema strict untuk respons multi-transaksi. */
    public static function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'is_transaction' => ['type' => 'boolean'],
                'out_of_scope' => ['type' => 'boolean'],
                'reply_message' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
                'transactions' => [
                    'type' => 'array',
                    'items' => TransactionSchema::jsonSchema(),
                    'minItems' => 1,
                ],
            ],
            'required' => self::requiredFields(),
            'additionalProperties' => false,
        ];
    }
}
