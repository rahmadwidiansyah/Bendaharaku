<?php

declare(strict_types=1);

namespace App\Services\AI\Routing;

use App\Models\AiProviderAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pengaman konkurensi + rate limit per akun AI.
 *
 * Tanpa ini beberapa worker chat dapat menghantam akun yang sama bersamaan
 * dan memicu 429/blokir provider. Guard memakai slot atomik `Cache::add`
 * (kompatibel driver file) untuk cap konkurensi, dan `RateLimiter` untuk RPM
 * proaktif bila metadata akun menyetel `rpm`.
 */
class ProviderConcurrencyGuard
{
    public function __construct(private int $ttlSeconds = 45) {}

    /**
     * Reserve satu slot konkurensi untuk akun.
     *
     * @return int|null index slot (0) bila berhasil, null bila sudah penuh/sibuk.
     */
    public function acquire(AiProviderAccount $account, int $limit): ?int
    {
        if ((int) $account->id <= 0) {
            // Akun virtual .env: tidak ada baris DB, tidak dilock.
            return 0;
        }
        $limit = max(1, $limit);
        for ($i = 0; $i < $limit; $i++) {
            $key = "ai:conc:acct:{$account->id}:s{$i}";
            if (Cache::add($key, (int) $account->id, $this->ttlSeconds)) {
                return $i;
            }
        }

        return null;
    }

    public function release(AiProviderAccount $account, int $slot): void
    {
        if ((int) $account->id <= 0) {
            return;
        }
        Cache::forget("ai:conc:acct:{$account->id}:s{$slot}");
    }

    /** RPM proaktif bila metadata `rpm` disetel; null bila tidak dibatasi. */
    public function rpmAllows(AiProviderAccount $account): bool
    {
        $rpm = (int) (data_get($account->metadata, 'rpm', 0) ?? 0);
        if ($rpm <= 0) {
            return true;
        }
        $key = 'ai:rpm:acct:'.(int) $account->id;
        $hit = RateLimiter::attempt($key, $rpm, fn () => true, 60);

        return $hit;
    }

    public function concurrencyLimit(AiProviderAccount $account): int
    {
        $meta = (int) data_get($account->metadata, 'max_concurrent', 0);
        if ($meta > 0) {
            return $meta;
        }

        return (int) config('bendaharaku.ai.routing.max_concurrent_per_account', 1);
    }
}
