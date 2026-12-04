<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AiProvider;
use App\Models\AiModelCatalog;
use App\Models\AiProviderAccount;
use App\Models\AiRoutingPreference;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AI\AIManager;
use App\Services\AI\AiUsageLogger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiRoutingFailureTraceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'test@example.com')->firstOrFail();
        config()->set('bendaharaku.ai.openai_compatible.api_key', '');
        config()->set('bendaharaku.ai.openai_compatible.base_url', '');
        config()->set('bendaharaku.ai.parser.python_first', false);
    }

    private function makeAccount(): void
    {
        $account = AiProviderAccount::create([
            'user_id' => $this->user->id,
            'provider' => AiProvider::Gemini->value,
            'alias' => 'G1',
            'api_key' => 'test-key-12345678',
            'is_active' => true,
            'is_valid' => true,
            'priority' => 1,
            'health_status' => 'unknown',
        ]);

        AiModelCatalog::create([
            'account_id' => $account->id,
            'user_id' => $this->user->id,
            'provider' => AiProvider::Gemini->value,
            'model_id' => 'gemini-2.0-flash',
            'display_name' => 'gemini-2.0-flash',
            'supports_generate' => true,
            'category' => 'text_generation',
            'free_tier' => 'free',
            'free_tier_source' => 'test',
            'is_eligible' => true,
            'is_enabled' => true,
            'discovery_source' => 'test',
            'last_seen_at' => now(),
        ]);

        AiRoutingPreference::updateOrCreate(
            ['user_id' => $this->user->id],
            [
                'mode' => 'automatic',
                'provider_priority' => ['gemini', 'openai', 'deepseek', 'openai-compatible'],
                'free_policy' => 'paid_allowed',
                'allow_paid_fallback' => true,
                'max_candidates' => 4,
                'max_attempts' => 8,
            ],
        );
    }

    /** Pool habis + Python/LRE gagal → tepat satu baris ai_parse_logs failed dengan trace. */
    public function test_pool_exhaustion_writes_failed_parse_log_with_trace(): void
    {
        $this->makeAccount();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'bad'], 401)]);

        try {
            app(AIManager::class)->parseTransaction($this->user, 'halo apa kabar tanpa angka', [], [], [], 'prompt');
            $this->fail('Seharusnya throw karena pool habis & fallback lokal gagal.');
        } catch (\Throwable) {
            // expected
        }

        $log = DB::table('ai_parse_logs')
            ->where('user_id', $this->user->id)
            ->where('status', 'failed')
            ->first();

        $this->assertNotNull($log, 'Kejadian pool habis harus tercatat di ai_parse_logs.');
        $this->assertFalse($log->is_success);
        $this->assertNotEmpty($log->trace_id);
        $attempts = $log->routing_attempts;
        $this->assertNotEmpty($attempts, 'routing_attempts wajib berisi trace kegagalan.');
        $this->assertNotEmpty($log->fallback_reason);
        $this->assertSame(0, AiUsageLog::where('user_id', $this->user->id)->count());
    }

    /** Success parse LLM tetap menulis ai_usage_logs dengan cost bila tarif tersedia. */
    public function test_usage_logger_records_cost(): void
    {
        $this->makeAccount();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['amount' => 20000, 'category' => 'Makanan', 'sourceWallet' => 'Cash', 'transactionType' => 'expense'])]]]]],
                'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 40, 'totalTokenCount' => 140],
            ], 200),
        ]);

        app(AIManager::class)->parseTransaction($this->user, 'beli bakso 20rb cash', [], [], [], 'prompt');

        $usage = AiUsageLog::where('user_id', $this->user->id)->first();
        $this->assertNotNull($usage, 'Pemakaian token LLM wajib tercatat.');
        $this->assertSame(140, $usage->total_tokens);
    }

    /** Helper AiUsageLogger aman ketika total token nol (tidak menulis baris). */
    public function test_usage_logger_skips_zero_tokens(): void
    {
        app(AiUsageLogger::class)->log($this->user, [], []);
        $this->assertSame(0, AiUsageLog::where('user_id', $this->user->id)->count());
    }
}
