<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AmountKeypad from '@/Components/AmountKeypad.vue'
import BaseModal from '@/Components/BaseModal.vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import { ref, computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLayoutPreference } from '@/Composables/useLayoutPreference'
import { useTransactionForm } from '@/Composables/useTransactionForm.js'
import { useWizardNavigation } from '@/Composables/useWizardNavigation.js'
import AppIcon from '@/Components/AppIcon.vue'
import { getCategoryIconColor } from '@/Composables/useIcon.js'
import { formatDate, isTodayDateOnly } from '@/utils/format.js'

const { t } = useI18n()
const { isDesktopLayout } = useLayoutPreference()

const props = defineProps({
    transaction: Object,
    wallets: Array,
    categories: Array,
    systemWallets: Array,
    debtSubjects: Array,
    receivableSubjects: Array,
})

const showDeleteConfirm = ref(false)

const normalizeDate = (value) => {
    if (!value) return null
    if (typeof value === 'string') return value.slice(0, 10)
    if (typeof value === 'object' && value.year && value.month && value.day) {
        return `${value.year}-${String(value.month).padStart(2, '0')}-${String(value.day).padStart(2, '0')}`
    }
    return null
}

// ─── Tentukan initialType dari transaksi yang sedang di-edit ─────
const _initCat = props.categories.find(c => c.id === props.transaction.category_id)
const _initType = props.transaction.transaction_type
    ? (props.transaction.transaction_type.charAt(0).toUpperCase() + props.transaction.transaction_type.slice(1))
    : (_initCat?.type?.name ?? 'Expense')
const _initDebtSubTab = props.transaction.debt_sub_type
    ? props.transaction.debt_sub_type
    : ((_initCat?.system_key === 'DEBT_PAYMENT' || _initCat?.system_key === 'RECEIVABLE') ? 'expense' : 'income')

const form = useForm({
    category_id: props.transaction.category_id,
    source_wallet_id: props.transaction.source_wallet_id,
    destination_wallet_id: props.transaction.destination_wallet_id,
    amount: Math.trunc(Number(props.transaction.amount) || 0),
    date: normalizeDate(props.transaction.date),
    subject: props.transaction.subject || '-',
    notes: props.transaction.notes || '',
    transaction_type: _initType.toLowerCase(),
    debt_sub_type: ['Debt', 'Receivable'].includes(_initType) ? _initDebtSubTab : null,
    due_date: normalizeDate(props.transaction.due_date),
    due_date_type: props.transaction.due_date_type,
    due_date_interval: props.transaction.due_date_interval,
})

// ─── Shared logic dari composable ────────────────────────────────
const tx = useTransactionForm(form, props, {
    isDesktopLayout,
    initialMainTab: _initType,
    initialType: _initType,
    initialDebtSubTab: _initDebtSubTab,
    initialAmount: String(Math.trunc(Number(props.transaction.amount) || 0)),
})

const {
    rawAmount, handleKeypad, setRawInputAmount,
    loadWalletFrequency,
    mainTab, activeType, debtSubTab, setMainTab, setDebtSubTab,
    showWalletModal, showKeypad, showDateModal, dateModalTarget,
    monthNames, currentMonth, currentYear, daysInMonth, firstDayOfMonth,
    prevCalendarMonth, nextCalendarMonth, selectSpecificDate, setDate,
    selectedSourceWallet, selectedDestWallet, availableWallets,
    openWalletModal, selectWallet,
    selectedCategory, activeCategories, activeSubjects, isMoneyIn, selectCategory,
} = tx

// ─── Step flow (Edit mulai dari step 2, bisa kembali ke type selector) ──
const formStep = ref(2)

// Navigate back ke step tertentu — Edit tidak seagresif Create karena sudah ada data
const resetToStep = (step) => {
    formStep.value = step
    if (step <= 2) {
        // Reset category hanya jika kembali ke step 2, biarkan wallet tetap
        if (step === 2 && !['Transfer', 'Debt', 'Receivable'].includes(mainTab.value)) {
            form.category_id = null
        }
    }
}

const { goBack, pushStepState } = useWizardNavigation({
    formStep, resetToStep,
    onBackFromFirstStep: () => router.visit(route('dashboard')),
})


onMounted(() => { loadWalletFrequency() })

// TYPE_ITEMS — sama dengan Create untuk type selector chip
const TYPE_ITEMS = computed(() => [
    { tab: 'Expense',    label: t('types.expense'),    desc: t('types.expenseDesc'),    icon: 'arrow-up-from-line',  tile: 'bg-[var(--color-expense-bg)] text-[var(--color-expense-text)]',       text: 'text-[var(--color-expense-text)]' },
    { tab: 'Income',     label: t('types.income'),     desc: t('types.incomeDesc'),     icon: 'arrow-down-to-line',  tile: 'bg-[var(--color-income-bg)] text-[var(--color-income-text)]',         text: 'text-[var(--color-income-text)]' },
    { tab: 'Transfer',   label: t('types.transfer'),   desc: t('types.transferDesc'),   icon: 'arrow-left-right',    tile: 'bg-[var(--color-transfer-bg)] text-[var(--color-transfer-text)]',     text: 'text-[var(--color-transfer-text)]' },
    { tab: 'Debt',       label: t('types.debt'),       desc: t('types.debtDesc'),       icon: 'circle-dollar-sign',  tile: 'bg-[var(--color-debt-bg)] text-[var(--color-debt-text)]',             text: 'text-[var(--color-debt-text)]' },
    { tab: 'Receivable', label: t('types.receivable'), desc: t('types.receivableDesc'), icon: 'hand-coins',          tile: 'bg-[var(--color-receivable-bg)] text-[var(--color-receivable-text)]', text: 'text-[var(--color-receivable-text)]' },
])

const activeTypeItem = computed(() => TYPE_ITEMS.value.find(i => i.tab === mainTab.value))

