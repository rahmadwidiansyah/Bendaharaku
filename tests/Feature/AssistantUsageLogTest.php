<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Chat\DTOs\ChatContext;
use App\Enums\AiProvider;
use App\Enums\ChatPlatform;
use App\Models\AiProviderAccount;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AI\Adapters\DeepSeekAdapter;
use App\Services\AI\Adapters\GeminiAdapter;
use App\Services\AI\Adapters\OpenAIAdapter;
use App\Services\AI\Adapters\OpenAiCompatibleAdapter;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\Assistant\AgentLoop;
use App\Services\AI\Assistant\AssistantConversationPipeline;
use App\Services\AI\Assistant\ConversationHistoryBuilder;
use App\Services\AI\Assistant\ToolRegistry;
use App\Services\AI\Routing\AiRoutingExecutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantUsageLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function account(): AiProviderAccount
    {
        return AiProviderAccount::create([
            'user_id' => $this->user->id,
            'provider' => AiProvider::Gemini->value,
            'alias' => 'Usage',
            'api_key' => 'test-key-12345678',
            'is_active' => true,
            'is_valid' => true,
            'priority' => 1,
            'health_status' => 'unknown',
        ]);
    }

    /** Percakapan assistant sekarang tercatat di ai_usage_logs (sebelumnya selalu null). */
    public function test_assistant_conversation_writes_usage_log(): void
    {
        $account = $this->account();

        $adapter = \Mockery::mock(GeminiAdapter::class);
        $adapter->shouldReceive('generateText')->once()->andReturn(
            '{"type":"assistant_response","message":"Halo!","status":"conversation"}'
        );
        $adapter->shouldReceive('lastUsage')->andReturn(['prompt' => 20, 'completion' => 5, 'total' => 25]);

        $factory = new AiProviderFactory(
            $adapter,
            app(OpenAIAdapter::class),
            app(DeepSeekAdapter::class),
            app(OpenAiCompatibleAdapter::class),
        );

        $executor = \Mockery::mock(AiRoutingExecutor::class);
        $executor->shouldReceive('executeText')->once()->andReturnUsing(
            function (User $user, callable $attempt) use ($account): array {
                $text = $attempt($account, 'gemini-2.0-flash', AiProvider::Gemini);

                return [
                    'text' => $text,
                    'routing' => [
                        'selected_provider' => 'gemini',
                        'selected_model' => 'gemini-2.0-flash',
                        'selected_account_id' => $account->id,
                        'attempt_count' => 1,
                        'final_status' => 'success',
                        'attempts' => [],
                    ],
                ];
            }
        );

        $loop = new AgentLoop(
            $executor,
            $factory,
            app(ToolRegistry::class),
            app(ConversationHistoryBuilder::class),
        );
        $pipeline = new AssistantConversationPipeline($loop);
        $context = ChatContext::make(ChatPlatform::Web, '1', 'id');

        $response = $pipeline->handle($this->user, 'Halo', 'conversation', $context, microtime(true));

        $this->assertTrue($response->success);

        $log = AiUsageLog::where('user_id', $this->user->id)->first();
        $this->assertNotNull($log, 'Pemakaian percakapan assistant wajib tercatat di ai_usage_logs.');
        $this->assertSame('gemini', $log->provider);
        $this->assertSame('gemini-2.0-flash', $log->model);
        $this->assertSame($account->id, $log->account_id);
        $this->assertSame(25, (int) $log->total_tokens);
        $this->assertSame(20, (int) $log->prompt_tokens);
        $this->assertSame(5, (int) $log->completion_tokens);
    }

    /** Tanpa usage dari adapter: tidak ada baris usage log (bukan nol-token). */
    public function test_assistant_without_usage_writes_no_log(): void
    {
        $account = $this->account();

        $adapter = \Mockery::mock(GeminiAdapter::class);
        $adapter->shouldReceive('generateText')->once()->andReturn(
            '{"type":"assistant_response","message":"Halo!","status":"conversation"}'
        );
        $adapter->shouldReceive('lastUsage')->andReturn([]);

        $factory = new AiProviderFactory(
            $adapter,
            app(OpenAIAdapter::class),
            app(DeepSeekAdapter::class),
            app(OpenAiCompatibleAdapter::class),
        );

        $executor = \Mockery::mock(AiRoutingExecutor::class);
        $executor->shouldReceive('executeText')->once()->andReturnUsing(
            function (User $user, callable $attempt) use ($account): array {
                return [
                    'text' => $attempt($account, 'gemini-2.0-flash', AiProvider::Gemini),
                    'routing' => [
                        'selected_provider' => 'gemini',
                        'selected_model' => 'gemini-2.0-flash',
                        'selected_account_id' => $account->id,
                        'attempt_count' => 1,
                    ],
                ];
            }
        );

        $loop = new AgentLoop(
            $executor,
            $factory,
            app(ToolRegistry::class),
            app(ConversationHistoryBuilder::class),
        );
        $pipeline = new AssistantConversationPipeline($loop);
        $context = ChatContext::make(ChatPlatform::Web, '1', 'id');

        $response = $pipeline->handle($this->user, 'Halo', 'conversation', $context, microtime(true));

        $this->assertTrue($response->success);
        $this->assertSame(0, AiUsageLog::where('user_id', $this->user->id)->count());
    }
}
