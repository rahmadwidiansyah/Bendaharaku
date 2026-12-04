<script setup>
import TransactionDetailModal from '@/Components/TransactionDetailModal.vue'
import PortfolioCard from '@/Pages/Dashboard/PortfolioCard.vue'
import UpcomingDebts from '@/Pages/Dashboard/UpcomingDebts.vue'
import { Head, router } from '@inertiajs/vue3'
import { ref, computed, watch, onUnmounted } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { useBalanceVisibility } from '@/Composables/useBalanceVisibility'
import { useLayoutPreference } from '@/Composables/useLayoutPreference'
import { useCalendar } from '@/Composables/useCalendar'
import { formatNumber, formatCompact, formatDate, parseDateOnly } from '@/utils/format.js'
import AppIcon from '@/Components/AppIcon.vue'
import { getCategoryIconColor } from '@/Composables/useIcon.js'

const { t } = useI18n()

const { isDesktopLayout } = useLayoutPreference()
const { isBalanceVisible, toggleVisibility } = useBalanceVisibility()

// Map dipindah keluar dari setup() supaya tidak dibuat ulang tiap kali
// getTypeName/typeVariant dipanggil (dipanggil berkali-kali per transaksi per render).
const TYPE_NAME_KEYS = {
	Income: 'types.income',
	Expense: 'types.expense',
	Transfer: 'types.transfer',
	Debt: 'types.debt',
	Receivable: 'types.receivable',
}

const props = defineProps({
	totalPortfolio: Number,
	totalLiquid: Number,
	totalInvest: Number,
	totalHutang: Number,
	totalPiutang: Number,
	thisMonthIncome: Number,
	thisMonthExpense: Number,
	transactions: Object,
	dailyTotals: Object,
	calendarMarkers: Array,
	listLimit: Number,
	pinnedWallets: Array,
	wallets: Array,
	startDate: String,
	endDate: String,
	filters: Object,
	upcomingDebts: Array,
})

// ─── Transaction modal ────────────────────────────────────────────
const showModal = ref(false)
const selectedTransaction = ref(null)

const openModal = (trx) => {
	selectedTransaction.value = trx
	showModal.value = true
}

// ─── Filter type ──────────────────────────────────────────────────
const type = ref(props.filters?.type || '')
const showSortModal = ref(false)

const setType = (newType) => {
	type.value = newType
	showSortModal.value = false
}

watch(type, () => {
	router.get(
		route('dashboard'),
		{ type: type.value, start_date: props.startDate, end_date: props.endDate },
		{ preserveState: true, replace: true },
	)
})

// ─── History tabs ─────────────────────────────────────────────────
const collapsedDates = ref({})
const activeHistoryTab = ref('detail')

const toggleDate = (dateKey) => {
	collapsedDates.value[dateKey] = !collapsedDates.value[dateKey]
}

// ─── State halaman daftar (halaman 1 dari server + append) ─────────────
// Subtotal grup diambil dari dailyTotals server (mencakup SELURUH rentang,
// bukan hanya baris yang sudah dimuat) agar benar saat dipaginasi.
const rows = ref([...(props.transactions?.data || [])])
const nextCursor = ref(props.transactions?.next_cursor || null)
const hasMore = ref(!!props.transactions?.has_more)
const totals = ref({ ...(props.dailyTotals || {}) })
const isLoadingMore = ref(false)
const loadError = ref(null)
let loadAbort = null

const resetListFromProps = () => {
	rows.value = [...(props.transactions?.data || [])]
	nextCursor.value = props.transactions?.next_cursor || null
	hasMore.value = !!props.transactions?.has_more
	totals.value = { ...(props.dailyTotals || {}) }
	fullyLoadedDates.value = new Set()
	loadError.value = null
}
watch(() => [props.startDate, props.endDate, props.filters, props.transactions?.data], resetListFromProps)
onUnmounted(() => loadAbort?.abort())