const typeTheme = computed(() => {
    const type = mainTab.value

    if (type === 'Income') return {
        stepLabel: 'text-[var(--color-income-text)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-income-text)]',
        accentBorder: 'border-[var(--color-income-border)]',
        focusBorder: 'focus:border-[var(--color-income-text)]',
        focusRing: 'focus:ring-[var(--color-income-text)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-income-bg)] text-[var(--color-income-text)] border-[var(--color-income-border)]',
        keypadToggle: 'bg-[var(--color-income-bg)] text-[var(--color-income-text)] border-[var(--color-income-border)]',
        walletHover: 'hover:border-[var(--color-income-border)]',
        dateSelected: 'bg-[var(--color-income-text)] text-[var(--color-surface-base)]',
        chipStep: 'bg-[var(--color-income-bg)] text-[var(--color-income-text)] border-[var(--color-income-border)]',
        selected: 'bg-[var(--color-income-bg)] border-[var(--color-income-text)]',
        hover: 'hover:border-[var(--color-income-border)]',
        check: 'bg-[var(--color-income-text)]',
        add: 'border-[var(--color-income-border)] bg-[var(--color-income-bg)] text-[var(--color-income-text)]',
        categoryLink: 'text-[var(--color-income-text)]',
    }
    if (type === 'Expense') return {
        stepLabel: 'text-[var(--color-expense-text)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-expense-text)]',
        accentBorder: 'border-[var(--color-expense-border)]',
        focusBorder: 'focus:border-[var(--color-expense-text)]',
        focusRing: 'focus:ring-[var(--color-expense-text)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-expense-bg)] text-[var(--color-expense-text)] border-[var(--color-expense-border)]',
        keypadToggle: 'bg-[var(--color-expense-bg)] text-[var(--color-expense-text)] border-[var(--color-expense-border)]',
        walletHover: 'hover:border-[var(--color-expense-border)]',
        dateSelected: 'bg-[var(--color-expense-text)] text-[var(--color-surface-base)]',
        chipStep: 'bg-[var(--color-expense-bg)] text-[var(--color-expense-text)] border-[var(--color-expense-border)]',
        selected: 'bg-[var(--color-expense-bg)] border-[var(--color-expense-text)]',
        hover: 'hover:border-[var(--color-expense-border)]',
        check: 'bg-[var(--color-expense-text)]',
        add: 'border-[var(--color-expense-border)] bg-[var(--color-expense-bg)] text-[var(--color-expense-text)]',
        categoryLink: 'text-[var(--color-expense-text)]',
    }
    if (type === 'Transfer') return {
        stepLabel: 'text-[var(--color-transfer-text)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-transfer-text)]',
        accentBorder: 'border-[var(--color-transfer-border)]',
        focusBorder: 'focus:border-[var(--color-transfer-text)]',
        focusRing: 'focus:ring-[var(--color-transfer-text)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-transfer-bg)] text-[var(--color-transfer-text)] border-[var(--color-transfer-border)]',
        keypadToggle: 'bg-[var(--color-transfer-bg)] text-[var(--color-transfer-text)] border-[var(--color-transfer-border)]',
        walletHover: 'hover:border-[var(--color-transfer-border)]',
        dateSelected: 'bg-[var(--color-transfer-text)] text-[var(--color-surface-base)]',
        chipStep: 'bg-[var(--color-transfer-bg)] text-[var(--color-transfer-text)] border-[var(--color-transfer-border)]',
        selected: 'bg-[var(--color-transfer-bg)] border-[var(--color-transfer-text)]',
        hover: 'hover:border-[var(--color-transfer-border)]',
        check: 'bg-[var(--color-transfer-text)]',
        add: 'border-[var(--color-transfer-border)] bg-[var(--color-transfer-bg)] text-[var(--color-transfer-text)]',
        categoryLink: 'text-[var(--color-transfer-text)]',
    }
    if (type === 'Debt') return {
        stepLabel: 'text-[var(--color-debt-text)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-debt-text)]',
        accentBorder: 'border-[var(--color-debt-border)]',
        focusBorder: 'focus:border-[var(--color-debt-text)]',
        focusRing: 'focus:ring-[var(--color-debt-text)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-debt-bg)] text-[var(--color-debt-text)] border-[var(--color-debt-border)]',
        keypadToggle: 'bg-[var(--color-debt-bg)] text-[var(--color-debt-text)] border-[var(--color-debt-border)]',
        walletHover: 'hover:border-[var(--color-debt-border)]',
        dateSelected: 'bg-[var(--color-debt-text)] text-[var(--color-surface-base)]',
        chipStep: 'bg-[var(--color-debt-bg)] text-[var(--color-debt-text)] border-[var(--color-debt-border)]',
        selected: 'bg-[var(--color-debt-bg)] border-[var(--color-debt-text)]',
        hover: 'hover:border-[var(--color-debt-border)]',
        check: 'bg-[var(--color-debt-text)]',
        add: 'border-[var(--color-debt-border)] bg-[var(--color-debt-bg)] text-[var(--color-debt-text)]',
        categoryLink: 'text-[var(--color-debt-text)]',
    }
    if (type === 'Receivable') return {
        stepLabel: 'text-[var(--color-receivable-text)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-receivable-text)]',
        accentBorder: 'border-[var(--color-receivable-border)]',
        focusBorder: 'focus:border-[var(--color-receivable-text)]',
        focusRing: 'focus:ring-[var(--color-receivable-text)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-receivable-bg)] text-[var(--color-receivable-text)] border-[var(--color-receivable-border)]',
        keypadToggle: 'bg-[var(--color-receivable-bg)] text-[var(--color-receivable-text)] border-[var(--color-receivable-border)]',
        walletHover: 'hover:border-[var(--color-receivable-border)]',
        dateSelected: 'bg-[var(--color-receivable-text)] text-[var(--color-surface-base)]',
        chipStep: 'bg-[var(--color-receivable-bg)] text-[var(--color-receivable-text)] border-[var(--color-receivable-border)]',
        selected: 'bg-[var(--color-receivable-bg)] border-[var(--color-receivable-text)]',
        hover: 'hover:border-[var(--color-receivable-border)]',
        check: 'bg-[var(--color-receivable-text)]',
        add: 'border-[var(--color-receivable-border)] bg-[var(--color-receivable-bg)] text-[var(--color-receivable-text)]',
        categoryLink: 'text-[var(--color-receivable-text)]',
    }
    return {
        stepLabel: 'text-[var(--color-primary)]',
        btnActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] shadow-sm',
        btnSolid: 'bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)]',
        accentText: 'text-[var(--color-primary)]',
        accentBorder: 'border-[var(--color-primary)]',
        focusBorder: 'focus:border-[var(--color-primary)]',
        focusRing: 'focus:ring-[var(--color-primary)]',
        bgActive: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        activePill: 'bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] border-[var(--color-primary)]',
        keypadToggle: 'bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] border-[var(--color-primary)]',
        walletHover: 'hover:border-[var(--color-primary)]',
        dateSelected: 'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        chipStep: 'bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] border-[var(--color-primary)]',
        selected: 'bg-[var(--color-primary-container)] border-[var(--color-primary)]',
        hover: 'hover:border-[var(--color-primary)]',
        check: 'bg-[var(--color-primary)]',
        add: 'border-[var(--color-primary)] bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)]',
        categoryLink: 'text-[var(--color-primary)]',
    }
})

const selectType = (tab) => {
    setMainTab(tab)
    form.transaction_type = tab.toLowerCase()
    if (['Debt', 'Receivable'].includes(tab)) {
        form.debt_sub_type = debtSubTab.value
    } else {
        form.debt_sub_type = null
    }
    if (!['Transfer', 'Debt', 'Receivable'].includes(tab)) {
        form.category_id = null
    }
    formStep.value = 2
    pushStepState()
}

