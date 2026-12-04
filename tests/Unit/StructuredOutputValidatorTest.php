<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\AiProviderException;
use App\Services\AI\Schema\StructuredOutputValidator;
use PHPUnit\Framework\TestCase;

class StructuredOutputValidatorTest extends TestCase
{
    private StructuredOutputValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new StructuredOutputValidator;
    }

    private function validSingle(): array
    {
        return [
            'amount' => 25000,
            'transaction_type' => 'expense',
            'category' => 'Makanan',
            'category_keyword' => 'makan',
            'source_wallet' => null,
            'source_wallet_keyword' => null,
            'destination_wallet' => null,
            'destination_wallet_keyword' => null,
            'subject' => 'Beli bakso',
            'notes' => '',
            'is_cleared' => false,
            'confidence' => 0.9,
            'use_all_balance' => false,
            'is_transaction' => true,
            'out_of_scope' => false,
            'reply_message' => null,
            'memory_candidates' => [],
        ];
    }

    public function test_single_valid_payload_passes(): void
    {
        $this->validator->assertSingle($this->validSingle(), 'openai');
        $normalized = $this->validator->normalizeSingle($this->validSingle());
        $this->assertSame(25000.0, $normalized['amount']);
    }

    public function test_single_missing_amount_rejected(): void
    {
        $raw = $this->validSingle();
        unset($raw['amount']);

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_single_non_numeric_amount_rejected(): void
    {
        $raw = $this->validSingle();
        $raw['amount'] = 'dua puluh lima ribu';

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_single_unknown_transaction_type_rejected(): void
    {
        $raw = $this->validSingle();
        $raw['transaction_type'] = 'shopping';

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_single_unknown_type_in_keyword_style_accepted_when_string(): void
    {
        // transaction_type kosong (string '') tidak dianggap tipe tak dikenal.
        $raw = $this->validSingle();
        $raw['transaction_type'] = '';

        $this->validator->assertSingle($raw, 'openai');
        $this->assertSame('', $this->validator->normalizeSingle($raw)['transaction_type']);
    }

    public function test_single_keyword_field_must_be_string_or_null(): void
    {
        $raw = $this->validSingle();
        $raw['category_keyword'] = 42;

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_single_boolean_field_must_be_bool(): void
    {
        $raw = $this->validSingle();
        $raw['is_cleared'] = 'false';

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_single_memory_candidates_must_be_array(): void
    {
        $raw = $this->validSingle();
        $raw['memory_candidates'] = 'bukan-array';

        $this->expectException(AiProviderException::class);
        $this->validator->assertSingle($raw, 'openai');
    }

    public function test_multi_empty_transactions_rejected(): void
    {
        $raw = [
            'is_transaction' => true,
            'out_of_scope' => false,
            'transactions' => [],
        ];

        $this->expectException(AiProviderException::class);
        $this->validator->assertMulti($raw, 'gemini');
    }

    public function test_multi_item_failure_rejects_whole_payload(): void
    {
        $items = [$this->validSingle()];
        $items[1] = $this->validSingle();
        $items[1]['transaction_type'] = 'pembayaran';

        $raw = [
            'is_transaction' => true,
            'out_of_scope' => false,
            'transactions' => $items,
        ];

        $this->expectException(AiProviderException::class);
        $this->validator->assertMulti($raw, 'gemini');
    }

    public function test_multi_valid_payload_passes(): void
    {
        $raw = [
            'is_transaction' => true,
            'out_of_scope' => false,
            'transactions' => [$this->validSingle(), $this->validSingle()],
        ];

        $this->validator->assertMulti($raw, 'gemini');
        $this->assertCount(2, $this->validator->normalizeMulti($raw)['transactions']);
    }

    public function test_normalize_single_clamps_confidence_and_amount(): void
    {
        $raw = $this->validSingle();
        $raw['confidence'] = 1.7;
        $raw['amount'] = '25000';
        $raw['transaction_type'] = ' EXPENSE ';

        $normalized = $this->validator->normalizeSingle($raw);

        $this->assertSame(1.0, $normalized['confidence']);
        $this->assertSame(25000.0, $normalized['amount']);
        $this->assertSame('expense', $normalized['transaction_type']);
    }

    public function test_normalize_multi_applies_per_item(): void
    {
        $raw = [
            'is_transaction' => true,
            'out_of_scope' => false,
            'transactions' => [[
                'amount' => '1000',
                'transaction_type' => 'INCOME',
                'category' => null,
                'category_keyword' => null,
                'source_wallet' => null,
                'source_wallet_keyword' => null,
                'destination_wallet' => null,
                'destination_wallet_keyword' => null,
                'subject' => null,
                'notes' => '',
                'is_cleared' => true,
                'confidence' => 0.5,
                'use_all_balance' => false,
                'is_transaction' => true,
                'out_of_scope' => false,
                'reply_message' => null,
                'memory_candidates' => [],
            ]],
        ];

        $normalized = $this->validator->normalizeMulti($raw);

        $this->assertSame(1000.0, $normalized['transactions'][0]['amount']);
        $this->assertSame('income', $normalized['transactions'][0]['transaction_type']);
    }
}