const rowKey = (trx) => `${trx.is_draft ? 'd' : 't'}:${trx.id}`
const loadMore = async () => {
	if (isLoadingMore.value || !hasMore.value || !nextCursor.value) return
	isLoadingMore.value = true
	loadError.value = null
	loadAbort?.abort()
	loadAbort = new AbortController()
	try {
		const { data } = await axios.get(route('transactions.page'), {
			params: {
				start_date: props.startDate,
				end_date: props.endDate,
				type: type.value || undefined,
				cursor: nextCursor.value,
				limit: props.listLimit || 50,
			},
			signal: loadAbort.signal,
		})
		const seen = new Set(rows.value.map(rowKey))
		for (const row of data.data || []) {
			if (!seen.has(rowKey(row))) {
				seen.add(rowKey(row))
				rows.value.push(row)
			}
		}
		nextCursor.value = data.next_cursor || null
		hasMore.value = !!data.has_more
	} catch (err) {
		if (!axios.isCancel(err)) loadError.value = t('common.loadMoreFailed')
	} finally {
		isLoadingMore.value = false
	}
}

// ─── Transactions grouping ────────────────────────────────────────
const groupedTransactions = computed(() => {
	const groups = {}
	for (const trx of rows.value) {
		// Normalisasi: ambil 10 karakter pertama ("YYYY-MM-DD") supaya konsisten
		// walau raw_date kebawa format ISO dengan jam (mis. dari serialisasi Carbon).
		const dateKey = typeof trx.raw_date === 'string' ? trx.raw_date.slice(0, 10) : trx.raw_date

		if (!groups[dateKey]) {
			const server = totals.value[dateKey] || { income: 0, expense: 0 }
			groups[dateKey] = { date: trx.date, transactions: [], income: server.income || 0, expense: server.expense || 0 }
		}
		groups[dateKey].transactions.push(trx)
	}
	return groups
})

// ─── Grup kalender: gabungkan baris termuat + total server seluruh rentang ──
// useCalendar hanya membaca [tanggal].income/.expense untuk badge & marker,
// sehingga tanggal di luar halaman termuat tetap bertanda dengan benar.
const calendarGroups = computed(() => {
	const merged = {}
	for (const [dateKey, t] of Object.entries(totals.value || {})) {
		merged[dateKey] = { date: dateKey, transactions: [], income: t.income || 0, expense: t.expense || 0 }
	}
	for (const [dateKey, g] of Object.entries(groupedTransactions.value)) {
		if (!merged[dateKey]) merged[dateKey] = { date: g.date, transactions: [], income: 0, expense: 0 }
		merged[dateKey].transactions = g.transactions
		if (merged[dateKey].date === dateKey) merged[dateKey].date = g.date
	}
	return merged
})

// ─── Calendar composable ──────────────────────────────────────────
const {
	getLocalYMD,
	selectedCalendarDate,
	currentCalendarMonth,
	calendarFilter,
	calendarMonthName,
	canGoNextMonth,
	selectedDateFormatted,
	calendarDays,
	prevMonth,
	nextMonth,
	selectDate,
} = useCalendar({
	initialDate: computed(() => props.startDate),
	groupedTransactions: calendarGroups,
	onNavigate: (startDate, endDate) => {
		router.get(
			route('dashboard'),
			{ type: type.value, start_date: startDate, end_date: endDate },
			{ preserveState: true, replace: true },
		)
	},
})

// Dihitung sekali per render lewat computed, bukan dipanggil ulang
// di dalam v-for untuk tiap sel kalender (bisa sampai 42x per render).
const todayYMD = computed(() => getLocalYMD(new Date()))

const selectedDateTransactions = computed(() => {
	const grp = groupedTransactions.value[selectedCalendarDate.value]
	return grp ? { [selectedCalendarDate.value]: grp } : {}
})