// Sync debt_sub_type saat user ganti sub-tab (Dapat Hutang ↔ Bayar Hutang)
watch(debtSubTab, (val) => {
    if (['Debt', 'Receivable'].includes(mainTab.value)) {
        form.debt_sub_type = val
    }
})

const goToNominal = () => {
    if (!form.category_id && !['Transfer', 'Debt', 'Receivable'].includes(mainTab.value)) return
    formStep.value = 3
    pushStepState()
}



// ─── Transfer: animasi swap ───────────────────────────────────────
const isSwapping = ref(false)
const transferAll = ref(false)
const transferErrors = ref({})

const syncTransferAllAmount = (balance) => {
    const amount = Math.abs(parseInt(balance, 10) || 0)
    setRawInputAmount(amount > 0 ? String(amount) : '0')
}

watch(transferAll, () => {
    syncTransferAllAmount(transferAll.value ? selectedSourceWallet.value?.balance : 0)
})

watch(selectedSourceWallet, () => {
    if (transferAll.value) {
        syncTransferAllAmount(selectedSourceWallet.value?.balance)
    }
})

const validateTransfer = () => {
    transferErrors.value = {}
    if (!form.source_wallet_id)      transferErrors.value.source = t('transaction.validation.sourceRequired')
    if (!form.destination_wallet_id) transferErrors.value.dest   = t('transaction.validation.destRequired')
    if (form.source_wallet_id && form.destination_wallet_id &&
        form.source_wallet_id === form.destination_wallet_id) {
        transferErrors.value.same = t('transaction.validation.sameWallet')
    }
    if (!form.amount || form.amount <= 0) transferErrors.value.amount = t('transaction.validation.amountPositive')
    return Object.keys(transferErrors.value).length === 0
}

const swapWallets = () => {
    if (isSwapping.value) return
    isSwapping.value = true
    const tmp = form.source_wallet_id
    form.source_wallet_id      = form.destination_wallet_id
    form.destination_wallet_id = tmp
    setTimeout(() => { isSwapping.value = false }, 400)
}

// ─── Lunasi / Settle debt ─────────────────────────────────────────
const lunasi = ref(false)

const debtBalance = computed(() => {
    if (!['Debt', 'Receivable'].includes(mainTab.value)) return 0
    const sub = activeSubjects.value.find(s => s.name === form.subject)
    return sub?.balance || 0
})

watch(lunasi, () => {
    setRawInputAmount(lunasi.value && debtBalance.value > 0 ? String(Math.abs(debtBalance.value)) : '0')
})

watch(() => form.subject, () => {
    if (lunasi.value && debtBalance.value > 0) {
        setRawInputAmount(String(Math.abs(debtBalance.value)))
    } else if (lunasi.value) {
        lunasi.value = false
        setRawInputAmount('0')
    }
})

const submitTransfer = () => {
    if (!validateTransfer()) return
    form.transaction_type = 'transfer'
    form.put(route('transactions.update', { transaction: props.transaction.id, is_draft: props.transaction.is_draft }), {
        preserveScroll: true,
        onSuccess: () => handleBack(),
    })
}

// ─── Submit / Delete ──────────────────────────────────────────────
const submit = () => {
    if (!form.amount || form.amount <= 0) { form.setError('amount', t('transaction.validation.amountPositive')); return }
    const today = new Date()
    const todayYMD = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
    if (form.date > todayYMD) { form.setError('date', t('transaction.validation.dateFuture')); return }
    if (['Debt', 'Receivable'].includes(activeType.value) && (!form.subject || form.subject === '-')) {
        form.setError('subject', t('transaction.validation.subjectRequired')); return
    }
    form.put(route('transactions.update', { transaction: props.transaction.id, is_draft: props.transaction.is_draft }), {
        preserveScroll: true,
        onSuccess: () => handleBack(),
    })
}

const destroy = () => { showDeleteConfirm.value = true }
const confirmDelete = () => {
    showDeleteConfirm.value = false
    router.delete(route('transactions.destroy', { transaction: props.transaction.id, is_draft: props.transaction.is_draft }))
}

const handleBack = () => router.visit(route('dashboard'))
</script>


