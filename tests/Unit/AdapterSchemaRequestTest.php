<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\AiProviderException;
use App\Services\AI\Adapters\DeepSeekAdapter;
use App\Services\AI\Adapters\GeminiAdapter;
use App\Services\AI\Adapters\OpenAIAdapter;
use App\Services\AI\Adapters\OpenAiCompatibleAdapter;
use App\Services\AI\Schema\StructuredOutputValidator;
use App\Services\AI\Schema\TransactionSchema;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Verifikasi bentuk body request per provider saat skema output
 * diminta (json_schema / responseSchema), downgrade otomatis, dan
 * retry JSON ketat.
 */
class AdapterSchemaRequestTest extends TestCase
{
    private function validPayload(): array
    {
        return [
            'amount' => 15000,
            'transaction_type' => 'expense',
            'category' => 'Makanan',
            'category_keyword' => null,
            'source_wallet' => null,
            'source_wallet_keyword' => null,
            'destination_wallet' => null,
            'destination_wallet_keyword' => null,
            'subject' => 'Kopi',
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

    private function bodyOf(string $adapterClass, ?array $schema, ?int $maxTokens = null): array
    {
        $method = new ReflectionMethod($adapterClass, 'buildRequestBody');
        $method->setAccessible(true);

        return $method->invoke(new $adapterClass, 'model-x', 'prompt', $schema, $maxTokens);
    }

    public function test_openai_family_body_uses_json_schema_when_schema_given(): void
    {
        foreach ([OpenAIAdapter::class, DeepSeekAdapter::class, OpenAiCompatibleAdapter::class] as $class) {
            $body = $this->bodyOf($class, TransactionSchema::jsonSchema());

            $this->assertSame('json_schema', $body['response_format']['type']);
            $this->assertTrue($body['response_format']['json_schema']['strict']);
            $this->assertSame(TransactionSchema::jsonSchema(), $body['response_format']['json_schema']['schema']);
        }
    }

    public function test_openai_family_body_downgrades_to_json_object_without_schema(): void
    {
        foreach ([OpenAIAdapter::class, DeepSeekAdapter::class, OpenAiCompatibleAdapter::class] as $class) {
            $body = $this->bodyOf($class, null);

            $this->assertSame('json_object', $body['response_format']['type']);
        }
    }

    public function test_max_output_tokens_lands_in_body(): void
    {
        $body = $this->bodyOf(OpenAIAdapter::class, null, 1024);
        $this->assertSame(1024, $body['max_tokens']);

        $gemini = $this->bodyOf(GeminiAdapter::class, null, 1024);
        $this->assertSame(1024, $gemini['generationConfig']['maxOutputTokens']);
    }

    public function test_gemini_body_uses_response_mime_and_schema(): void
    {
        $body = $this->bodyOf(GeminiAdapter::class, TransactionSchema::jsonSchema());

        $this->assertSame('application/json', $body['generationConfig']['responseMimeType']);
        $this->assertSame(TransactionSchema::jsonSchema(), $body['generationConfig']['responseSchema']);
    }

    public function test_gemini_downgrade_strips_schema_keeps_mimeless_config(): void
    {
        $adapter = new GeminiAdapter;
        $method = new ReflectionMethod(GeminiAdapter::class, 'downgradeSchemaBody');
        $method->setAccessible(true);

        $withSchema = $this->bodyOf(GeminiAdapter::class, TransactionSchema::jsonSchema(), 512);
        $downgraded = $method->invoke($adapter, $withSchema, 'model-x', 'prompt', 512);

        $this->assertNull($downgraded['generationConfig']['responseSchema'] ?? null);
        $this->assertSame(512, $downgraded['generationConfig']['maxOutputTokens']);
    }

    public function test_openai_downgrade_returns_json_object_body(): void
    {
        $adapter = new OpenAIAdapter;
        $method = new ReflectionMethod(OpenAIAdapter::class, 'downgradeSchemaBody');
        $method->setAccessible(true);

        $withSchema = $this->bodyOf(OpenAIAdapter::class, TransactionSchema::jsonSchema());
        $downgraded = $method->invoke($adapter, $withSchema, 'model-x', 'prompt', null);

        $this->assertSame('json_object', $downgraded['response_format']['type']);

        $noSchema = $this->bodyOf(OpenAIAdapter::class, null);
        $this->assertSame(null, $method->invoke($adapter, $noSchema, 'model-x', 'prompt', null));
    }

    /** JSON rusak → retry sekali dengan suffix JSON ketat → sukses. */
    public function test_malformed_json_triggers_single_strict_retry(): void
    {
        $adapter = new TestOpenAiAdapter;
        $seen = [];
        $validJson = json_encode($this->validPayload());

        Http::fake(function ($request) use (&$seen, $validJson) {
            $seen[] = $request;

            return Http::response([
                'choices' => [['message' => ['content' => count($seen) === 1 ? 'narasi, bukan json {' : $validJson]]],
                'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5, 'total_tokens' => 10],
            ], 200);
        });

        $validator = new StructuredOutputValidator;
        [$raw] = $adapter->fetchForTest(
            'https://api.openai.com/v1/chat/completions',
            'key',
            'gpt-4o',
            'prompt-asli',
            TransactionSchema::jsonSchema(),
            'single',
            fn (array $r) => $validator->assertSingle($r, 'openai'),
        );

        $this->assertSame(2, count($seen), 'Retry tepat sekali.');
        $this->assertSame('prompt-asli', $seen[0]['messages'][0]['content']);
        $this->assertStringContainsString('prompt-asli', $seen[1]['messages'][0]['content']);
        $this->assertStringContainsString('malformed JSON', $seen[1]['messages'][0]['content']);
        $this->assertSame(15000, $raw['amount']);
    }

    /** JSON tetap rusak setelah retry → AiProviderException (executor lanjut kandidat). */
    public function test_persistent_malformed_json_throws_after_retry(): void
    {
        $adapter = new TestOpenAiAdapter;
        $seen = [];

        Http::fake(function () use (&$seen) {
            $seen[] = true;

            return Http::response([
                'choices' => [['message' => ['content' => 'masih narasi']]],
            ], 200);
        });

        $validator = new StructuredOutputValidator;

        try {
            $adapter->fetchForTest(
                'https://api.openai.com/v1/chat/completions',
                'key',
                'gpt-4o',
                'prompt-asli',
                TransactionSchema::jsonSchema(),
                'single',
                fn (array $r) => $validator->assertSingle($r, 'openai'),
            );
            $this->fail('Harus melempar AiProviderException setelah retry gagal.');
        } catch (AiProviderException) {
            // expected
        }

        $this->assertSame(2, count($seen));
    }

    /** Provider menolak json_schema (HTTP 400) → downgrade ke json_object. */
    public function test_schema_rejection_downgrades_to_json_object(): void
    {
        $adapter = new TestOpenAiAdapter;
        $seen = [];
        $validJson = json_encode($this->validPayload());

        Http::fake(function ($request) use (&$seen, $validJson) {
            $seen[] = $request;
            if (($request['response_format']['type'] ?? null) === 'json_schema') {
                return Http::response(['error' => 'json_schema is not supported by this model'], 400);
            }

            return Http::response([
                'choices' => [['message' => ['content' => $validJson]]],
            ], 200);
        });

        $validator = new StructuredOutputValidator;
        $adapter->fetchForTest(
            'https://api.openai.com/v1/chat/completions',
            'key',
            'gpt-4o',
            'prompt-asli',
            TransactionSchema::jsonSchema(),
            'single',
            fn (array $r) => $validator->assertSingle($r, 'openai'),
        );

        $this->assertSame(2, count($seen));
        $this->assertSame('json_schema', $seen[0]['response_format']['type']);
        $this->assertSame('json_object', $seen[1]['response_format']['type']);
    }
}

/** Harness: buka fetchParsePayload (protected) untuk asersi body request. */
class TestOpenAiAdapter extends OpenAIAdapter
{
    public function fetchForTest(string $url, string $apiKey, string $model, string $prompt, ?array $schema, string $task, callable $validate): array
    {
        return $this->fetchParsePayload($url, $apiKey, $model, $prompt, $schema, $task, $validate);
    }
}