// Tab kalender: pastikan baris tanggal terpilih termuat penuh (satu hari murah).
// Dijalankan saat tanggal dipilih; hasil digabung dengan dedupe agar tak ganda.
const fullyLoadedDates = ref(new Set())
const ensureSelectedDateLoaded = async (dateStr) => {
	if (activeHistoryTab.value !== 'calendar' || !dateStr) return
	if (fullyLoadedDates.value.has(dateStr)) return
	try {
		let cursor = null
		for (let i = 0; i < 20; i++) {
			const { data } = await axios.get(route('transactions.page'), {
				params: {
					start_date: dateStr,
					end_date: dateStr,
					type: type.value || undefined,
					cursor: cursor || undefined,
					limit: 100,
				},
			})
			const seen = new Set(rows.value.map(rowKey))
			for (const row of data.data || []) {
				if (!seen.has(rowKey(row))) {
					seen.add(rowKey(row))
					rows.value.push(row)
				}
			}
			if (!data.has_more || !data.next_cursor) break
			cursor = data.next_cursor
		}
		fullyLoadedDates.value.add(dateStr)
	} catch (err) {
		// Gagal melengkapi: tampilkan yang sudah termuat (perilaku aman, tanpa blokir UI).
	}
}
watch([selectedCalendarDate, activeHistoryTab], ([d, tab]) => {
	if (tab === 'calendar') ensureSelectedDateLoaded(d)
})

const visibleTransactions = computed(() =>
	activeHistoryTab.value === 'calendar' ? selectedDateTransactions.value : groupedTransactions.value
)

// ─── Period label ─────────────────────────────────────────────────
	const formattedPeriod = computed(() => {
		const start = parseDateOnly(props.startDate)
		const end = parseDateOnly(props.endDate)
		// day: undefined — matikan default '2-digit' dari formatDate agar
		// bulan penuh tampil "Oktober 2026", bukan "01 Oktober 2026".
		if (start.getMonth() === end.getMonth() && start.getFullYear() === end.getFullYear()
			&& start.getDate() === 1 && end.getDate() >= 28) {
			return formatDate(props.startDate, { day: undefined, month: 'long', year: 'numeric' })
		}
		return `${formatDate(props.startDate, { day: 'numeric', month: 'short' })} - ${formatDate(props.endDate, { day: 'numeric', month: 'short', year: 'numeric' })}`
	})

// ─── Type helpers ─────────────────────────────────────────────────
const getTypeName = (typeName) => t(TYPE_NAME_KEYS[typeName] ?? 'types.other')

const masked = (v) => isBalanceVisible.value ? formatNumber(v) : '••••••••'

const getWalletName = (trx) => {
	const typeName = trx.type?.name
	if (typeName === 'Transfer') {
		return [trx.source_wallet?.name, trx.destination_wallet?.name].filter(Boolean).join(' → ')
	}
	const isIncomeLike = typeName === 'Income'
		|| (['Debt', 'Receivable'].includes(typeName) && trx.source_wallet?.group_type === 'System')
	return isIncomeLike ? (trx.destination_wallet?.name || '') : (trx.source_wallet?.name || '')
}

// ─── Calendar day names (reactive to locale) ──────────────────────
const calendarDayNames = computed(() => [
	t('dashboard.calendar.sun'),
	t('dashboard.calendar.mon'),
	t('dashboard.calendar.tue'),
	t('dashboard.calendar.wed'),
	t('dashboard.calendar.thu'),
	t('dashboard.calendar.fri'),
	t('dashboard.calendar.sat'),
])

// ─── Wallet pin toggle ────────────────────────────────────────────
</script>

