<script setup>
/**
 * UpcomingDebts.vue
 *
 * Daftar notifikasi hutang/piutang yang mendekati atau melewati jatuh tempo.
 * Setiap item bisa di-dismiss secara individual (persisten di sessionStorage).
 *
 * Diekstrak dari Dashboard.vue — sebelumnya ~80 baris inline di template
 * plus logic dismissedDebts, onMounted, dismissDebt, activeUpcomingDebts.
 *
 * Props:
 *   upcomingDebts — Array dari server: [{ subject, type, days_until, remaining, next_due_date }]
 *   isVisible     — Apakah saldo ditampilkan atau disembunyikan (dari useBalanceVisibility)
 *
 * Tidak emit apapun — dismiss state dikelola internal via sessionStorage.
 */

import { ref, computed, onMounted } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatNumber } from '@/utils/format.js'

const { t } = useI18n()

const props = defineProps({
    upcomingDebts: {
        type: Array,
        default: () => [],
    },
    isVisible: {
        type: Boolean,
        default: true,
    },
})

// IDs item yang sudah di-dismiss (format: subject+type)
const dismissed = ref([])

onMounted(() => {
    try {
        const stored = sessionStorage.getItem('dismissed_debts')
        if (stored) dismissed.value = JSON.parse(stored)
    } catch {
        // sessionStorage tidak tersedia (private mode, dsb.) — abaikan
    }
})

const dismiss = (key) => {
    dismissed.value.push(key)
    try {
        sessionStorage.setItem('dismissed_debts', JSON.stringify(dismissed.value))
    } catch { /* silent */ }
}

// Saring item yang belum di-dismiss
const activeDebts = computed(() =>
    props.upcomingDebts.filter((d) => !dismissed.value.includes(d.subject + d.type))
)

// Helper untuk badge warna & label hari
const urgencyKey = (daysUntil) => {
    if (daysUntil < 0)  return 'overdue'
    if (daysUntil === 0) return 'today'
    if (daysUntil <= 3) return 'soon'
    return 'normal'
}

const badgeClasses = {
    overdue: 'bg-[var(--color-expense-bg)]    text-[var(--color-expense-text)] border border-[var(--color-expense-border)]',
    today:   'bg-[var(--color-expense-bg)]    text-[var(--color-expense-text)] border border-[var(--color-expense-border)]',
    soon:    'bg-[var(--color-expense-bg)]    text-[var(--color-expense-text)] border border-[var(--color-expense-border)]',
    normal:  'bg-[var(--color-debt-bg)] text-[var(--color-debt-text)] border border-[var(--color-debt-border)]',
}

const cardClasses = {
    overdue: 'bg-[var(--color-surface-raised)] border-[var(--color-expense-border)]',
    today:   'bg-[var(--color-surface-raised)] border-[var(--color-expense-border)]',
    soon:    'bg-[var(--color-surface-raised)] border-[var(--color-expense-border)]',
    normal:  'bg-[var(--color-surface-raised)] border-[var(--color-debt-border)]',
}

const amountClasses = {
    overdue: 'text-[var(--color-expense-text)]',
    today:   'text-[var(--color-expense-text)]',
    soon:    'text-[var(--color-expense-text)]',
    normal:  'text-[var(--color-debt-text)]',
}

const badgeLabel = (daysUntil) => {
    if (daysUntil < 0)   return t('upcomingDebts.overdue')
    if (daysUntil === 0) return t('upcomingDebts.dueIn') + ' 0 ' + t('upcomingDebts.days')
    return `${daysUntil} ${t('upcomingDebts.days')}`
}

// Terjemahkan tipe debt/receivable
const typeLabel = (type) => {
    if (type === 'Debt')       return t('upcomingDebts.debt')
    if (type === 'Receivable') return t('upcomingDebts.receivable')
    return type
}
</script>

<template>
    <div
        v-if="activeDebts.length > 0"
        class="mb-4 animate-fade-in-up delay-300"
    >
        <!-- Section header -->
        <div class="flex items-center justify-between mb-2 px-1">
            <h2 class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)] flex items-center gap-2 shrink-0">
                <svg class="w-3 h-3 text-[var(--color-expense-text)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ $t('upcomingDebts.title') }}
            </h2>
            <Link :href="route('loans.index', { type: 'debt' })" class="text-[13px] font-semibold text-[var(--color-primary)] hover:underline underline-offset-2">{{ $t('common.seeAll') }}</Link>
        </div>

        <!-- Subtitle -->
        <p class="text-[12px] leading-4 text-[var(--color-text-muted)] px-1 mb-2">{{ $t('upcomingDebts.subtitle') }}</p>

        <!-- Debt items -->
        <div class="flex flex-col gap-2 sm:gap-3" role="list" :aria-label="$t('upcomingDebts.title')">
            <div
                v-for="debt in activeDebts"
                :key="debt.subject + debt.type"
                :class="['p-3 rounded-[12px] border relative overflow-hidden', cardClasses[urgencyKey(debt.days_until)]]"
                role="listitem"
            >
                <!-- Row atas: nama + badge + dismiss -->
                <div class="flex justify-between items-start mb-1">
                    <h3 class="text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] truncate mr-2">
                        {{ typeLabel(debt.type) }} — {{ debt.subject }}
                    </h3>
                    <div class="flex items-center gap-2 shrink-0">
                        <span
                            :class="['text-[11px] leading-4 px-2 py-0.5 rounded-full font-semibold', badgeClasses[urgencyKey(debt.days_until)]]"
                            :aria-label="`${$t('upcomingDebts.dueIn')}: ${badgeLabel(debt.days_until)}`"
                        >
                            {{ badgeLabel(debt.days_until) }}
                        </span>
                        <button
                            type="button"
                            @click.stop.prevent="dismiss(debt.subject + debt.type)"
                            class="w-7 h-7 flex items-center justify-center text-[var(--color-text-muted)] hover:text-[var(--color-text-primary)] hover:bg-[var(--color-surface-container)] shrink-0 rounded-full transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-brand)]"
                            aria-label="Sembunyikan notifikasi ini"
                        >
                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Row bawah: nominal + tanggal -->
                <div class="flex justify-between items-center mt-1">
                    <p :class="['tnum text-[18px] leading-7 font-bold', amountClasses[urgencyKey(debt.days_until)]]" aria-live="polite">
                        <span class="text-2xs mr-1 opacity-70">Rp</span>
                        {{ isVisible ? formatNumber(debt.remaining) : '••••' }}
                    </p>
                    <p class="text-[12px] text-[var(--color-text-secondary)]">
                        {{ debt.next_due_date }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty state -->
    <div v-else-if="upcomingDebts.length === 0" class="hidden">
        <!-- Komponen ini hanya render jika ada data; empty state dihandle di parent jika perlu -->
    </div>
</template>