<template>
    <AuthenticatedLayout :fullWidth="true" :hideNav="true">
        <Head :title="$t('transaction.titleEdit')" />
        <div class="fixed inset-0 z-60 flex flex-col bg-[var(--color-surface-base)] text-[var(--color-text-primary)]" :class="isDesktopLayout ? 'lg:relative lg:inset-auto lg:z-0' : ''" style="height: 100dvh; padding-bottom: env(safe-area-inset-bottom, 0px);">

            <!-- APP BAR -->
            <div class="shrink-0 bg-[var(--color-surface-raised)] border-b border-[var(--color-border-subtle)]">
                <div class="flex items-start justify-between gap-3 px-4 pt-3 pb-2">
                    <div class="min-w-0">
                        <h1 class="text-[20px] leading-7 font-bold tracking-tight text-[var(--color-text-primary)] truncate">{{ $t('transaction.titleEdit') }}</h1>
                        <p class="text-[12px] leading-4 text-[var(--color-text-muted)] mt-0.5">
                            {{ $t('transaction.stepOf', { step: formStep, total: mainTab === 'Transfer' ? 2 : 3 }) }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button type="button" @click="destroy" class="w-11 h-11 flex items-center justify-center rounded-full text-[var(--color-on-error-container)] bg-[var(--color-error-container)] hover:opacity-90 active:scale-95 transition-all" :aria-label="$t('transaction.deleteTitle')">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                        <button type="button" @click="goBack" class="w-11 h-11 flex items-center justify-center rounded-full text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] hover:text-[var(--color-text-primary)] active:scale-95 transition-colors" :aria-label="$t('common.close')">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Breadcrumb progress -->
                <div class="flex items-center gap-1.5 px-4 pb-3 overflow-x-auto no-scrollbar">
                    <button type="button" @click="resetToStep(1)" :aria-label="activeTypeItem?.label"
                        class="min-w-0 flex items-center gap-1.5 h-8 px-3 rounded-full text-[11px] leading-4 font-semibold tracking-[0.04em] uppercase transition-colors active:scale-95 border"
                        :class="formStep === 1 ? 'bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] border-[var(--color-primary)]' : 'bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] border-transparent hover:bg-[var(--color-surface-container-high)]'">
                        <span class="inline-flex items-center gap-1.5 min-w-0">
                            <AppIcon :icon="activeTypeItem?.icon" iconClass="w-4 h-4 shrink-0" />
                            <span v-if="formStep < 3" class="truncate">{{ activeTypeItem?.label }}</span>
                        </span>
                    </button>

                    <svg class="w-3.5 h-3.5 text-[var(--color-text-disabled)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>

                    <!-- Step 2 chip — Transfer -->
                    <div v-if="mainTab === 'Transfer'"
                        class="flex items-center h-8 px-3 rounded-full text-[11px] leading-4 font-semibold tracking-[0.04em] uppercase shrink-0 border"
                        :class="formStep === 2 ? typeTheme.chipStep : 'bg-[var(--color-surface-container-low)] text-[var(--color-text-disabled)] border-transparent'">
                        2 · Transfer
                    </div>
                    <!-- Step 2 chip — non-Transfer -->
                    <button v-else type="button" @click="resetToStep(2)"
                        class="min-w-0 flex items-center gap-1.5 h-8 px-3 rounded-full text-[11px] leading-4 font-semibold tracking-[0.04em] uppercase transition-colors active:scale-95 border"
                        :class="formStep === 2 ? typeTheme.chipStep : 'bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] border-transparent ' + typeTheme.hover">
                        <span v-if="formStep > 2 && selectedCategory" class="inline-flex items-center gap-1.5 min-w-0">
                            <AppIcon :icon="selectedCategory.icon" :class="['w-4 h-4 shrink-0', getCategoryIconColor(selectedCategory?.type?.name)]" />
                            <span class="truncate">{{ selectedCategory.category_name }}</span>
                        </span>
                        <span v-else>2 · {{ $t('transaction.category') }}</span>
                    </button>
                    <template v-if="mainTab !== 'Transfer'">
                        <svg v-if="formStep >= 3" class="w-3.5 h-3.5 text-[var(--color-text-disabled)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        <div v-if="formStep >= 3" class="flex items-center h-8 px-3 rounded-full text-[11px] leading-4 font-semibold tracking-[0.04em] uppercase shrink-0 border" :class="typeTheme.chipStep">3 · {{ $t('transaction.amount') }}</div>
                    </template>
                </div>
            </div>

            <!-- STEP 1: GANTI TIPE -->
            <Transition enter-active-class="transition-all duration-300 ease-out" enter-from-class="opacity-0 scale-[0.98]" enter-to-class="opacity-100 scale-100" leave-active-class="transition-all duration-200 ease-in" leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-[0.98]">
                <div v-if="formStep === 1" class="flex-1 overflow-y-auto no-scrollbar flex flex-col justify-center px-4 py-6">
                    <div class="w-full sm:max-w-md mx-auto">
                        <div class="text-center mb-5">
                            <h2 class="text-[24px] leading-8 font-bold tracking-tight text-[var(--color-text-primary)]">{{ $t('transaction.selectType') }}</h2>
                        </div>
                        <div class="grid grid-cols-1 gap-2.5">
                            <button v-for="item in TYPE_ITEMS" :key="item.tab" type="button" @click="selectType(item.tab)"
                                class="w-full flex items-center gap-3 p-3 rounded-[16px] bg-[var(--color-surface-raised)] border text-left active:scale-[0.99] transition-colors"
                                :class="item.tab === mainTab ? 'border-[var(--color-primary)]' : 'border-[var(--color-border-subtle)] hover:border-[var(--color-outline-variant)]'">
                                <span class="w-11 h-11 rounded-[12px] flex items-center justify-center shrink-0" :class="item.tile">
                                    <AppIcon :icon="item.icon" iconClass="w-6 h-6" />
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-[16px] leading-6 font-semibold text-[var(--color-text-primary)]">{{ item.label }}</span>
                                    <span class="block text-[13px] leading-5 text-[var(--color-text-muted)] truncate">{{ item.desc }}</span>
                                </span>
                                <span v-if="item.tab === mainTab" class="w-5 h-5 rounded-full bg-[var(--color-primary)] text-[var(--color-on-primary)] text-[10px] flex items-center justify-center shrink-0">✓</span>
                                <svg v-else class="w-5 h-5 shrink-0 text-[var(--color-text-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>

            <!-- STEP 2: KATEGORI / KONFIGURASI -->
            <Transition enter-active-class="transition-all duration-300 ease-out" enter-from-class="opacity-0 translate-y-4" enter-to-class="opacity-100 translate-y-0" leave-active-class="transition-all duration-200 ease-in" leave-from-class="opacity-100 translate-y-0" leave-to-class="opacity-0 translate-y-4">
                <div v-if="formStep === 2" class="flex-1 flex flex-col min-h-0 overflow-hidden">

                    <!-- Sub-tab Debt/Receivable -->
                    <div v-if="mainTab === 'Debt' || mainTab === 'Receivable'" class="shrink-0 px-4 pt-3 pb-2">
                        <div class="grid grid-cols-2 gap-1 h-11 p-1 rounded-full bg-[var(--color-surface-container)]">
                            <button type="button" @click="setDebtSubTab(mainTab === 'Debt' ? 'income' : 'expense')"
                                class="w-full h-full rounded-full text-[12px] leading-4 font-semibold transition-colors"
                                :class="debtSubTab === (mainTab === 'Debt' ? 'income' : 'expense') ? typeTheme.btnActive : 'text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)]'">
                                {{ mainTab === 'Debt' ? $t('transaction.debt.receive') : $t('transaction.receivable.give') }}
                            </button>
                            <button type="button" @click="setDebtSubTab(mainTab === 'Debt' ? 'expense' : 'income')"
                                class="w-full h-full rounded-full text-[12px] leading-4 font-semibold transition-colors"
                                :class="debtSubTab === (mainTab === 'Debt' ? 'expense' : 'income') ? typeTheme.btnActive : 'text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)]'">
                                {{ mainTab === 'Debt' ? $t('transaction.debt.pay') : $t('transaction.receivable.collect') }}
                            </button>
                        </div>
                    </div>

                    <!-- Transfer: form lengkap 2-step -->
                    <div v-if="mainTab === 'Transfer'" class="flex-1 flex flex-col min-h-0 overflow-hidden">

                        <div class="flex-1 overflow-y-auto no-scrollbar px-4 pt-3 pb-2 space-y-3">

                            <!-- Error banner -->
                            <div v-if="Object.keys(transferErrors).length || Object.keys(form.errors).length"
                                class="p-3 rounded-[12px] bg-[var(--color-error-container)] text-[var(--color-on-error-container)]">
                                <p v-for="(err, key) in {...transferErrors, ...form.errors}" :key="key"
                                    class="text-[12px] leading-4 font-medium">{{ err }}</p>
                            </div>

                            <!-- Wallet picker dengan swap -->
                            <div class="bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] p-4">
                                <p class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)] mb-3 text-center">{{ $t('transaction.transferFunds') }}</p>

                                <button type="button" @click="openWalletModal('source')"
                                    class="w-full flex items-center gap-3 bg-[var(--color-surface-container)] border rounded-[12px] px-3 py-3 active:scale-[0.99] transition-transform text-left"
                                    :class="transferErrors.source ? 'border-[var(--color-error)]' : selectedSourceWallet ? 'border-[var(--color-transfer-border)]' : 'border-dashed border-[var(--color-outline-variant)]'">
                                    <span class="w-10 h-10 rounded-[10px] bg-[var(--color-surface-raised)] flex items-center justify-center shrink-0" :class="selectedSourceWallet ? typeTheme.accentText : 'text-[var(--color-text-disabled)]'">
                                        <AppIcon :icon="selectedSourceWallet?.icon" :fallback="selectedSourceWallet ? 'wallet' : 'circle-plus'" iconClass="w-5 h-5" />
                                    </span>
                                    <span class="flex-1 min-w-0">
                                        <span class="block text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)]">{{ $t('transaction.detail.from') }}</span>
                                        <span class="block text-[15px] leading-6 font-semibold truncate" :class="selectedSourceWallet ? 'text-[var(--color-text-primary)]' : 'text-[var(--color-text-muted)]'">
                                            {{ selectedSourceWallet?.name || $t('transaction.chooseSourceWallet') }}
                                        </span>
                                        <span v-if="selectedSourceWallet" class="block text-[12px] leading-4 text-[var(--color-text-muted)] mt-0.5 tnum">
                                            Rp {{ parseInt(selectedSourceWallet.balance).toLocaleString('id-ID') }}
                                        </span>
                                    </span>
                                    <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </button>

                                <label v-if="selectedSourceWallet"
                                    class="flex items-center gap-2.5 mt-2.5 px-1 min-h-11 cursor-pointer select-none">
                                    <input type="checkbox" v-model="transferAll"
                                        class="w-5 h-5 rounded-[6px] border-[var(--color-outline)] bg-[var(--color-surface-raised)] text-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/30" />
                                    <span class="text-[12px] leading-4 font-medium text-[var(--color-text-secondary)]">{{ $t('transaction.allBalance') }}</span>
                                </label>

                                <div class="flex items-center justify-center my-1">
                                    <button type="button" @click="swapWallets"
                                        class="w-10 h-10 rounded-full bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] flex items-center justify-center active:scale-90 transition-all hover:opacity-90"
                                        :class="isSwapping ? 'rotate-180' : ''"
                                        style="transition: transform 0.35s cubic-bezier(0.34,1.56,0.64,1)"
                                        aria-label="Tukar dompet asal dan tujuan">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4M17 8v12m0 0l4-4m-4 4l-4-4"/>
                                        </svg>
                                    </button>
                                </div>

                                <button type="button" @click="openWalletModal('dest')"
                                    class="w-full flex items-center gap-3 bg-[var(--color-surface-container)] border rounded-[12px] px-3 py-3 active:scale-[0.99] transition-transform text-left"
                                    :class="transferErrors.dest ? 'border-[var(--color-error)]' : selectedDestWallet ? typeTheme.accentBorder : 'border-dashed border-[var(--color-outline-variant)]'">
                                    <span class="w-10 h-10 rounded-[10px] bg-[var(--color-surface-raised)] flex items-center justify-center shrink-0" :class="selectedDestWallet ? typeTheme.accentText : 'text-[var(--color-text-disabled)]'">
                                        <AppIcon :icon="selectedDestWallet?.icon" :fallback="selectedDestWallet ? 'wallet' : 'circle-plus'" iconClass="w-5 h-5" />
                                    </span>
                                    <span class="flex-1 min-w-0">
                                        <span class="block text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)]">{{ $t('transaction.detail.to') }}</span>
                                        <span class="block text-[15px] leading-6 font-semibold truncate" :class="selectedDestWallet ? 'text-[var(--color-text-primary)]' : 'text-[var(--color-text-muted)]'">
                                            {{ selectedDestWallet?.name || $t('transaction.chooseDestWallet') }}
                                        </span>
                                        <span v-if="selectedDestWallet" class="block text-[12px] leading-4 text-[var(--color-text-muted)] mt-0.5 tnum">
                                            Rp {{ parseInt(selectedDestWallet.balance).toLocaleString('id-ID') }}
                                        </span>
                                    </span>
                                    <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </button>
                            </div>

                            <!-- Catatan -->
                            <div class="flex items-center gap-3 bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[12px] px-4 h-[52px]">
                                <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                <input v-model="form.notes" type="text" :placeholder="$t('transaction.notePlaceholder')"
                                    class="flex-1 bg-transparent border-none text-[14px] leading-5 text-[var(--color-text-primary)] placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none" />
                            </div>

                        </div>

                        <!-- Nominal + action bar -->
                        <div class="shrink-0 px-4 pb-2 pt-1 border-t border-[var(--color-border-subtle)]">
                            <div class="text-center py-2">
                                <p class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)] mb-0.5">{{ $t('transaction.amount') }}</p>
                                <p class="tnum text-[32px] leading-10 font-bold tracking-tight"
                                    :class="transferErrors.amount ? 'text-[var(--color-error)]' : 'text-[var(--color-text-primary)]'">
                                    <span class="text-[18px] leading-7 font-semibold text-[var(--color-text-muted)] mr-1">Rp</span>{{ parseInt(rawAmount || 0).toLocaleString('id-ID') }}
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <button type="button" @click="dateModalTarget = 'transaction'; showDateModal = true"
                                    class="flex-1 h-12 rounded-full bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] flex items-center justify-center gap-2 text-[12px] leading-4 font-semibold text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] active:scale-[0.98] transition-colors">
                                    <svg class="w-4 h-4 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    {{ isTodayDateOnly(form.date) ? $t('transaction.today') : formatDate(form.date, { day: 'numeric', month: 'short' }) }}
                                </button>
                                <button type="button" @click="showKeypad = !showKeypad"
                                    class="w-12 h-12 rounded-full border flex items-center justify-center shrink-0 active:scale-95 transition-colors"
                                    :class="showKeypad ? typeTheme.keypadToggle : 'bg-[var(--color-surface-raised)] border-[var(--color-border-subtle)] text-[var(--color-text-secondary)]'">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                </button>
                                <button type="button" @click="submitTransfer" :disabled="form.processing"
                                    class="flex-1 h-12 rounded-full bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)] flex items-center justify-center gap-2 text-[14px] leading-5 font-semibold active:scale-[0.99] transition-colors disabled:opacity-50">
                                    <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    {{ $t('common.save') }}
                                </button>
                            </div>
                        </div>

                        <div v-show="showKeypad" class="shrink-0 px-4 pb-3 pt-1">
                            <AmountKeypad @key="handleKeypad" />
                        </div>
                    </div>

                    <!-- Debt/Receivable: nama pihak -->
                    <div v-else-if="['Debt', 'Receivable'].includes(mainTab)" class="flex-1 overflow-y-auto no-scrollbar px-4 pt-4 pb-6 space-y-4">
                        <div class="text-center mb-1">
                            <h2 class="text-[20px] leading-7 font-bold tracking-tight text-[var(--color-text-primary)]">{{ $t('transaction.relatedParty') }}</h2>
                        </div>
                        <input type="text" v-model="form.subject" :placeholder="$t('transaction.namePlaceholder')" @input="form.subject = $event.target.value.toUpperCase()"
                            class="w-full h-[52px] bg-[var(--color-surface-raised)] border border-[var(--color-outline-variant)] rounded-[12px] px-4 text-center text-[16px] font-semibold text-[var(--color-text-primary)] placeholder:text-[var(--color-text-muted)] focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/25 uppercase" :class="typeTheme.focusBorder" />
                        <div v-if="activeSubjects?.length" class="flex flex-wrap gap-2 justify-center">
                            <button v-for="sub in activeSubjects" :key="sub.name" type="button" @click="form.subject = sub.name"
                                class="inline-flex items-center gap-1.5 h-9 px-3 rounded-full text-[12px] leading-4 font-semibold border transition-colors active:scale-95"
                                :class="form.subject === sub.name ? typeTheme.activePill : 'bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] border-transparent hover:text-[var(--color-text-primary)]'">
                                <span class="uppercase">{{ sub.name }}</span>
                                <span v-if="sub.balance" class="text-[11px] font-medium text-[var(--color-text-muted)] tnum">Rp{{ parseInt(sub.balance).toLocaleString('id-ID') }}</span>
                            </button>
                        </div>
                        <div v-if="(activeType === 'Debt' && debtSubTab === 'income') || (activeType === 'Receivable' && debtSubTab === 'expense')"
                            class="p-4 bg-[var(--color-surface-raised)] rounded-[16px] border border-[var(--color-border-subtle)] space-y-3">
                            <div class="flex items-center gap-2.5 min-h-11">
                                <input type="checkbox" id="has_due" :checked="form.due_date_type !== null" @change="form.due_date_type = $event.target.checked ? 'fixed' : null"
                                    class="w-5 h-5 rounded-[6px] border-[var(--color-outline)] bg-[var(--color-surface-raised)] text-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/30" />
                                <label for="has_due" class="text-[13px] leading-5 font-semibold text-[var(--color-text-secondary)] cursor-pointer">{{ $t('transaction.hasDueDate') }}</label>
                            </div>
                            <template v-if="form.due_date_type !== null">
                                <div class="flex gap-1 p-1 rounded-full bg-[var(--color-surface-container)]">
                                    <button type="button" @click="form.due_date_type = 'fixed'" class="flex-1 h-9 rounded-full text-[12px] leading-4 font-semibold transition-colors" :class="form.due_date_type === 'fixed' ? typeTheme.bgActive : 'text-[var(--color-text-secondary)]'">{{ $t('transaction.fixedDate') }}</button>
                                    <button type="button" @click="form.due_date_type = 'monthly'" class="flex-1 h-9 rounded-full text-[12px] leading-4 font-semibold transition-colors" :class="form.due_date_type === 'monthly' ? typeTheme.bgActive : 'text-[var(--color-text-secondary)]'">{{ $t('transaction.everyMonth') }}</button>
                                    <button type="button" @click="form.due_date_type = 'daily'" class="flex-1 h-9 rounded-full text-[12px] leading-4 font-semibold transition-colors" :class="form.due_date_type === 'daily' ? typeTheme.bgActive : 'text-[var(--color-text-secondary)]'">{{ $t('transaction.everyDay') }}</button>
                                </div>
                                <button v-if="form.due_date_type === 'fixed'" type="button" @click="dateModalTarget = 'due_date'; showDateModal = true"
                                    class="w-full h-12 bg-[var(--color-surface-container)] border border-[var(--color-border-subtle)] rounded-[12px] text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] flex items-center justify-center gap-2">
                                    <svg class="w-4 h-4 text-[var(--color-text-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    {{ form.due_date ? formatDate(form.due_date, { day: 'numeric', month: 'short', year: 'numeric' }) : $t('transaction.chooseDate') }}
                                </button>
                                <input v-if="form.due_date_type === 'monthly'" type="number" min="1" max="31" v-model="form.due_date_interval" :placeholder="$t('transaction.dayPlaceholder')" class="w-full h-12 bg-[var(--color-surface-container)] border border-[var(--color-border-subtle)] rounded-[12px] px-3 text-[14px] text-[var(--color-text-primary)] focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/25 text-center" :class="typeTheme.focusBorder" />
                                <input v-if="form.due_date_type === 'daily'" type="number" min="1" v-model="form.due_date_interval" :placeholder="$t('transaction.cyclePlaceholder')" class="w-full h-12 bg-[var(--color-surface-container)] border border-[var(--color-border-subtle)] rounded-[12px] px-3 text-[14px] text-[var(--color-text-primary)] focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/25 text-center" :class="typeTheme.focusBorder" />
                            </template>
                        </div>
                        <button type="button" @click="goToNominal" class="w-full h-12 rounded-full text-[14px] leading-5 font-semibold transition-colors active:scale-[0.99]" :class="typeTheme.btnSolid">{{ $t('transaction.nextNominal') }}</button>
                    </div>

                    <!-- Income/Expense: grid kategori -->
                    <div v-else class="flex-1 flex flex-col min-h-0 overflow-hidden">
                        <div class="shrink-0 px-4 pt-4 pb-3 text-center">
                            <h2 class="text-[20px] leading-7 font-bold tracking-tight text-[var(--color-text-primary)]">{{ $t('transaction.chooseCategory') }}</h2>
                        </div>
                        <div class="flex-1 overflow-y-auto no-scrollbar px-4 pb-6">
                            <div v-if="activeCategories.length" class="grid grid-cols-3 gap-2.5">
                                <button v-for="cat in activeCategories" :key="cat.id" type="button" @click="selectCategory(cat); goToNominal()"
                                    class="relative flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-[12px] border transition-colors active:scale-[0.98] min-h-[92px]"
                                    :class="form.category_id === cat.id ? typeTheme.selected : `bg-[var(--color-surface-raised)] border-[var(--color-border-subtle)] ${typeTheme.hover}`">
                                    <span class="w-10 h-10 rounded-[10px] bg-[var(--color-surface-container)] flex items-center justify-center">
                                        <AppIcon :icon="cat.icon" fallback="folder" :class="['w-5 h-5', getCategoryIconColor(cat.type?.name)]" />
                                    </span>
                                    <span class="text-[12px] leading-4 font-medium text-center w-full line-clamp-2" :class="form.category_id === cat.id ? 'text-[var(--color-text-primary)]' : 'text-[var(--color-text-secondary)]'">{{ cat.category_name }}</span>
                                    <span v-if="form.category_id === cat.id" class="absolute top-2 right-2 w-4 h-4 rounded-full text-[10px] flex items-center justify-center text-[var(--color-surface-base)]"
                                        :class="typeTheme.check">✓</span>
                                </button>
                                <Link v-if="['Expense','Income'].includes(mainTab)" :href="route('categories.create', { type: mainTab })"
                                    class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-[12px] border border-dashed active:scale-[0.98] min-h-[92px] transition-colors"
                                    :class="typeTheme.add">
                                    <span class="w-10 h-10 rounded-full border border-current flex items-center justify-center">
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                                    </span>
                                    <span class="text-[12px] leading-4 font-semibold text-center w-full line-clamp-2">{{ $t('transaction.addCategory') }}</span>
                                </Link>
                            </div>
                            <div v-else class="rounded-[16px] border border-dashed border-[var(--color-outline-variant)] bg-[var(--color-surface-raised)] p-8 text-center">
                                <p class="text-[14px] leading-5 font-medium text-[var(--color-text-secondary)] mb-2">{{ $t('transaction.noCategory') }}</p>
                                <Link :href="route('categories.create', { type: mainTab })" class="inline-flex items-center gap-1 text-[13px] leading-5 font-semibold" :class="typeTheme.categoryLink">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                                    {{ $t('transaction.addCategory') }}
                                </Link>
                            </div>
                        </div>
                    </div>

                </div>
            </Transition>

            <!-- STEP 3: NOMINAL PANEL -->
            <Transition enter-active-class="transition-all duration-300 ease-out" enter-from-class="opacity-0 translate-y-8" enter-to-class="opacity-100 translate-y-0">
                <form v-if="formStep >= 3 && mainTab !== 'Transfer'" @submit.prevent="submit" class="flex-1 flex flex-col min-h-0 overflow-hidden border-t border-[var(--color-border-subtle)]">

                    <!-- Error banner -->
                    <div v-if="Object.keys(form.errors).length" class="shrink-0 mx-4 mt-3 p-3 rounded-[12px] bg-[var(--color-error-container)] text-[var(--color-on-error-container)]">
                        <p v-for="(err, key) in form.errors" :key="key" class="text-[12px] leading-4 font-medium">{{ err }}</p>
                    </div>

                    <!-- Scrollable: catatan + dompet -->
                    <div class="flex-1 overflow-y-auto no-scrollbar px-4 pt-3 pb-2 space-y-3">
                        <div class="flex items-center gap-3 bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[12px] px-4 h-[52px]">
                            <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            <input v-model="form.notes" type="text" :placeholder="$t('transaction.notePlaceholder')" class="flex-1 bg-transparent border-none text-[14px] leading-5 text-[var(--color-text-primary)] placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none" />
                        </div>
                        <button type="button" @click="openWalletModal(isMoneyIn ? 'dest' : 'source')" class="w-full flex items-center gap-3 bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[12px] px-3 py-2.5 active:scale-[0.99] transition-transform text-left">
                            <span class="w-10 h-10 rounded-[10px] bg-[var(--color-surface-container)] flex items-center justify-center shrink-0" :class="(isMoneyIn ? selectedDestWallet : selectedSourceWallet) ? typeTheme.accentText : 'text-[var(--color-text-disabled)]'">
                                <AppIcon :icon="(isMoneyIn ? selectedDestWallet : selectedSourceWallet)?.icon" :fallback="(isMoneyIn ? selectedDestWallet : selectedSourceWallet) ? 'wallet' : 'circle-plus'" iconClass="w-5 h-5" />
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)]">{{ $t('transaction.wallet') }}</span>
                                <span class="block text-[15px] leading-6 font-semibold text-[var(--color-text-primary)] truncate">{{ (isMoneyIn ? selectedDestWallet : selectedSourceWallet)?.name || $t('transaction.chooseWallet') }}</span>
                            </span>
                            <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </button>

                        <!-- Lunasi checkbox -->
                        <label v-if="['Debt', 'Receivable'].includes(mainTab) && debtBalance > 0"
                            class="flex items-center gap-2.5 px-1 min-h-11 cursor-pointer select-none">
                            <input type="checkbox" v-model="lunasi"
                                class="w-5 h-5 rounded-[6px] border-[var(--color-outline)] bg-[var(--color-surface-raised)] text-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/30" />
                            <span class="text-[13px] leading-5 font-semibold text-[var(--color-text-secondary)]">
                                {{ mainTab === 'Debt' ? $t('transaction.settle') : $t('transaction.collectAll') }}
                            </span>
                            <span class="text-[13px] leading-5 font-semibold ml-auto tnum" :class="typeTheme.accentText">Rp {{ parseInt(debtBalance).toLocaleString('id-ID') }}</span>
                        </label>

                        <!-- Info khusus Edit: waktu dibuat & diperbarui -->
                        <div class="flex gap-2">
                            <div class="flex-1 bg-[var(--color-surface-container-low)] border border-[var(--color-border-subtle)] rounded-[12px] px-3 py-2.5 flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/></svg>
                                <div class="min-w-0">
                                    <p class="text-label-sm leading-4 font-semibold text-[var(--color-text-muted)] uppercase tracking-[0.06em] mb-0.5">{{ $t('transaction.created') }}</p>
                                    <p class="text-[12px] leading-4 font-medium text-[var(--color-text-secondary)] truncate">
                                        {{ transaction.created_at ? new Date(transaction.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—' }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex-1 bg-[var(--color-surface-container-low)] border border-[var(--color-border-subtle)] rounded-[12px] px-3 py-2.5 flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                <div class="min-w-0">
                                    <p class="text-label-sm leading-4 font-semibold text-[var(--color-text-muted)] uppercase tracking-[0.06em] mb-0.5">{{ $t('transaction.updated') }}</p>
                                    <p class="text-[12px] leading-4 font-medium text-[var(--color-text-secondary)] truncate">
                                        {{ transaction.updated_at ? new Date(transaction.updated_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—' }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Nominal + action row -->
                    <div class="shrink-0 px-4 pb-2 pt-1">
                        <div class="text-center py-2">
                            <p class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)] mb-0.5">{{ $t('transaction.amount') }}</p>
                            <p class="tnum text-[32px] leading-10 font-bold tracking-tight text-[var(--color-text-primary)]">
                                <span class="text-[18px] leading-7 font-semibold text-[var(--color-text-muted)] mr-1">Rp</span>{{ parseInt(rawAmount || 0).toLocaleString('id-ID') }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="dateModalTarget = 'transaction'; showDateModal = true"
                                class="flex-1 h-12 rounded-full bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] flex items-center justify-center gap-2 text-[12px] leading-4 font-semibold text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] active:scale-[0.98] transition-colors">
                                <svg class="w-4 h-4 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                {{ isTodayDateOnly(form.date) ? $t('transaction.today') : formatDate(form.date, { day: 'numeric', month: 'short' }) }}
                            </button>
                            <button type="button" @click="showKeypad = !showKeypad"
                                class="w-12 h-12 rounded-full border flex items-center justify-center shrink-0 active:scale-95 transition-colors"
                                :class="showKeypad ? typeTheme.keypadToggle : 'bg-[var(--color-surface-raised)] border-[var(--color-border-subtle)] text-[var(--color-text-secondary)]'">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            </button>
                            <button type="submit" :disabled="form.processing"
                                class="flex-1 h-12 rounded-full bg-[var(--color-primary)] text-[var(--color-on-primary)] hover:bg-[var(--color-brand-hover)] flex items-center justify-center gap-2 text-[14px] leading-5 font-semibold active:scale-[0.99] transition-colors disabled:opacity-50">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                {{ $t('common.save') }}
                            </button>
                        </div>
                    </div>

                    <div v-show="showKeypad" class="shrink-0 px-4 pb-3 pt-1">
                        <AmountKeypad @key="handleKeypad" />
                    </div>
                </form>
            </Transition>

        </div>

        <!-- MODAL: TANGGAL -->
        <Teleport to="body">
            <div v-if="showDateModal" class="fixed inset-0 z-[200] flex flex-col justify-end bg-black/50 backdrop-blur-sm" @click.self="showDateModal = false">
                <div class="w-full sm:max-w-xl mx-auto bg-[var(--color-surface-raised)] rounded-t-[24px] px-4 pt-3 pb-8 animate-slide-up shadow-xl">
                    <div class="w-10 h-1 rounded-full bg-[var(--color-outline-variant)] mx-auto mb-4 cursor-pointer" @click="showDateModal = false"></div>
                    <h3 class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)] mb-4 text-center">{{ $t('transaction.chooseDate') }}</h3>
                    <div class="flex gap-2 mb-3">
                        <button @click="setDate(0)" class="flex-1 h-11 rounded-full bg-[var(--color-surface-container)] text-[13px] leading-5 font-semibold text-[var(--color-text-primary)] hover:bg-[var(--color-surface-container-high)] active:scale-95 transition-colors">{{ $t('transaction.today') }}</button>
                        <button @click="setDate(-1)" class="flex-1 h-11 rounded-full bg-[var(--color-surface-container)] text-[13px] leading-5 font-semibold text-[var(--color-text-primary)] hover:bg-[var(--color-surface-container-high)] active:scale-95 transition-colors">{{ $t('transaction.yesterday') }}</button>
                    </div>
                    <div class="bg-[var(--color-surface-container-low)] border border-[var(--color-border-subtle)] rounded-[16px] p-4">
                        <div class="flex justify-between items-center mb-3">
                            <button type="button" @click="prevCalendarMonth" class="w-9 h-9 flex items-center justify-center rounded-full text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] active:scale-95 transition-colors">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                            </button>
                            <span class="text-[14px] leading-5 font-semibold text-[var(--color-text-primary)]">{{ monthNames[currentMonth] }} {{ currentYear }}</span>
                            <button type="button" @click="nextCalendarMonth" class="w-9 h-9 flex items-center justify-center rounded-full text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] active:scale-95 transition-colors">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            </button>
                        </div>
                        <div class="grid grid-cols-7 mb-1.5">
                            <span v-for="d in ['Sen','Sel','Rab','Kam','Jum','Sab','Min']" :key="d" class="text-center text-[11px] leading-4 font-semibold text-[var(--color-text-muted)]">{{ d }}</span>
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <div v-for="n in firstDayOfMonth" :key="'e'+n" class="h-9"></div>
                            <button v-for="day in daysInMonth" :key="day" type="button" @click="selectSpecificDate(day)"
                                class="h-9 w-full flex items-center justify-center text-[14px] leading-5 font-semibold rounded-full transition-colors active:scale-90"
                                :class="(dateModalTarget === 'due_date' ? form.due_date : form.date) === [currentYear, String(currentMonth+1).padStart(2,'0'), String(day).padStart(2,'0')].join('-') ? typeTheme.dateSelected : 'text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)]'">{{ day }}</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODAL: DOMPET -->
            <div v-if="showWalletModal" class="fixed inset-0 z-[200] flex flex-col justify-end bg-black/50 backdrop-blur-sm" @click.self="showWalletModal = false">
                <div class="w-full sm:max-w-xl mx-auto bg-[var(--color-surface-raised)] rounded-t-[24px] px-4 pt-3 pb-8 animate-slide-up shadow-xl">
                    <div class="w-10 h-1 rounded-full bg-[var(--color-outline-variant)] mx-auto mb-4 cursor-pointer" @click="showWalletModal = false"></div>
                    <h3 class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)] mb-4 text-center">{{ $t('transaction.chooseWallet') }}</h3>
                    <div class="overflow-y-auto no-scrollbar space-y-2 max-h-[55vh]">
                        <div v-for="w in availableWallets" :key="w.id" @click="selectWallet(w)"
                            class="bg-[var(--color-surface-container)] border border-transparent p-3 rounded-[12px] flex items-center gap-3 cursor-pointer active:scale-[0.99] transition-colors hover:border-[var(--color-outline-variant)]" :class="typeTheme.walletHover">
                            <span class="w-11 h-11 rounded-[12px] bg-[var(--color-surface-raised)] flex items-center justify-center shrink-0" :class="typeTheme.accentText">
                                <AppIcon :icon="w.icon" fallback="wallet" iconClass="w-6 h-6" />
                            </span>
                            <div class="flex-1 min-w-0">
                                <p class="text-[15px] leading-6 font-semibold text-[var(--color-text-primary)] truncate">{{ w.name }}</p>
                                <p class="text-[12px] leading-4 font-medium mt-0.5 tnum text-[var(--color-text-muted)]">Rp {{ new Intl.NumberFormat('id-ID').format(w.balance) }}</p>
                            </div>
                            <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- MODAL: HAPUS -->
        <BaseModal :show="showDeleteConfirm" max-width="sm" @close="showDeleteConfirm = false">
            <div class="text-center px-1">
                <div class="w-14 h-14 rounded-full bg-[var(--color-error-container)] text-[var(--color-on-error-container)] mx-auto flex items-center justify-center mb-4">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </div>
                <h3 class="text-[18px] leading-7 font-semibold text-[var(--color-text-primary)] mb-2">{{ $t('transaction.deleteTitle') }}</h3>
                <p class="text-[14px] leading-5 text-[var(--color-text-secondary)] mb-6">{{ $t('transaction.deleteWarn') }}</p>
            </div>
            <template #footer>
                <button type="button" @click="showDeleteConfirm = false" class="flex-1 h-11 rounded-full bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] text-[14px] leading-5 font-semibold hover:bg-[var(--color-surface-container-high)] transition-colors">{{ $t('btn.no') }}</button>
                <button type="button" @click="confirmDelete" class="flex-1 h-11 rounded-full bg-[var(--color-error)] text-[var(--color-on-error)] text-[14px] leading-5 font-semibold hover:opacity-90 transition-all active:scale-[0.98]">{{ $t('btn.yes') }}</button>
            </template>
        </BaseModal>

    </AuthenticatedLayout>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar { display: none; }
.no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
@keyframes slide-up { from { transform: translateY(100%); } to { transform: translateY(0); } }
.animate-slide-up { animation: slide-up 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
</style>