<template>
	<AuthenticatedLayout :fullWidth="true">

		<Head title="Dashboard" />

		<div class="px-4 pt-4 sm:px-6 sm:pt-6 lg:px-8 w-full lg:max-w-7xl mx-auto">
			<!-- dual grid desktop view. (left: asset cards, right: transactions list) -->
			<div :class="isDesktopLayout ? 'lg:flex lg:gap-8 lg:items-start' : ''">
				<!-- left asset cards -->
				<div :class="isDesktopLayout ? 'lg:w-1/3 lg:sticky lg:top-5' : ''">
					<!-- Total Kekayaan Card -->
					<PortfolioCard :total-portfolio="totalPortfolio" :is-visible="isBalanceVisible"
						:wallets="wallets" :total-hutang="totalHutang" :total-piutang="totalPiutang"
						@toggle-visibility="toggleVisibility" />
					<!-- MINI CASHFLOW -->
					<div class="grid grid-cols-2 gap-3 mb-4 animate-fade-in-up delay-200">
						<div class="@container bg-[var(--color-secondary-container)] rounded-[12px] p-4 min-h-[84px] flex flex-col justify-center">
							<p class="text-[14px] leading-5 text-[var(--color-on-secondary-container)]/80">{{ $t('dashboard.income') }}</p>
							<p class="tnum text-[clamp(0.9375rem,12cqw,1.25rem)] leading-6 font-bold text-[var(--color-on-secondary-container)] mt-0.5 truncate">
								Rp {{ isBalanceVisible ? formatNumber(thisMonthIncome) : '••••' }}
							</p>
						</div>
						<div class="@container bg-[var(--color-error-container)] rounded-[12px] p-4 min-h-[84px] flex flex-col justify-center">
							<p class="text-[14px] leading-5 text-[var(--color-on-error-container)]/80">{{ $t('dashboard.expense') }}</p>
							<p class="tnum text-[clamp(0.9375rem,12cqw,1.25rem)] leading-6 font-bold text-[var(--color-on-error-container)] mt-0.5 truncate">
								Rp {{ isBalanceVisible ? formatNumber(thisMonthExpense) : '••••' }}
							</p>
						</div>
					</div>
					<!-- UPCOMING DEBTS NOTIFICATION -->
					<UpcomingDebts :upcoming-debts="upcomingDebts" :is-visible="isBalanceVisible" />
				</div>
				<!-- END LEFT COLUMN -->


				<!-- RIGHT COLUMN (Desktop) -->
				<div
					:class="isDesktopLayout ? 'lg:w-2/3 lg:bg-[var(--color-surface-muted)]/30 lg:p-6 lg:rounded-2xl lg:border lg:border-[var(--color-border-subtle)]' : 'mt-4 sm:mt-8'">
					<!-- TRANSACTION HISTORY HEADER-->
					<div class="mb-3 animate-fade-in-up delay-500">
						<h2 class="text-[18px] leading-7 font-semibold text-[var(--color-text-primary)] mb-3">
							{{ $t('dashboard.transactionHistory') }}
						</h2>
						<div class="grid grid-cols-2 gap-1 p-1 h-10 rounded-full bg-[var(--color-surface-container)]">
							<button @click="activeHistoryTab = 'detail'"
								:class="activeHistoryTab === 'detail' ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm' : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
								class="px-3 rounded-full text-[13px] font-semibold transition-colors text-center">
								{{ $t('dashboard.detailTab') }}
							</button>
							<button @click="activeHistoryTab = 'calendar'"
								:class="activeHistoryTab === 'calendar' ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm' : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
								class="px-3 rounded-full text-[13px] font-semibold transition-colors text-center">
								{{ $t('dashboard.calendarTab') }}
							</button>
						</div>
					</div>
					<!-- Month Navigation & Filter Type-->
					<div class="grid grid-cols-[1fr_auto] gap-2 mb-3 animate-fade-in-up delay-500 items-center">
						<div class="flex items-center justify-between gap-2 min-w-0 rounded-full border border-[var(--color-outline-variant)] px-1 py-1">
							<button @click="prevMonth" :aria-label="$t('btn.prev')"
								class="w-9 h-9 flex items-center justify-center rounded-full text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] hover:text-[var(--color-text-primary)] transition-colors active:scale-95 shrink-0">
								<svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
									<path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
								</svg>
							</button>
							<p class="min-w-0 flex-1 text-center">
								<span class="block text-[11px] leading-4 font-medium text-[var(--color-text-muted)]">{{ $t('dashboard.periodLabel') }}</span>
								<span class="block text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] truncate">{{ formattedPeriod }}</span>
							</p>
							<button @click="nextMonth" :disabled="!canGoNextMonth" :aria-label="$t('btn.next')"
								class="w-9 h-9 flex items-center justify-center rounded-full transition-colors active:scale-95 shrink-0"
								:class="canGoNextMonth ? 'text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] hover:text-[var(--color-text-primary)]' : 'text-[var(--color-text-disabled)] cursor-not-allowed'">
								<svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
									<path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
								</svg>
							</button>
						</div>
						<button type="button" @click="showSortModal = true"
							class="flex items-center justify-center gap-1.5 h-11 rounded-full border px-3.5 text-[13px] font-semibold active:scale-95 transition-colors"
							:class="type ? 'text-[var(--color-primary)] border-[var(--color-brand-border)] bg-[var(--color-brand-subtle)]' : 'text-[var(--color-text-secondary)] border-[var(--color-outline-variant)] hover:bg-[var(--color-surface-container)]'">
							<svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
								<path stroke-linecap="round" stroke-linejoin="round"
									d="M3 4.5h14.25M3 9h9.75M3 13.5h9.75m4.5-4.5v12m0 0l-3.75-3.75M17.25 21L21 17.25" />
							</svg>
							{{ type ? getTypeName(type) : $t('types.all') }}
						</button>
					</div>

					<!-- Kalender Tab Active -->
					<div v-if="activeHistoryTab === 'calendar'" class="animate-fade-in-up delay-500 mb-4 sm:mb-8 px-1">
						<div
							class="bg-[var(--color-surface-raised)] p-3 rounded-[16px] border border-[var(--color-border-subtle)] mb-3 w-full">
							<!-- Pemasukan, Total, Pengeluaran filter -->
							<div class="flex justify-center mb-2.5 sm:mb-3">
								<div class="flex w-full h-10 bg-[var(--color-surface-container)] rounded-full p-1">
									<button @click="calendarFilter = 'income'"
										:class="calendarFilter === 'income' ? 'bg-[var(--color-income-bg)] text-[var(--color-income-text)]' : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
										class="flex-1 px-2 rounded-full text-[12px] font-semibold transition-colors text-center">
										{{ $t('dashboard.calendarFilter.income') }}
									</button>
									<button @click="calendarFilter = 'total'"
										:class="calendarFilter === 'total' ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm' : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
										class="flex-1 px-2 rounded-full text-[12px] font-semibold transition-colors text-center">
										{{ $t('dashboard.calendarFilter.total') }}
									</button>
									<button @click="calendarFilter = 'expense'"
										:class="calendarFilter === 'expense' ? 'bg-[var(--color-expense-bg)] text-[var(--color-expense-text)]' : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
										class="flex-1 px-2 rounded-full text-[12px] font-semibold transition-colors text-center">
										{{ $t('dashboard.calendarFilter.expense') }}
									</button>
								</div>
							</div>
							<!-- Day name headers -->
							<div class="grid grid-cols-7 gap-1 text-center mb-1.5">
								<div v-for="day in calendarDayNames" :key="day"
									class="text-[11px] font-medium text-[var(--color-text-muted)] py-1">
									{{ day }}
								</div>
							</div>
							<!-- Calendar Grid -->
							<div class="grid grid-cols-7 gap-1">
								<div v-for="(day, index) in calendarDays" :key="index" class="h-[46px] sm:h-14">
									<button v-if="!day.empty" @click="selectDate(day.dateStr)"
										class="w-full h-full rounded-[10px] flex flex-col items-center justify-center p-0.5 border transition-colors relative overflow-visible"
										:class="[
											selectedCalendarDate === day.dateStr ? 'bg-[var(--color-brand-subtle)] border-[var(--color-brand)] z-10' : 'bg-[var(--color-surface-muted)]/50 border-transparent hover:bg-[var(--color-surface-muted)] z-0 hover:z-10',
											day.dateStr === todayYMD && selectedCalendarDate !== day.dateStr ? 'border-[var(--color-border-strong)]' : '',
										]">
										<span class="text-2xs font-bold leading-none mb-0.5"
											:class="selectedCalendarDate === day.dateStr ? 'text-[var(--color-brand)]' : 'text-[var(--color-text-secondary)]'">{{
												day.day }}</span>
										<div v-if="day.largestType" class="flex flex-col items-center overflow-visible">
											<span
												class="text-2xs font-bold leading-none tracking-tight whitespace-nowrap"
												:class="day.largestType === 'income' ? 'text-[var(--color-income-text)]' : 'text-[var(--color-expense-text)]'">
												{{ day.largestType === 'income' ? '+' : '-' }}{{
													formatCompact(day.largestAmount) }}
											</span>
										</div>
									</button>
								</div>
							</div>
						</div>
					</div>

					<!-- HISTORY LIST -->
					<div class="space-y-1 animate-fade-in-up delay-500 mb-4">
						<!-- Calendar Tab: Grid Selection Group History-->
						<div v-if="activeHistoryTab === 'calendar'" class="flex items-center gap-2 mb-2 sm:mb-3 px-1">
							<svg class="w-4 h-4 text-[var(--color-brand)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
								stroke-width="2">
								<path stroke-linecap="round" stroke-linejoin="round"
									d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
							</svg>
							<h3 class="text-[13px] font-semibold text-[var(--color-text-secondary)]">
								{{ selectedDateFormatted }}
							</h3>
						</div>

						<!-- Group Transaction per Date -->
						<div v-for="(group, dateKey) in visibleTransactions" :key="dateKey" class="border-b border-[var(--color-border-subtle)] last:border-b-0 pb-1 sm:pb-2">
							<div @click="activeHistoryTab === 'detail' && toggleDate(dateKey)"
								class="flex justify-between items-center py-2.5 px-1 transition-colors group/header"
								:class="[
									activeHistoryTab === 'detail' ? 'cursor-pointer' : '',
								]">
								<h3
									class="text-[13px] font-semibold text-[var(--color-text-secondary)] flex items-center gap-1.5 transition-colors group-hover/header:text-[var(--color-text-primary)]">
									<svg v-if="activeHistoryTab === 'detail'"
										class="w-3.5 h-3.5 transition-transform duration-300"
										:class="!collapsedDates[dateKey] ? 'rotate-90' : ''" fill="none"
										viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
										<path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
									</svg>
									{{ group.date }}
								</h3>
								<div class="tnum text-[12px] font-semibold flex gap-2.5">
									<span v-if="group.income > 0" class="text-[var(--color-income-text)]">+{{ masked(group.income) }}</span>
									<span v-if="group.expense > 0" class="text-[var(--color-expense-text)]">-{{ masked(group.expense) }}</span>
								</div>
							</div>

							<!-- Transaction rows -->
							<div class="grid transition-all duration-300 ease-in-out" :style="{
								gridTemplateRows: activeHistoryTab === 'detail' && collapsedDates[dateKey] ? '0fr' : '1fr',
							}">
								<div class="overflow-hidden transition-all duration-300"
									:class="activeHistoryTab === 'detail' && collapsedDates[dateKey] ? 'opacity-0' : 'opacity-100'">
									<div>
										<button v-for="(trx, trxIdx) in group.transactions" :key="(trx.is_draft ? 'd' : 't') + ':' + trx.id" @click="openModal(trx)"
											class="w-full text-left flex items-center gap-3 min-h-[56px] py-2 px-1 rounded-[10px] transition-colors hover:bg-[var(--color-surface-container)] active:bg-[var(--color-surface-container-high)]">
											<div class="relative shrink-0 w-9 h-9 rounded-[10px] bg-[var(--color-surface-container)] flex items-center justify-center">
												<AppIcon :icon="trx.category?.icon" fallback="file-text"
													:class="['w-5 h-5', getCategoryIconColor(trx.type?.name)]" />
												<span v-if="!trx.is_cleared"
													class="absolute -top-1 -right-1 w-2 h-2 rounded-full bg-[var(--color-debt-text)] ring-2 ring-[var(--color-surface-raised)]" />
											</div>

											<div class="flex-1 min-w-0 leading-tight">
												<p class="text-[14px] leading-5 font-semibold text-[var(--color-text-primary)] truncate">
													{{ trx.category?.category_name || t('types.transfer') }}
												</p>
												<p class="text-[12px] leading-4 text-[var(--color-text-muted)] truncate">
													{{ getWalletName(trx) }}
												</p>
											</div>

											<div class="text-right shrink-0 flex flex-col items-end">
												<p class="tnum text-[14px] leading-5 font-semibold" :class="trx.type.name === 'Income' || (['Debt', 'Receivable'].includes(trx.type.name) && trx.source_wallet?.group_type === 'System')
														? 'text-[var(--color-income-text)]'
														: trx.type.name === 'Transfer' && !['Debt', 'Receivable'].includes(trx.type.name)
															? 'text-[var(--color-transfer-text)]'
															: 'text-[var(--color-expense-text)]'
													">
													{{
														trx.type.name === 'Income' || (['Debt',
															'Receivable'].includes(trx.type.name) &&
															trx.source_wallet?.group_type === 'System')
															? '+'
															: trx.type.name === 'Transfer' && !['Debt',
																'Receivable'].includes(trx.type.name)
																? ''
														: '-'
													}}{{ isBalanceVisible ? formatNumber(trx.amount) : '••••' }}
												</p>
												<span class="text-[11px] text-[var(--color-text-disabled)]">{{ trx.time }}</span>
											</div>
										</button>
									</div>
								</div>
							</div>
						</div>

						<!-- Muat lebih banyak -->
						<div v-if="hasMore && activeHistoryTab === 'detail'" class="flex flex-col items-center gap-2 py-3">
							<button @click="loadMore" :disabled="isLoadingMore"
								class="h-11 px-5 rounded-full border border-[var(--color-outline-variant)] bg-transparent text-[13px] font-semibold text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container)] hover:text-[var(--color-text-primary)] disabled:opacity-50 active:scale-95 transition-colors">
								{{ isLoadingMore ? $t('common.loading') : $t('common.loadMore') }}
							</button>
							<p v-if="loadError" class="text-2xs text-[var(--color-expense-text)]">{{ loadError }}</p>
						</div>

						<!-- Empty state -->
						<div v-if="Object.keys(visibleTransactions).length === 0"
							class="text-center py-10 bg-[var(--color-surface-raised)] rounded-[16px] border border-dashed border-[var(--color-outline-variant)]">
							<p class="text-[14px] text-[var(--color-text-muted)]">
								{{ activeHistoryTab === 'calendar' ? $t('dashboard.noTransactions') :
									$t('common.dataEmpty') }}
							</p>
						</div>
					</div>
				</div>
				<!-- END RIGHT COLUMN -->
			</div>

			<!-- Pop Up Filter Type -->
			<div v-if="showSortModal"
				class="fixed inset-0 z-60 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4"
				@click.self="showSortModal = false">
				<div
					class="w-full max-w-md bg-[var(--color-surface-raised)] rounded-[16px] border border-[var(--color-border-subtle)] p-5 animate-pop-in relative">
					<button type="button" @click="showSortModal = false"
						class="absolute top-3 sm:top-4 right-3 sm:right-4 text-[var(--color-text-muted)] hover:text-[var(--color-text-primary)] transition-colors">
						<svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
							stroke-width="2.5">
							<path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
						</svg>
					</button>

					<h3
						class="text-[18px] leading-7 font-semibold text-[var(--color-text-primary)] mb-4 text-center">
						{{ $t('dashboard.filterType') }}</h3>
					<div class="grid grid-cols-2 gap-2 sm:gap-3">
						<button @click="setType('')"
							class="col-span-2 h-11 rounded-full border border-[var(--color-outline-variant)] text-[13px] font-semibold transition-colors"
							:class="!type ? 'bg-[var(--color-primary)] text-[var(--color-on-primary)] border-transparent' : 'bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container-high)]'">
							{{ $t('types.all') }}
						</button>
						<button v-for="key in ['Income', 'Expense', 'Transfer', 'Debt', 'Receivable']" :key="key"
							@click="setType(key)"
							class="h-11 rounded-full border border-[var(--color-outline-variant)] text-[13px] font-semibold transition-colors"
							:class="type === key ? 'bg-[var(--color-primary)] text-[var(--color-on-primary)] border-transparent' : 'bg-[var(--color-surface-container)] text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-container-high)]'">
							{{ getTypeName(key) }}
						</button>
					</div>
				</div>
			</div>

		</div>

		<TransactionDetailModal :show="showModal" :transaction="selectedTransaction" @close="showModal = false" />

	</AuthenticatedLayout>
</template>

<!-- Animasi sudah terdefinisi di app.css — hapus semua duplikasi scoped -->
<style scoped>
/* delay utilities — Tailwind JIT tidak handle ini, tetap perlu lokal */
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

.delay-500 {
	animation-delay: 500ms;
}
</style>