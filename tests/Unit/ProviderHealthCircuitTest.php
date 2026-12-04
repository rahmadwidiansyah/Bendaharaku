<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AiProvider;
use App\Models\AiProviderAccount;
use App\Models\User;
use App\Services\AI\Routing\AiErrorClassifier;
use App\Services\AI\Routing\ProviderHealthTracker;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderHealthCircuitTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProviderHealthTracker $tracker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'test@example.com')->firstOrFail();
        $this->tracker = new ProviderHealthTracker;
    }

    private function makeAccount(): AiProviderAccount
    {
        static $i = 0;
        $i++;

        return AiProviderAccount::create([
            'user_id' => $this->user->id,
            'provider' => AiProvider::Gemini->value,
            'alias' => 'Circuit'.$i,
            'api_key' => 'test-key-12345678',
            'is_active' => true,
            'is_valid' => true,
            'priority' => 1,
            'health_status' => 'unknown',
        ]);
    }

    /** 3 kegagalan server → circuit open + cooldown; akun jadi tak terpakai. */
    public function test_three_server_failures_open_circuit(): void
    {
        $account = $this->makeAccount();
        $fail = fn () => ['category' => AiErrorClassifier::CAT_SERVER, 'retry_after_s' => null];

        $this->tracker->recordFailure($account->fresh(), null, $fail());
        $this->tracker->recordFailure($account->fresh(), null, $fail());
        $this->assertSame('closed', $account->fresh()->circuitState(), 'Baru 2 kegagalan: circuit masih tertutup.');

        $this->tracker->recordFailure($account->fresh(), null, $fail());
        $account = $account->fresh();
        $this->assertSame('open', $account->circuitState(), '3 kegagalan server harus membuka circuit.');
        $this->assertGreaterThan(0, (int) $account->failure_count);
        $this->assertFalse($this->tracker->isUsable($account), 'Akun circuit-open + cooldown harus ditolak.');
    }

    /** Keberhasilan menutup circuit dan mereset penghitung kegagalan beruntun. */
    public function test_success_closes_circuit_and_resets_counters(): void
    {
        $account = $this->makeAccount();
        $fail = fn () => ['category' => AiErrorClassifier::CAT_SERVER, 'retry_after_s' => null];
        foreach (range(1, 3) as $i) {
            $this->tracker->recordFailure($account->fresh(), null, $fail());
        }
        $this->assertSame('open', $account->fresh()->circuitState());

        $this->tracker->recordSuccess($account->fresh(), null, 120);
        $account = $account->fresh();
        $this->assertSame('closed', $account->circuitState(), 'Keberhasilan harus menutup circuit.');
        $this->assertSame(0, (int) $account->consecutive_failures);
        $this->assertSame(1, (int) $account->success_count);
        $this->assertSame(120, (int) $account->avg_latency_ms);
        $this->assertTrue($this->tracker->isUsable($account));
    }

    /** Kegagalan auth langsung menandai akun invalid (bukan jalur circuit). */
    public function test_auth_failure_marks_invalid(): void
    {
        $account = $this->makeAccount();
        $this->tracker->recordFailure($account->fresh(), null, ['category' => AiErrorClassifier::CAT_AUTH, 'retry_after_s' => null]);
        $account = $account->fresh();

        $this->assertFalse((bool) $account->is_valid);
        $this->assertSame('invalid', $account->health_status);
        $this->assertSame('closed', $account->circuitState(), 'Auth invalid memakai is_valid, bukan circuit.');
        $this->assertFalse($this->tracker->isUsable($account));
    }

    /** Rate limit → cooldown terbatas, circuit tetap tertutup. */
    public function test_rate_limit_sets_cooldown_without_opening_circuit(): void
    {
        $account = $this->makeAccount();
        $this->tracker->recordFailure($account->fresh(), null, ['category' => AiErrorClassifier::CAT_QUOTA, 'retry_after_s' => 60]);
        $account = $account->fresh();

        $this->assertSame('rate_limited', $account->health_status);
        $this->assertSame('closed', $account->circuitState());
        $this->assertTrue($account->isInCooldown(), 'Kegagalan kuota harus memicu cooldown.');
        $this->assertFalse($this->tracker->isUsable($account), 'Akun dalam cooldown tidak boleh dipakai.');
    }

    /** resetAccount mengembalikan semua state ke kondisi awal. */
    public function test_reset_account_clears_all_state(): void
    {
        $account = $this->makeAccount();
        $fail = fn () => ['category' => AiErrorClassifier::CAT_SERVER, 'retry_after_s' => null];
        foreach (range(1, 3) as $i) {
            $this->tracker->recordFailure($account->fresh(), null, $fail());
        }

        $this->tracker->resetAccount($account->fresh());
        $account = $account->fresh();

        $this->assertSame('closed', $account->circuitState());
        $this->assertSame(0, (int) $account->consecutive_failures);
        $this->assertTrue((bool) $account->is_valid);
        $this->assertNull($account->cooldown_until);
        $this->assertTrue($this->tracker->isUsable($account));
    }

    /** successRate: rasio sukses dari total percobaan tercatat. */
    public function test_success_rate_computation(): void
    {
        $account = $this->makeAccount();
        $account->update(['success_count' => 3, 'failure_count' => 1]);

        $this->assertSame(75.0, $account->successRate());

        $blank = $this->makeAccount();
        $this->assertNull($blank->successRate(), 'Tanpa data, success rate harus null.');
    }
}
