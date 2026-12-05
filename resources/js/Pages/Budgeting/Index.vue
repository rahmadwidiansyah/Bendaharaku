<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';
import AppIcon from '@/Components/AppIcon.vue';
import BaseModal from '@/Components/BaseModal.vue';
import Button from '@/Components/Button.vue';
import ConfirmationDialog from '@/Components/ConfirmationDialog.vue';
import BudgetingSkeleton from '@/Components/Skeleton/BudgetingSkeleton.vue';
import { getCategoryIconColor } from '@/Composables/useIcon.js';
import { useBotAvatar } from '@/Composables/useBotAvatar.js';
import { useToast } from '@/Composables/useToast.js';
import { formatRupiah, formatDate } from '@/utils/format.js';

const { t } = useI18n();
const { showToast } = useToast();

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    expenseGroups: {
        type: Object,
        default: () => ({}),
    },
    botName: {
        type: String,
        default: 'Ken-Chan',
    },
    botAvatar: {
        type: String,
        default: null,
    },
});

const { avatarFailed, initials, onAvatarError } = useBotAvatar(() => props.botName);

const budgetData = ref(null);
const isLoading = ref(true);
const loadError = ref(false);
const isGenerating = ref(false);
const showAiNotes = ref(false);
const showRegenerateConfirm = ref(false);
const expandedGroups = ref(new Set());
const generateError = ref(null);
const generationTimer = ref(null);

// Batas maksimal polling status generate — sinkron dengan job timeout (300s).
// Setelah lewat, polling dihentikan dan spinner dimatikan supaya tidak muter terus.
const POLL_MAX_MS = 5 * 60 * 1000;
const generationStartedAt = ref(0);

const toggleGroup = (key) => {
    const next = new Set(expandedGroups.value);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    expandedGroups.value = next;
};

const currentMonth = ref(new Date().getMonth() + 1);
const currentYear = ref(new Date().getFullYear());

// ─── Data fetching ─────────────────────────────────────────────────
const fetchBudget = async () => {
    isLoading.value = true;
    loadError.value = false;
    try {
        const response = await axios.get(`/api/v1/budget/${currentYear.value}/${currentMonth.value}`);
        budgetData.value = response.data;
    } catch (error) {
        if (error.response && error.response.status === 404) {
            budgetData.value = null;
        } else {
            loadError.value = true;
            console.error('Error fetching budget:', error);
        }
    } finally {
        isLoading.value = false;
    }
};

// ─── Generate AI (async: request hanya dispatch job, polling status) ──
const stopGenerationPolling = () => {
    if (generationTimer.value) {
        clearInterval(generationTimer.value);
        generationTimer.value = null;
    }
};

const fetchGenerationStatus = async () => {
    try {
        const { data } = await axios.get('/api/v1/budget/generate/status', {
            params: { month: currentMonth.value, year: currentYear.value },
        });
        return data;
    } catch (error) {
        return null;
    }
};

const startGenerationPolling = () => {
    stopGenerationPolling();
    generationStartedAt.value = Date.now();
    generationTimer.value = setInterval(async () => {
        const status = await fetchGenerationStatus();
        if (!status || status.status === 'processing' || status.status === 'pending') {
            if (Date.now() - generationStartedAt.value > POLL_MAX_MS) {
                stopGenerationPolling();
                isGenerating.value = false;
                generateError.value = t('budgeting.timeout');
                showToast(t('budgeting.timeout'), 'error');
                await fetchBudget();
            }
            return;
        }

        stopGenerationPolling();
        isGenerating.value = false;

        if (status.status === 'completed') {
            generateError.value = null;
            showToast(t('budgeting.generated'));
            await fetchBudget();
        } else if (status.status === 'failed') {
            generateError.value = status.error_message || t('budgeting.aiError', { bot: botName });
            showToast(t('budgeting.aiError', { bot: botName }), 'error');
            await fetchBudget();
        }
    }, 2000);
};

