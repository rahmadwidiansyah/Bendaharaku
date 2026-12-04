<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AiProvider;
use App\Models\AiProviderAccount;
use App\Models\User;
use App\Services\AI\Routing\ProviderConcurrencyGuard;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ProviderConcurrencyGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'test@example.com')->firstOrFail();
    }

    private function makeAccount(array $metadata = []): AiProviderAccount
    {
        return AiProviderAccount::create([
            'user_id' => $this->user->id,
            'provider' => AiProvider::Gemini->value,
            'alias' => 'Guard',
            'api_key' => 'test-key-12345678',
            'is_active' => true,
            'is_valid' => true,
            'priority' => 1,
            'health_status' => 'unknown',
            'metadata' => $metadata,
        ]);
    }

    /** Akun virtual (id=0) tidak pernah di-lock: dua panggilan tetap lolos. */
    public function test_virtual_account_is_never_locked(): void
    {
        $guard = new ProviderConcurrencyGuard;
        $virtual = new AiProviderAccount(['provider' => AiProvider::OpenAiCompatible]);
        $virtual->id = 0;

        $this->assertSame(0, $guard->acquire($virtual, 1));
        $this->assertSame(0, $guard->acquire($virtual, 1));
        $guard->release($virtual, 0);
    }

    /** Cap konkurensi: slot penuh → null; rilis → bisa lagi. */
    public function test_concurrency_limit_enforced_per_account(): void
    {
        Cache::flush();
        $guard = new ProviderConcurrencyGuard(45);
        $account = $this->makeAccount();
        config()->set('bendaharaku.ai.routing.max_concurrent_per_account', 2);

        $slotA = $guard->acquire($account, $guard->concurrencyLimit($account));
        $slotB = $guard->acquire($account, $guard->concurrencyLimit($account));
        $this->assertNotNull($slotA, 'Slot pertama harus tersedia.');
        $this->assertNotNull($slotB, 'Slot kedua harus tersedia.');

        $full = $guard->acquire($account, $guard->concurrencyLimit($account));
        $this->assertNull($full, 'Slot ketiga harus ditolak karena cap=2.');

        $guard->release($account, $slotA);
        $free = $guard->acquire($account, $guard->concurrencyLimit($account));
        $this->assertNotNull($free, 'Setelah rilis, slot harus tersedia lagi.');
    }

    /** Cap dari metadata akun menimpa config global. */
    public function test_metadata_max_concurrent_overrides_config(): void
    {
        Cache::flush();
        config()->set('bendaharaku.ai.routing.max_concurrent_per_account', 1);
        $guard = new ProviderConcurrencyGuard(45);
        $account = $this->makeAccount(['max_concurrent' => 3]);

        $this->assertSame(3, $guard->concurrencyLimit($account));
    }

    /** RPM proaktif: metadata rpm membatasi panggilan per menit. */
    public function test_rpm_limit_blocks_excess_calls(): void
    {
        $guard = new ProviderConcurrencyGuard(45);
        $account = $this->makeAccount(['rpm' => 2]);
        RateLimiter::clear('ai:rpm:acct:'.(int) $account->id);

        $this->assertTrue($guard->rpmAllows($account));
        $this->assertTrue($guard->rpmAllows($account));
        $this->assertFalse($guard->rpmAllows($account), 'Panggilan ketiga harus ditolak (rpm=2).');
    }

    /** Tanpa metadata rpm: tidak ada pembatasan proaktif. */
    public function test_no_rpm_metadata_means_unlimited(): void
    {
        $guard = new ProviderConcurrencyGuard(45);
        $account = $this->makeAccount();

        $this->assertTrue($guard->rpmAllows($account));
    }
}
