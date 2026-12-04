<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useBalanceVisibility } from '@/Composables/useBalanceVisibility';
import { formatNumber } from '@/utils/format.js';
import { getWalletIconColor } from '@/Composables/useIcon.js';
import AppIcon from '@/Components/AppIcon.vue';
import PortfolioCard from '@/Pages/Dashboard/PortfolioCard.vue';

const { t } = useI18n();
const { isBalanceVisible, toggleVisibility } = useBalanceVisibility();

const props = defineProps({
    wallets: Array,
    totalHutang: Number,
    totalPiutang: Number,
});

const liquidWallets = computed(() => props.wallets.filter(w => w.group_type === 'Liquid'));
const assetWallets = computed(() => props.wallets.filter(w => w.group_type === 'Asset'));

const totalLiquidBalance = computed(() => {
    return liquidWallets.value.reduce((sum, w) => sum + parseFloat(w.balance), 0);
});

const totalAssetBalance = computed(() => {
    return assetWallets.value.reduce((sum, w) => sum + parseFloat(w.balance), 0);
});

// Karena backend sudah memfilter hanya group_type Liquid/Asset (System diblokir),
// totalBalance selalu sama dengan liquid + asset — tidak perlu loop ulang seluruh
// array wallets untuk ketiga kalinya.
const totalBalance = computed(() => totalLiquidBalance.value + totalAssetBalance.value);


</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="t('wallet.title')" />

        <div class="px-4 pt-4 sm:px-6 lg:px-8 w-full lg:max-w-5xl mx-auto">
            <div class="hidden lg:block mb-4 animate-fade-in-up">
                <p class="text-[12px] font-medium text-[var(--color-text-muted)] mb-1">Portfolio</p>
                <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ $t('wallet.title') }}</h1>
            </div>

            <div class="animate-fade-in-up">
                <PortfolioCard :total-portfolio="totalBalance" :is-visible="isBalanceVisible"
                    :total-hutang="totalHutang" :total-piutang="totalPiutang"
                    :wallets-expanded="false" @toggle-visibility="toggleVisibility" />
                <Link :href="route('wallets.create')"
                    class="w-full flex items-center justify-center gap-2 h-12 rounded-full border border-dashed border-[var(--color-outline-variant)] hover:border-[var(--color-brand-border)] text-[var(--color-text-muted)] hover:text-[var(--color-primary)] transition-colors text-[14px] font-medium mb-5 active:scale-[0.99]">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    {{ $t('wallet.addNew') }}
                </Link>
            </div>

            <!-- LIQUID WALLETS -->
            <section class="mb-6 animate-fade-in-up delay-100">
                <div class="flex justify-between items-center mb-3 px-1 gap-3">
                    <h2 class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)] flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-[var(--color-transfer-text)]"></span> {{ $t('wallet.groupTypes.liquid') }}
                    </h2>

                </div>

                <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-3">
                    <Link v-for="wallet in liquidWallets" :key="wallet.id" :href="route('wallets.show', wallet.id)"
                        class="flex flex-col justify-between min-h-[96px] p-4 bg-[var(--color-surface-raised)] rounded-[16px] border border-[var(--color-border-subtle)] active:scale-[0.99] transition-colors hover:border-[var(--color-outline-variant)] group">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-full bg-[var(--color-surface-container)] flex items-center justify-center shrink-0">
                                <AppIcon :icon="wallet.icon" fallback="wallet"
                                         :class="['w-5 h-5', getWalletIconColor()]" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] leading-snug line-clamp-2">{{ wallet.name }}</h3>
                            </div>
                        </div>
                        <div class="flex items-center justify-between mt-2.5">
                            <p class="tnum text-[18px] leading-7 font-bold"
                                :class="parseFloat(wallet.balance) < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-text-primary)]'">
                                <span class="text-[12px] font-medium text-[var(--color-text-muted)] mr-0.5">Rp</span>{{ isBalanceVisible ?
                                formatNumber(wallet.balance) : '••••' }}</p>

                        </div>
                    </Link>

                    <!-- Empty state liquid -->
                    <div v-if="liquidWallets.length === 0"
                        class="col-span-full flex flex-col items-center gap-1 text-center py-8 bg-[var(--color-surface-raised)] border border-dashed border-[var(--color-outline-variant)] rounded-[16px]">
                        <p class="text-[14px] text-[var(--color-text-muted)]">{{ $t('wallet.emptyLiquid') }}</p>
                    </div>
                </div>
            </section>

            <!-- ASSET WALLETS -->
            <section class="mb-6 animate-fade-in-up delay-200">
                <div class="flex justify-between items-center mb-3 px-1 gap-3">
                    <h2 class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)] flex items-center gap-2">
                        <span class="w-1.5 h-1.5 rounded-full bg-[var(--color-brand)]"></span> {{ $t('wallet.groupTypes.asset') }}
                    </h2>

                </div>

                <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-3">
                    <Link v-for="wallet in assetWallets" :key="wallet.id" :href="route('wallets.show', wallet.id)"
                        class="flex flex-col justify-between min-h-[96px] p-4 bg-[var(--color-surface-raised)] rounded-[16px] border border-[var(--color-border-subtle)] active:scale-[0.99] transition-colors hover:border-[var(--color-outline-variant)] group">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-full bg-[var(--color-surface-container)] flex items-center justify-center shrink-0">
                                <AppIcon :icon="wallet.icon" fallback="wallet"
                                         :class="['w-5 h-5', getWalletIconColor()]" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] leading-snug line-clamp-2">{{ wallet.name }}</h3>
                            </div>
                        </div>
                        <div class="flex items-center justify-between mt-2.5">
                            <p class="tnum text-[18px] leading-7 font-bold"
                                :class="parseFloat(wallet.balance) < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-text-primary)]'">
                                <span class="text-[12px] font-medium text-[var(--color-text-muted)] mr-0.5">Rp</span>{{ isBalanceVisible ?
                                formatNumber(wallet.balance) : '••••' }}</p>

                        </div>
                    </Link>

                    <!-- Empty state asset -->
                    <div v-if="assetWallets.length === 0"
                        class="col-span-full flex flex-col items-center gap-1 text-center py-8 bg-[var(--color-surface-raised)] border border-dashed border-[var(--color-outline-variant)] rounded-[16px]">
                        <p class="text-[14px] text-[var(--color-text-muted)]">{{ t('wallet.emptyAsset') }}</p>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
@keyframes fade-in-up {
    0% {
        opacity: 0;
        transform: translateY(15px);
    }

    100% {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-fade-in-up {
    animation: fade-in-up 0.5s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    opacity: 0;
}

.delay-100 {
    animation-delay: 100ms;
}

.delay-200 {
    animation-delay: 200ms;
}

.delay-300 {
    animation-delay: 300ms;
}

.delay-400 {
    animation-delay: 400ms;
}
</style>