const generateBudget = async () => {
    if (isGenerating.value) return;
    isGenerating.value = true;
    generateError.value = null;
    try {
        await axios.post('/api/v1/budget/generate', {
            month: currentMonth.value,
            year: currentYear.value,
        });
        startGenerationPolling();
    } catch (error) {
        isGenerating.value = false;
        showToast(error.response?.data?.message || t('budgeting.aiError', { bot: botName }), 'error');
        console.error('Error dispatching budget generation:', error);
    }
};

const checkStatusAndFetch = async () => {
    if (!isCurrentPeriod.value) {
        await fetchBudget();
        return;
    }
    const status = await fetchGenerationStatus();

    // Hanya aktifkan spinner & polling jika status benar-benar active (pending/processing).
    // Backend sudah handle stuck job > 10 menit → dikembalikan sebagai failed.
    // Jika status failed/completed/idle/null → langsung fetch budget saja, tidak perlu polling.
    if (status && (status.status === 'pending' || status.status === 'processing')) {
        isGenerating.value = true;
        startGenerationPolling();
        await fetchBudget();
    } else if (status && status.status === 'failed' && status.error_message) {
        // Tampilkan error terakhir tapi jangan putar spinner
        generateError.value = status.error_message;
        await fetchBudget();
    } else {
        await fetchBudget();
    }
};

const requestRegenerate = () => {
    showRegenerateConfirm.value = true;
};

const confirmRegenerate = () => {
    showRegenerateConfirm.value = false;
    generateBudget();
};

// ─── Period navigation ─────────────────────────────────────────────
const shiftMonth = (delta) => {
    const date = new Date(currentYear.value, currentMonth.value - 1 + delta, 1);
    currentYear.value = date.getFullYear();
    currentMonth.value = date.getMonth() + 1;
};

const periodLabel = computed(() =>
    new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(
        new Date(currentYear.value, currentMonth.value - 1, 1),
    ),
);

// Generate AI hanya untuk bulan berjalan; bulan lain (lampau/mendatang) hanya bisa dilihat & diedit manual
const isCurrentPeriod = computed(() => {
    const now = new Date();
    return currentYear.value === now.getFullYear() && currentMonth.value === now.getMonth() + 1;
});

watch([currentMonth, currentYear], () => {
    stopGenerationPolling();
    generateError.value = null;
    checkStatusAndFetch();
});

// ─── Derived data ──────────────────────────────────────────────────
const summaryMap = computed(() => budgetData.value?.summary ?? {});
const budgetItems = computed(() => budgetData.value?.items ?? []);

const mergeRows = (list) =>
    list.map((entry) => {
        const item = budgetItems.value.find(
            (i) => i.budgetable_type?.endsWith('Category') && i.budgetable_id === entry.id,
        );
        const summary = item ? summaryMap.value[item.id] ?? {} : {};
        return {
            ...entry,
            name: entry.category_name,
            item,
            target: Number(summary.target ?? item?.target_amount ?? 0),
            spent: Number(summary.spent ?? 0),
            remaining: Number(summary.remaining ?? 0),
        };
    });

// Kategori terisi (budget/transaksi) tampil duluan, sisanya alfabetis
const categoryRows = computed(() => {
    const rows = mergeRows(props.categories);
    return [...rows].sort((a, b) => {
        const aActive = a.target > 0 || a.spent > 0;
        const bActive = b.target > 0 || b.spent > 0;
        if (aActive !== bActive) return aActive ? -1 : 1;
        if (aActive) return b.spent - a.spent;
        return String(a.name).localeCompare(String(b.name));
    });
});

// Grup pengeluaran (Fix Cost / Additional Cost) — dari AI, per periode budget
const groupRows = computed(() => {
    const configOrder = Object.keys(props.expenseGroups);
    const configNames = props.expenseGroups;
    const groups = budgetData.value?.expense_groups ?? [];

    return [...groups]
        .sort((a, b) => configOrder.indexOf(a.group_key) - configOrder.indexOf(b.group_key))
        .map((group) => {
            const members = categoryRows.value.filter((row) => (group.category_ids ?? []).includes(row.id));
            const target = members.reduce((sum, row) => sum + row.target, 0);
            const spent = members.reduce((sum, row) => sum + row.spent, 0);
            return {
                key: group.group_key,
                name: configNames[group.group_key] ?? group.group_name,
                members,
                target,
                spent,
                remaining: target - spent,
            };
        });
});

