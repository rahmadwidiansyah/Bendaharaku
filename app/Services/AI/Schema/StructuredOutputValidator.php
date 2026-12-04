<?php

declare(strict_types=1);

namespace App\Services\AI\Schema;

use App\Exceptions\AiProviderException;

/**
 * Validator + normalisasi output transaksi LLM.
 *
 * Komponen murni (tanpa dependensi HTTP/DB) sehingga bisa diuji langsung.
 * Adapter memanggil `assert*` untuk menolak payload cacat dan `normalize*`
 * untuk merapikan nilai sebelum membangun DTO, sehingga kualitas output
 * konsisten lintas provider.
 */
final class StructuredOutputValidator
{
    /**
     * Tolak payload single-transaksi yang cacat.
     *
     * @throws AiProviderException bila field wajib/tipe tidak sesuai
     */
    public function assertSingle(array $raw, string $provider = 'llm'): void
    {
        foreach (TransactionSchema::requiredFields() as $field) {
            if (! array_key_exists($field, $raw) || ! is_numeric($raw[$field])) {
                throw new AiProviderException($provider, 'Response tidak mengandung field "'.$field.'" numerik yang valid.');
            }
        }

        $this->assertKeywordFields($raw, $provider);
        $this->assertStringFields($raw, $provider);
        $this->assertBooleanFields($raw, $provider);
        $this->assertMemoryCandidates($raw, $provider);
        $this->assertTransactionType($raw, $provider);
    }

    /**
     * Tolak payload multi-transaksi yang cacat.
     *
     * @throws AiProviderException
     */
    public function assertMulti(array $raw, string $provider = 'llm'): void
    {
        $items = $raw['transactions'] ?? [];
        if (! is_array($items) || $items === []) {
            throw new AiProviderException($provider, 'Response multi-transaksi harus mengandung array "transactions" yang tidak kosong.');
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw new AiProviderException($provider, 'Item transaksi #'.($index + 1).' bukan objek JSON.');
            }

            $this->assertSingle($item, $provider);
        }
    }

    /**
     * Ratakan nilai single-transaksi (clamp confidence, lowercase tipe).
     * Aman dipanggil setelah assertSingle.
     *
     * @return array<string, mixed>
     */
    public function normalizeSingle(array $raw): array
    {
        if (array_key_exists('confidence', $raw) && is_numeric($raw['confidence'])) {
            $raw['confidence'] = max(0.0, min(1.0, (float) $raw['confidence']));
        }
        if (array_key_exists('amount', $raw) && is_numeric($raw['amount'])) {
            $raw['amount'] = (float) $raw['amount'];
        }
        if (array_key_exists('transaction_type', $raw) && is_string($raw['transaction_type'])) {
            $raw['transaction_type'] = strtolower(trim($raw['transaction_type']));
        }
        foreach (TransactionSchema::BOOLEAN_FIELDS as $field) {
            if (array_key_exists($field, $raw) && ! is_bool($raw[$field])) {
                $raw[$field] = (bool) $raw[$field];
            }
        }

        return $raw;
    }

    /**
     * Ratakan nilai multi-transaksi.
     *
     * @return array<string, mixed>
     */
    public function normalizeMulti(array $raw): array
    {
        $items = $raw['transactions'] ?? [];
        if (is_array($items)) {
            $raw['transactions'] = array_map(fn (array $item) => $this->normalizeSingle($item), $items);
        }

        return $raw;
    }

    private function assertKeywordFields(array $raw, string $provider): void
    {
        foreach (TransactionSchema::KEYWORD_FIELDS as $field) {
            if (array_key_exists($field, $raw) && $raw[$field] !== null && ! is_string($raw[$field])) {
                throw new AiProviderException($provider, 'Field "'.$field.'" harus string atau null.');
            }
        }
    }

    private function assertStringFields(array $raw, string $provider): void
    {
        foreach (TransactionSchema::STRING_FIELDS as $field) {
            if (array_key_exists($field, $raw) && $raw[$field] !== null && ! is_string($raw[$field])) {
                throw new AiProviderException($provider, 'Field "'.$field.'" harus string atau null.');
            }
        }
    }

    private function assertBooleanFields(array $raw, string $provider): void
    {
        foreach (TransactionSchema::BOOLEAN_FIELDS as $field) {
            if (array_key_exists($field, $raw) && ! is_bool($raw[$field])) {
                throw new AiProviderException($provider, 'Field "'.$field.'" harus boolean.');
            }
        }
    }

    private function assertMemoryCandidates(array $raw, string $provider): void
    {
        if (array_key_exists('memory_candidates', $raw) && ! is_array($raw['memory_candidates'])) {
            throw new AiProviderException($provider, 'Field "memory_candidates" harus array.');
        }
    }

    private function assertTransactionType(array $raw, string $provider): void
    {
        $value = $raw['transaction_type'] ?? $raw['transactionType'] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw new AiProviderException($provider, 'Field "transaction_type" harus string atau null.');
        }
        if (is_string($value) && trim($value) !== '' && ! TransactionSchema::isKnownTransactionType($value)) {
            throw new AiProviderException($provider, 'transaction_type "'.$value.'" tidak dikenal; harus salah satu: '.implode(', ', TransactionSchema::TRANSACTION_TYPES).' atau null.');
        }
    }
}
