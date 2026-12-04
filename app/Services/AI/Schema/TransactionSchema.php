<?php

declare(strict_types=1);

namespace App\Services\AI\Schema;

/**
 * Skema output transaksi tunggal LLM (satu sumber kebenaran).
 *
 * `jsonSchema()` menghasilkan bentuk JSON Schema (strict, kompatibel
 * OpenAI json_schema & Gemini responseSchema); konstanta field dipakai
 * `StructuredOutputValidator` untuk memvalidasi payload mentah.
 */
final class TransactionSchema
{
    /** Nilai transaction_type yang sah (huruf kecil). */
    public const TRANSACTION_TYPES = [
        'income',
        'expense',
        'transfer',
        'debt',
        'receivable',
    ];

    /** Field keyword yang wajib string|null bila hadir. */
    public const KEYWORD_FIELDS = [
        'category_keyword',
        'source_wallet_keyword',
        'destination_wallet_keyword',
    ];

    /** Field string biasa yang wajib string|null bila hadir. */
    public const STRING_FIELDS = [
        'category',
        'source_wallet',
        'destination_wallet',
        'subject',
        'notes',
        'reply_message',
    ];

    /** Field boolean yang harus bool bila hadir. */
    public const BOOLEAN_FIELDS = [
        'is_cleared',
        'use_all_balance',
        'is_transaction',
        'out_of_scope',
    ];

    public static function isKnownTransactionType(?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        return in_array(strtolower(trim($value)), self::TRANSACTION_TYPES, true);
    }

    /** Field yang wajib ada pada satu transaksi. */
    public static function requiredFields(): array
    {
        return ['amount'];
    }

    private static function nullableString(): array
    {
        return ['anyOf' => [['type' => 'string'], ['type' => 'null']]];
    }

    /** JSON Schema strict untuk satu transaksi. */
    public static function jsonSchema(): array
    {
        $properties = [
            'amount' => ['type' => 'number'],
            'transaction_type' => ['anyOf' => [
                ['type' => 'string', 'enum' => self::TRANSACTION_TYPES],
                ['type' => 'null'],
            ]],
        ];

        foreach (self::STRING_FIELDS as $field) {
            $properties[$field] = self::nullableString();
        }
        foreach (self::KEYWORD_FIELDS as $field) {
            $properties[$field] = self::nullableString();
        }
        foreach (self::BOOLEAN_FIELDS as $field) {
            $properties[$field] = ['type' => 'boolean'];
        }

        $properties['confidence'] = ['type' => 'number'];
        $properties['memory_candidates'] = [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'keyword' => ['type' => 'string'],
                    'target_type' => ['type' => 'string', 'enum' => ['category', 'wallet']],
                    'target_name' => self::nullableString(),
                ],
                'required' => ['keyword', 'target_type'],
                'additionalProperties' => false,
            ],
        ];

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_merge(self::requiredFields(), self::BOOLEAN_FIELDS, ['confidence']),
            'additionalProperties' => false,
        ];
    }
}