const visibleRows = computed(() => groupRows.value);

const totalBudget = computed(() => Number(budgetData.value?.total_budget_amount ?? 0));
const totalSpent = computed(() =>
    budgetItems.value
        .filter((item) => item.budgetable_type?.endsWith('Category'))
        .reduce((acc, item) => acc + (Number(summaryMap.value[item.id]?.spent) || 0), 0),
);
const totalRemaining = computed(() => totalBudget.value - totalSpent.value);

const pct = (row) => (row.target > 0 ? Math.min(100, Math.round((row.spent / row.target) * 100)) : 0);
const isOver = (row) => row.target > 0 && row.spent > row.target;

const createdLabel = computed(() => (budgetData.value?.created_at ? formatDate(budgetData.value.created_at) : ''));

onMounted(checkStatusAndFetch);
onUnmounted(stopGenerationPolling);
</script>

<template>
    <Head :title="t('budgeting.title')" />

    <AuthenticatedLayout>
        <div class="px-4 pb-40 pt-4 sm:px-6 sm:pt-6 lg:px-8 w-full lg:max-w-7xl mx-auto relative z-10">
            <!-- Top bar: month slider kiri, aksi kanan — optimasi hit area & a11y -->
            <div class="flex items-center justify-between gap-2 mb-5 sm:mb-6">
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="w-9 h-9 sm:w-8 sm:h-8 shrink-0 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] flex items-center justify-center text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)] hover:border-[var(--color-brand-border)] hover:bg-[var(--color-surface-overlay)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]/30 transition-all active:scale-95"
                        :aria-label="t('btn.prev')"
                        @click="shiftMonth(-1)"
                    >
                        <AppIcon icon="chevron-left" iconClass="w-4 h-4" />
                    </button>

                    <div class="flex items-center gap-2 px-3.5 py-2 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] shadow-card backdrop-blur">
                        <span class="w-7 h-7 rounded-lg bg-[var(--color-brand-subtle)] border border-[var(--color-brand-border)] flex items-center justify-center shrink-0">
                            <AppIcon icon="calendar" iconClass="w-3.5 h-3.5 text-[var(--color-brand)]" />
                        </span>
                        <span class="text-sm font-bold tracking-tight text-[var(--color-text-primary)] tabular-nums">{{ periodLabel }}</span>
                    </div>

                    <button
                        type="button"
                        class="w-9 h-9 sm:w-8 sm:h-8 shrink-0 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] flex items-center justify-center text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)] hover:border-[var(--color-brand-border)] hover:bg-[var(--color-surface-overlay)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]/30 transition-all active:scale-95"
                        :aria-label="t('btn.next')"
                        @click="shiftMonth(1)"
                    >
                        <AppIcon icon="chevron-right" iconClass="w-4 h-4" />
                    </button>
                </div>

                <div class="flex items-center gap-1.5 sm:gap-2">
                    <Button
                        v-if="!budgetData && isCurrentPeriod"
                        as="a"
                        :href="route('budgeting.create')"
                        variant="secondary"
                        size="xs"
                        class="w-9 h-9 sm:w-auto sm:px-3 sm:py-2 shrink-0 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] flex items-center justify-center text-[var(--color-text-secondary)] hover:text-[var(--color-brand)] hover:border-[var(--color-brand-border)] hover:bg-[var(--color-brand-subtle)] focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]/30 transition-all active:scale-95"
                        :aria-label="t('budgeting.createManual')"
                    >
                        <template #icon-left><AppIcon icon="plus" iconClass="w-4 h-4" /></template>
                        <span class="hidden sm:inline text-xs font-semibold ml-1">{{ t('budgeting.createManual') }}</span>
                    </Button>
                    <Button
                        v-if="budgetData && isCurrentPeriod"
                        as="a"
                        :href="route('budgeting.create')"
                        variant="secondary"
                        size="xs"
                        class="w-9 h-9 sm:w-auto sm:px-3 sm:py-2 shrink-0 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] flex items-center justify-center text-[var(--color-text-secondary)] hover:text-[var(--color-brand)] hover:border-[var(--color-brand-border)] hover:bg-[var(--color-brand-subtle)] focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]/30 transition-all active:scale-95"
                        :aria-label="t('budgeting.edit')"
                        :title="t('budgeting.edit')"
                    >
                        <template #icon-left><AppIcon icon="pencil" iconClass="w-4 h-4" /></template>
                        <span class="hidden sm:inline text-xs font-semibold ml-1">{{ t('budgeting.edit') }}</span>
                    </Button>
                    <Button
                        v-if="budgetData && isCurrentPeriod"
                        variant="secondary"
                        size="xs"
                        class="w-9 h-9 sm:w-auto sm:px-3 sm:py-2 shrink-0 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] flex items-center justify-center text-[var(--color-text-secondary)] hover:text-[var(--color-brand)] hover:border-[var(--color-brand-border)] hover:bg-[var(--color-brand-subtle)] focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]/30 transition-all active:scale-95"
                        :aria-label="t('budgeting.refresh')"
                        :title="t('budgeting.refresh')"
                        :loading="isGenerating"
                        @click="requestRegenerate"
                    >
                        <template #icon-left><AppIcon :icon="isGenerating ? 'loader-2' : 'refresh-cw'" :class="['w-4 h-4', isGenerating ? 'animate-spin' : '']" /></template>
                        <span class="hidden sm:inline text-xs font-semibold ml-1">{{ t('budgeting.refresh') }}</span>
                    </Button>
                </div>
            </div>

            <!-- Skeleton saat fetch budget (mencegah flash ke state kosong "Generate AI") -->
            <BudgetingSkeleton v-if="isLoading" :embedded="true" />

            <!-- Error state -->
            <div v-else-if="loadError" class="rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] shadow-card p-6 text-center">
                <AppIcon icon="triangle-alert" iconClass="w-8 h-8 mx-auto text-[var(--color-expense-text)] mb-3" />
                <p class="text-sm font-semibold text-[var(--color-text-primary)]">{{ t('budgeting.loadError') }}</p>
                <Button variant="secondary" size="sm" class="mt-4" @click="fetchBudget">{{ t('budgeting.retry') }}</Button>
            </div>

            <template v-else>
                <!-- ── Empty state: no budget for this period ── -->
                <section v-if="!budgetData" class="relative overflow-hidden rounded-xl shadow-card animate-fade-in-up">
                    <div class="absolute inset-0 bg-gradient-to-br from-[var(--color-brand-deep)] to-[var(--color-brand-mid)]"></div>
                    <div class="relative p-5 sm:p-6">
                        <div class="flex items-center gap-3">
                            <img
                                v-if="botAvatar && !avatarFailed"
                                :src="botAvatar"
                                alt=""
                                class="w-12 h-12 rounded-full object-cover ring-2 ring-white/30 shrink-0"
                                @error="onAvatarError"
                            >
                            <div
                                v-else
                                class="w-12 h-12 rounded-full bg-white/20 ring-2 ring-white/30 flex items-center justify-center text-base font-black text-[var(--color-text-primary)] shrink-0"
                            >
                                {{ initials }}
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[var(--color-text-primary)]">{{ botName }}</p>
                                <p class="text-2xs text-[var(--color-text-primary)]/70">{{ t('budgeting.emptyDesc') }}</p>
                            </div>
                        </div>

                        <h2 class="text-lg sm:text-xl font-bold text-[var(--color-text-primary)] mt-4">{{ t('budgeting.emptyTitle', { bot: botName }) }}</h2>

                        <button
                            v-if="isCurrentPeriod"
                            type="button"
                            :disabled="isGenerating"
                            class="mt-5 inline-flex items-center gap-2 rounded-lg bg-white px-4 sm:px-5 py-2.5 text-sm font-semibold text-[var(--color-brand-pressed)] disabled:opacity-60 disabled:cursor-not-allowed transition-colors hover:bg-white/90 active:scale-[0.98]"
                            @click="generateBudget"
                        >
                            <AppIcon v-if="!isGenerating" icon="sparkles" iconClass="w-4 h-4" />
                            <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            {{ isGenerating ? t('budgeting.generating') : t('budgeting.generate', { bot: botName }) }}
                        </button>
                        <div
                            v-else
                            class="mt-5 inline-flex items-start gap-2 rounded-lg bg-[var(--color-surface-muted)]/50 px-4 py-2.5 text-xs sm:text-sm font-semibold text-[var(--color-text-primary)]/90"
                        >
                            <AppIcon icon="lock" iconClass="w-4 h-4 shrink-0 mt-px" />
                            <span>{{ t('budgeting.pastPeriod') }}</span>
                        </div>

                        <div
                            v-if="generateError"
                            class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-muted)]/50 px-4 py-3 animate-fade-in-up"
                        >
                            <p class="text-2xs sm:text-xs text-[var(--color-text-primary)]/90 break-words">{{ generateError }}</p>
                            <Button variant="secondary" size="sm" class="shrink-0" @click="generateBudget">
                                {{ t('budgeting.retry') }}
                            </Button>
                        </div>
                    </div>
                </section>

                <!-- ── Active state: budget exists ── -->
                <template v-else>
                    <!-- Summary card -->
                    <section class="rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] shadow-card p-5 sm:p-6 animate-fade-in-up">
                        <div class="flex items-center gap-3">
                            <img
                                v-if="botAvatar && !avatarFailed"
                                :src="botAvatar"
                                alt=""
                                class="w-10 h-10 rounded-full object-cover ring-2 ring-[var(--color-brand-border)] shrink-0"
                                @error="onAvatarError"
                            >
                            <div v-else class="w-10 h-10 rounded-full bg-[var(--color-brand-subtle)] ring-2 ring-[var(--color-brand-border)] flex items-center justify-center text-sm font-black text-[var(--color-brand)] shrink-0">
                                {{ initials }}
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-base sm:text-lg font-black text-[var(--color-text-primary)] tracking-tight leading-tight">
                                    {{ t('budgeting.monthlyTitle') }}
                                </p>
                                <p class="text-2xs text-[var(--color-text-muted)] mt-1 flex items-center gap-1.5 flex-wrap">
                                    <span class="font-semibold text-[var(--color-brand)]">{{ botName }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ periodLabel }}<span v-if="createdLabel"> · {{ createdLabel }}</span></span>
                                </p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <Button variant="secondary" size="xs" :aria-label="t('budgeting.aiNotes')" @click="showAiNotes = true">
                                    <template #icon-left><AppIcon icon="lightbulb" iconClass="w-3.5 h-3.5" /></template>
                                </Button>
                            </div>
                        </div>

                        <!-- Stats — mobile: stack vertikal agar nominal tidak overlap, desktop: 3 kolom -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-5">
                            <div class="rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-overlay)] p-4 text-left sm:text-center group hover:border-[var(--color-brand-border)] transition-colors flex sm:flex-col items-center sm:items-center justify-between sm:justify-center gap-3">
                                <div class="min-w-0">
                                    <p class="text-label-sm font-bold tracking-widest uppercase text-[var(--color-text-muted)]">{{ t('budgeting.totalBudget') }}</p>
                                    <p class="hidden sm:block text-2xs text-[var(--color-text-muted)] mt-1 tabular-nums">{{ formatRupiah(totalBudget) }}</p>
                                </div>
                                <p class="text-base sm:text-base lg:text-lg font-black leading-tight tracking-tight tabular-nums text-[var(--color-text-primary)] break-words text-right sm:text-center flex-1 sm:flex-none" :title="formatRupiah(totalBudget)">{{ formatRupiah(totalBudget) }}</p>
                            </div>
                            <div class="rounded-xl border border-[var(--color-expense-border)] bg-[var(--color-expense-bg)] p-4 flex sm:flex-col items-center sm:items-center justify-between sm:justify-center gap-3 sm:text-center">
                                <div class="min-w-0">
                                    <p class="text-label-sm font-bold tracking-widest uppercase text-[var(--color-expense-text)]/70">{{ t('budgeting.totalSpent') }}</p>
                                    <div class="mt-1.5 h-1.5 rounded-full bg-[var(--color-expense-text)]/15 overflow-hidden w-16 sm:w-full sm:mt-1.5">
                                        <div class="h-full bg-[var(--color-expense-text)] transition-all" :style="{ width: Math.min(100, totalBudget>0 ? (totalSpent/totalBudget)*100 : 0) + '%' }"></div>
                                    </div>
                                </div>
                                <p class="text-base sm:text-base lg:text-lg font-black leading-tight tracking-tight tabular-nums text-[var(--color-expense-text)] break-words text-right sm:text-center flex-1 sm:flex-none" :title="formatRupiah(totalSpent)">{{ formatRupiah(totalSpent) }}</p>
                            </div>
                            <div class="rounded-xl border p-4 flex sm:flex-col items-center sm:items-center justify-between sm:justify-center gap-3 sm:text-center transition-colors" :class="totalRemaining < 0 ? 'border-[var(--color-expense-border)] bg-[var(--color-expense-bg)]' : 'border-[var(--color-border-default)] bg-[var(--color-surface-overlay)] hover:border-[var(--color-brand-border)]'">
                                <div class="min-w-0 text-left sm:text-center">
                                    <p class="text-label-sm font-bold tracking-widest uppercase" :class="totalRemaining < 0 ? 'text-[var(--color-expense-text)]/70' : 'text-[var(--color-text-muted)]'">{{ t('budgeting.totalRemaining') }}</p>
                                    <p class="text-2xs font-semibold mt-1" :class="totalRemaining < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-income-text)]'">
                                        {{ totalRemaining < 0 ? 'Over ' + formatRupiah(Math.abs(totalRemaining)) : (totalBudget>0 ? Math.round((totalRemaining/totalBudget)*100)+' % sisa' : '') }}
                                    </p>
                                </div>
                                <p class="text-base sm:text-base lg:text-lg font-black leading-tight tracking-tight tabular-nums break-words text-right sm:text-center flex-1 sm:flex-none" :class="totalRemaining < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-brand)]'" :title="formatRupiah(totalRemaining)">{{ formatRupiah(totalRemaining) }}</p>
                            </div>
                        </div>

                        <p v-if="!isCurrentPeriod" class="mt-5 text-2xs text-[var(--color-text-muted)]">
                            {{ t('budgeting.pastPeriodHint') }}
                        </p>
                        <div
                            v-if="generateError"
                            class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-[var(--color-expense-border)] bg-[var(--color-expense-bg)] px-4 py-3 animate-fade-in-up"
                        >
                            <p class="text-2xs sm:text-xs text-[var(--color-expense-text)] break-words">{{ generateError }}</p>
                            <Button variant="secondary" size="sm" class="shrink-0" @click="generateBudget">
                                {{ t('budgeting.retry') }}
                            </Button>
                        </div>
                    </section>

                    <!-- Item grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3 lg:gap-4 mt-4 sm:mt-5 animate-fade-in-up">
                        <div
                            v-for="row in visibleRows"
                            :key="row.key"
                            class="rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] shadow-card p-3 transition-colors hover:border-[var(--color-brand-border)]"
                        >
                            <div
                                class="flex items-center gap-2 min-w-0 cursor-pointer select-none rounded-lg"
                                role="button"
                                :tabindex="0"
                                :aria-expanded="expandedGroups.has(row.key)"
                                @click="toggleGroup(row.key)"
                                @keydown.enter="toggleGroup(row.key)"
                                @keydown.space.prevent="toggleGroup(row.key)"
                            >
                                <AppIcon icon="layers" iconClass="w-6 h-6 lg:w-7 lg:h-7 shrink-0 text-[var(--color-brand)]" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-2xs lg:text-xs font-bold text-[var(--color-text-primary)] truncate">{{ row.name }}</p>
                                    <p class="text-2xs text-[var(--color-text-muted)]">
                                        {{ row.members.length }} {{ t('budgeting.categories') }}
                                    </p>
                                </div>
                                <AppIcon
                                    :icon="expandedGroups.has(row.key) ? 'chevron-up' : 'chevron-down'"
                                    class="w-4 h-4 shrink-0 text-[var(--color-text-muted)]"
                                />
                            </div>

                            <div class="mt-3 space-y-2.5">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="text-label-sm font-semibold tracking-widest uppercase text-[var(--color-text-muted)]">{{ t('budgeting.budget') }}</span>
                                    <span class="text-sm font-black tabular-nums tracking-tight text-[var(--color-text-primary)]">
                                        {{ formatRupiah(row.target) }}
                                    </span>
                                </div>

                                <!-- Progress bar — lebih tebal & ada label % -->
                                <div class="relative h-2.5 rounded-full bg-[var(--color-surface-muted)] overflow-hidden p-0.5" role="progressbar" :aria-valuenow="pct(row)" aria-valuemin="0" aria-valuemax="100" :aria-label="row.name">
                                    <div
                                        class="h-full rounded-full transition-all duration-700 ease-out relative overflow-hidden"
                                        :class="isOver(row) ? 'bg-[var(--color-expense-text)]' : 'bg-gradient-to-r from-[var(--color-brand)] to-[var(--color-brand-mid)]'"
                                        :style="{ width: pct(row) + '%' }"
                                    >
                                        <span class="absolute inset-0 bg-[var(--color-surface-muted)]/50 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                    </div>
                                    <span class="absolute inset-0 flex items-center justify-center text-[9px] font-black tracking-widest text-[var(--color-text-muted)] pointer-events-none" :class="pct(row) > 35 ? 'text-[var(--color-text-primary)]/90' : ''">{{ pct(row) }}%</span>
                                </div>

                                <div class="grid grid-cols-2 gap-2 text-2xs">
                                    <div class="rounded-lg bg-[var(--color-surface-muted)]/40 px-2.5 py-2">
                                        <p class="text-label-sm font-bold tracking-widest uppercase text-[var(--color-text-muted)]">{{ t('budgeting.spent') }}</p>
                                        <p class="text-xs font-bold tabular-nums text-[var(--color-text-primary)] mt-0.5 truncate" :title="formatRupiah(row.spent)">{{ formatRupiah(row.spent) }}</p>
                                    </div>
                                    <div class="rounded-lg px-2.5 py-2 border" :class="row.remaining < 0 ? 'bg-[var(--color-expense-bg)] border-[var(--color-expense-border)]' : 'bg-[var(--color-surface-muted)]/30 border-transparent'">
                                        <p class="text-label-sm font-bold tracking-widest uppercase" :class="row.remaining < 0 ? 'text-[var(--color-expense-text)]/70' : 'text-[var(--color-text-muted)]'">{{ t('budgeting.remaining') }}</p>
                                        <p class="text-xs font-black tabular-nums mt-0.5 truncate" :class="row.remaining < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-income-text)]'" :title="formatRupiah(row.remaining)">{{ formatRupiah(row.remaining) }}</p>
                                    </div>
                                </div>

                                <p v-if="isOver(row)" class="inline-flex items-center gap-1 rounded-full bg-[var(--color-expense-bg)] border border-[var(--color-expense-border)] px-2.5 py-1 text-2xs font-bold text-[var(--color-expense-text)]">
                                    <AppIcon icon="triangle-alert" iconClass="w-3 h-3" /> {{ t('budgeting.overBudget') }} {{ formatRupiah(row.spent - row.target) }}
                                </p>
                            </div>

                            <!-- Expanded members — nominal hierarchy diperjelas -->
                            <div
                                v-if="expandedGroups.has(row.key)"
                                class="mt-3 pt-3 border-t border-[var(--color-border-default)] space-y-3 animate-fade-in-up"
                            >
                                <div v-for="m in row.members" :key="m.id" class="group/member flex items-center gap-3 rounded-xl px-2 py-2 -mx-2 hover:bg-[var(--color-surface-overlay)] transition-colors">
                                    <span class="w-9 h-9 rounded-xl bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] flex items-center justify-center shrink-0 group-hover/member:border-[var(--color-brand-border)] transition-colors">
                                        <AppIcon
                                            :icon="m.icon"
                                            fallback="folder"
                                            class="w-4 h-4"
                                            :class="getCategoryIconColor(m.type?.name)"
                                        />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-bold text-[var(--color-text-primary)] truncate">{{ m.name }}</p>
                                        <div class="flex items-center gap-2 mt-1">
                                            <div class="flex-1 h-1.5 rounded-full bg-[var(--color-surface-muted)] overflow-hidden" role="progressbar" :aria-valuenow="pct(m)" aria-valuemin="0" aria-valuemax="100">
                                                <div
                                                    class="h-full rounded-full transition-all"
                                                    :class="isOver(m) ? 'bg-[var(--color-expense-text)]' : 'bg-[var(--color-brand)]'"
                                                    :style="{ width: pct(m) + '%' }"
                                                ></div>
                                            </div>
                                            <span class="text-[10px] font-black tabular-nums text-[var(--color-text-muted)] shrink-0">{{ pct(m) }}%</span>
                                        </div>
                                    </div>
                                    <div class="text-right shrink-0 min-w-[84px]">
                                        <p class="text-xs font-black tabular-nums text-[var(--color-text-primary)] truncate" :title="formatRupiah(m.target)">{{ formatRupiah(m.target) }}</p>
                                        <p class="text-[10px] tabular-nums truncate" :class="isOver(m) ? 'text-[var(--color-expense-text)] font-bold' : 'text-[var(--color-text-muted)]'" :title="formatRupiah(m.spent)">{{ formatRupiah(m.spent) }} / {{ formatRupiah(m.target) }}</p>
                                    </div>
                                </div>
                                <p v-if="row.members.length === 0" class="text-2xs text-[var(--color-text-muted)] text-center py-2 border border-dashed border-[var(--color-border-default)] rounded-xl">— {{ t('common.noData') }} —</p>
                            </div>
                        </div>
                    </div>
                </template>
            </template>

            <!-- AI Insights modal -->
            <BaseModal :show="showAiNotes" max-width="sm" :show-close-btn="false" @close="showAiNotes = false">
                <div class="flex flex-col items-center text-center py-2">
                    <img
                        v-if="botAvatar && !avatarFailed"
                        :src="botAvatar"
                        alt=""
                        class="w-14 h-14 rounded-full object-cover ring-2 ring-[var(--color-brand-border)] mb-2.5"
                        @error="onAvatarError"
                    >
                    <div v-else class="w-14 h-14 rounded-full bg-[var(--color-brand-subtle)] ring-2 ring-[var(--color-brand-border)] flex items-center justify-center text-base font-black text-[var(--color-brand)] mb-2.5">
                        {{ initials }}
                    </div>
                    <p class="text-base font-bold text-[var(--color-text-primary)] leading-tight">{{ botName }}</p>
                    <p class="text-2xs text-[var(--color-text-muted)] mt-1">
                        {{ periodLabel }}<span v-if="createdLabel"> · {{ createdLabel }}</span>
                    </p>
                </div>
                <div class="mt-4 max-h-64 overflow-y-auto rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-overlay)] p-4 text-left">
                    <p v-if="budgetData?.ai_notes" class="text-sm text-[var(--color-text-secondary)] leading-relaxed whitespace-pre-line">
                        {{ budgetData.ai_notes }}
                    </p>
                    <p v-else class="text-sm text-[var(--color-text-muted)]">—</p>
                </div>
                <div class="mt-5 flex justify-center">
                    <Button variant="secondary" size="sm" @click="showAiNotes = false">
                        {{ t('budgeting.close') }}
                    </Button>
                </div>
            </BaseModal>

            <!-- Regenerate confirmation -->
            <ConfirmationDialog
                :show="showRegenerateConfirm"
                :title="t('budgeting.refreshConfirmTitle')"
                :message="t('budgeting.refreshConfirmMsg')"
                :confirm-text="t('budgeting.refreshConfirmCta')"
                :cancel-text="t('common.cancel')"
                variant="warning"
                @close="showRegenerateConfirm = false"
                @confirm="confirmRegenerate"
            />
        </div>
    </AuthenticatedLayout>
</template>
