<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DateModal from '@/Components/DateModal.vue';
import TransactionDetailModal from '@/Components/TransactionDetailModal.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatNumber, formatDate } from '@/utils/format.js';
import AppIcon from '@/Components/AppIcon.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { getCategoryIconColor } from '@/Composables/useIcon.js';

const { t } = useI18n();

const props = defineProps({
    category: Object,
    transactions: Array,
    totalUsage: Number,
    isSystem: Boolean,
    startDate: String,
    endDate: String,
});

const showDetailModal = ref(false);
const selectedTransaction = ref(null);

const openDetail = (trx) => {
    selectedTransaction.value = {
        ...trx,
        amount: Number(trx.amount),
        category: props.category,
        source_wallet: trx.source_wallet,
        destination_wallet: trx.destination_wallet,
        time: new Date(trx.created_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
        date: formatDate(trx.date)
    };
    showDetailModal.value = true;
};

const getTypeName = (name) => ({
    Income: t('types.income'),
    Expense: t('types.expense'),
    Transfer: t('types.transfer'),
    Debt: t('types.debt'),
    Receivable: t('types.receivable'),
}[name] ?? name);

const getTypeColor = (typeName) => {
    return {
        'Income': 'text-[var(--color-income-text)] bg-[var(--color-income-bg)]',
        'Expense': 'text-[var(--color-expense-text)] bg-[var(--color-expense-bg)]',
        'Transfer': 'text-[var(--color-transfer-text)] bg-[var(--color-transfer-bg)]',
        'Debt': 'text-[var(--color-debt-text)] bg-[var(--color-debt-bg)]',
        'Receivable': 'text-[var(--color-receivable-text)] bg-[var(--color-receivable-bg)]',
    }[typeName] || 'text-[var(--color-text-muted)] bg-[var(--color-surface-container)]';
};

const getTileBg = (typeName) => {
    return {
        'Income': 'bg-[var(--color-income-bg)]',
        'Expense': 'bg-[var(--color-expense-bg)]',
        'Transfer': 'bg-[var(--color-transfer-bg)]',
        'Debt': 'bg-[var(--color-debt-bg)]',
        'Receivable': 'bg-[var(--color-receivable-bg)]',
    }[typeName] || 'bg-[var(--color-surface-container)]';
};

const formatDateRange = () => {
    return `${formatDate(props.startDate)} – ${formatDate(props.endDate)}`;
};
</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="category.category_name" />

        <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-3xl mx-auto relative">

            <header class="hidden lg:flex justify-between items-center mb-6">
                <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ t('category.title') }}</h1>
                <Link :href="route('categories.edit', category.id)"
                    class="inline-flex items-center gap-2 h-11 px-5 rounded-full bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] text-[14px] font-semibold hover:bg-[var(--color-primary-container)]/80 transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                    {{ t('btn.edit') }}
                </Link>
            </header>

            <!-- HERO -->
            <div class="bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] p-4 mb-4 shadow-card">
                <div class="flex items-center gap-3">
                    <span class="w-16 h-16 rounded-[16px] flex items-center justify-center shrink-0" :class="getTileBg(category.type?.name)">
                        <AppIcon :icon="category.icon" fallback="folder" :class="['w-9 h-9', getCategoryIconColor(category.type?.name)]" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-[20px] leading-7 font-bold text-[var(--color-text-primary)] tracking-tight truncate">{{ category.category_name }}</h2>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                            <span class="inline-flex h-6 items-center px-2.5 rounded-full text-[11px] leading-4 font-semibold uppercase tracking-[0.04em]" :class="getTypeColor(category.type?.name)">
                                {{ getTypeName(category.type.name) }}
                            </span>
                            <span v-if="isSystem" class="inline-flex h-6 items-center gap-1 px-2.5 rounded-full bg-[var(--color-surface-container)] text-[var(--color-text-muted)] text-[11px] leading-4 font-semibold">
                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                                </svg>
                                {{ $t('category.systemCategory') }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-4 border-t border-[var(--color-border-subtle)]">
                    <p class="text-[11px] leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)]">{{ $t('common.total') }} · {{ formatDateRange() }}</p>
                    <p class="tnum text-[32px] leading-10 font-bold text-[var(--color-text-primary)] tracking-tight mt-1">
                        <span class="text-[18px] leading-7 font-semibold text-[var(--color-text-muted)] mr-1">Rp</span>{{ formatNumber(totalUsage) }}
                    </p>
                    <div class="flex items-center justify-between gap-3 mt-2">
                        <p class="text-[13px] leading-5 text-[var(--color-text-muted)]">{{ transactions.length }} {{ $t('category.transaction') }}</p>
                        <DateModal :action="route('categories.show', category.id)" :start-date="startDate" :end-date="endDate" />
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 mb-3">
                <h3 class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)] shrink-0">{{ $t('category.show.transactions') }}</h3>
                <span class="flex-1 h-px bg-[var(--color-border-subtle)]" aria-hidden="true"></span>
            </div>

            <div v-if="transactions.length > 0" class="bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] overflow-hidden">
                <button v-for="trx in transactions" :key="trx.id" type="button" @click="openDetail(trx)"
                    class="w-full text-left flex items-center gap-3 px-3 py-3 min-h-[64px] border-b border-[var(--color-border-subtle)] last:border-b-0 hover:bg-[var(--color-surface-container)] active:bg-[var(--color-surface-container-high)] transition-colors">

                    <span class="w-11 h-11 rounded-[12px] flex items-center justify-center shrink-0" :class="getTileBg(category.type?.name)">
                        <AppIcon :icon="category.icon" fallback="folder" :class="['w-6 h-6', getCategoryIconColor(category.type?.name)]" />
                    </span>

                    <div class="flex-1 min-w-0 pr-2">
                        <p class="text-[15px] leading-6 font-medium text-[var(--color-text-primary)] truncate">
                            {{ trx.notes ?? $t('transaction.detail.noNote') }}
                        </p>
                        <p class="text-[13px] leading-5 text-[var(--color-text-muted)] truncate">
                            {{ trx.source_wallet?.name }} · {{ new Date(trx.created_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) }}
                        </p>
                        <p v-if="trx.subject && trx.subject !== '-'" class="text-[12px] leading-4 text-[var(--color-text-secondary)] truncate mt-0.5">
                            {{ trx.subject }}
                        </p>
                    </div>

                    <p class="tnum text-[15px] leading-6 font-semibold shrink-0"
                        :class="category.type.name === 'Income' ? 'text-[var(--color-income-text)]' : 'text-[var(--color-text-primary)]'">
                        {{ category.type.name === 'Income' ? '+' : '-' }}{{ formatNumber(trx.amount) }}
                    </p>
                </button>
            </div>

            <EmptyState
                v-else
                icon="receipt"
                :title="$t('category.show.noTransactions')"
                compact
            />

            <!-- Mobile edit -->
            <div class="lg:hidden mt-4">
                <Link :href="route('categories.edit', category.id)"
                    class="w-full h-12 flex items-center justify-center rounded-full bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] text-[14px] leading-5 font-semibold active:scale-[0.99] transition-colors">
                    {{ t('btn.edit') }}
                </Link>
            </div>
        </div>

        <TransactionDetailModal :show="showDetailModal" :transaction="selectedTransaction"
            @close="showDetailModal = false" />
    </AuthenticatedLayout>
</template>
