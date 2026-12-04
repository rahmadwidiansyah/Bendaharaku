<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AI\Schema\AssistantResponseSchema;
use App\Services\AI\Schema\TransactionMultiSchema;
use App\Services\AI\Schema\TransactionSchema;
use PHPUnit\Framework\TestCase;

class TransactionSchemaTest extends TestCase
{
    public function test_single_schema_requires_amount_and_booleans(): void
    {
        $schema = TransactionSchema::jsonSchema();

        $this->assertSame('object', $schema['type']);
        $this->assertFalse($schema['additionalProperties']);
        $this->assertContains('amount', $schema['required']);
        $this->assertContains('is_transaction', $schema['required']);
        $this->assertContains('confidence', $schema['required']);
        $this->assertSame('number', $schema['properties']['amount']['type']);
    }

    public function test_single_schema_transaction_type_enum_matches_intent_values(): void
    {
        $schema = TransactionSchema::jsonSchema();
        $type = $schema['properties']['transaction_type'];

        $this->assertCount(2, $type['anyOf']);
        $this->assertSame(['income', 'expense', 'transfer', 'debt', 'receivable'], $type['anyOf'][0]['enum']);
        $this->assertSame('null', $type['anyOf'][1]['type']);
    }

    public function test_single_schema_memory_candidates_nested_shape(): void
    {
        $schema = TransactionSchema::jsonSchema();
        $items = $schema['properties']['memory_candidates']['items'];

        $this->assertSame(['keyword', 'target_type'], $items['required']);
        $this->assertSame(['category', 'wallet'], $items['properties']['target_type']['enum']);
        $this->assertFalse($items['additionalProperties']);
    }

    public function test_multi_schema_wraps_single_with_min_one_item(): void
    {
        $schema = TransactionMultiSchema::jsonSchema();

        $this->assertContains('transactions', $schema['required']);
        $this->assertSame(1, $schema['properties']['transactions']['minItems']);
        $this->assertSame(TransactionSchema::jsonSchema(), $schema['properties']['transactions']['items']);
    }

    public function test_schemas_are_valid_json_encodeable(): void
    {
        foreach ([
            TransactionSchema::jsonSchema(),
            TransactionMultiSchema::jsonSchema(),
            AssistantResponseSchema::jsonSchema(),
        ] as $schema) {
            $this->assertNotFalse(
                json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'Skema wajib bisa di-JSON-encode untuk dikirim ke provider.'
            );
        }
    }

    public function test_assistant_schema_constrains_type_and_status(): void
    {
        $schema = AssistantResponseSchema::jsonSchema();

        $this->assertSame('assistant_response', $schema['properties']['type']['const']);
        $this->assertSame(['success', 'draft', 'needs_confirmation', 'failed', 'conversation'], $schema['properties']['status']['enum']);
        $this->assertFalse($schema['additionalProperties']);
    }

    public function test_is_known_transaction_type(): void
    {
        $this->assertTrue(TransactionSchema::isKnownTransactionType('expense'));
        $this->assertTrue(TransactionSchema::isKnownTransactionType('TRANSFER'));
        $this->assertTrue(TransactionSchema::isKnownTransactionType(null));
        $this->assertFalse(TransactionSchema::isKnownTransactionType('shopping'));
        $this->assertFalse(TransactionSchema::isKnownTransactionType(''));
    }
}
