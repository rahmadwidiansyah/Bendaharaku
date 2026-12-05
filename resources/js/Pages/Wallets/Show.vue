<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import DateModal from '@/Components/DateModal.vue'
import TransactionDetailModal from '@/Components/TransactionDetailModal.vue'
import AppIcon from '@/Components/AppIcon.vue'
import { getCategoryIconColor, getWalletIconColor } from '@/Composables/useIcon.js'
import { ref, computed } from 'vue'
import { formatNumber, formatDate, formatLocalYMD } from '@/utils/format.js'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
	wallet: Object,
	transactions: Object,
	startDate: String,
	endDate: String,
})

const formatDateRange = () => {
	return `${formatDate(props.startDate)} – ${formatDate(props.endDate)}`
}

const activeDurationLabel = computed(() => {
	const today = new Date()
	const checks = {
		thisYear: [
			formatLocalYMD(new Date(today.getFullYear(), 0, 1)),
			formatLocalYMD(new Date(today.getFullYear(), 11, 31)),
		],
		thisMonth: [
			formatLocalYMD(new Date(today.getFullYear(), today.getMonth(), 1)),
			formatLocalYMD(new Date(today.getFullYear(), today.getMonth() + 1, 0)),
		],
		lastMonth: [
			formatLocalYMD(new Date(today.getFullYear(), today.getMonth() - 1, 1)),
			formatLocalYMD(new Date(today.getFullYear(), today.getMonth(), 0)),
		],
	}
	for (const [key, [s, e]] of Object.entries(checks)) {
		if (props.startDate === s && props.endDate === e) return t('common.' + key)
	}
	return formatDateRange()
})

const isModalOpen = ref(false)
const selectedTransaction = ref({})

const formatTime = (timeString) => {
	if (!timeString) return ''
	const date = new Date(timeString)
	return date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }).replace('.', ':')
}

const openDetailModal = (trx) => {
	selectedTransaction.value = {
		...trx,
		date: formatDate(trx.date),
		time: formatTime(trx.created_at),
	}
	isModalOpen.value = true
}

const closeDetailModal = () => {
	isModalOpen.value = false
}

const getTypeColor = (typeName) => {
	return (
		{
			Income: 'text-[var(--color-income-text)] bg-[var(--color-income-bg)]',
			Expense: 'text-[var(--color-expense-text)] bg-[var(--color-expense-bg)]',
			Transfer: 'text-[var(--color-transfer-text)] bg-[var(--color-transfer-bg)]',
			Debt: 'text-[var(--color-debt-text)] bg-[var(--color-debt-bg)]',
			Receivable: 'text-[var(--color-receivable-text)] bg-[var(--color-receivable-bg)]',
		}[typeName] || 'text-[var(--color-text-muted)]'
	)
}

const getTypeName = (name) => ({
	Income: t('types.income'), Expense: t('types.expense'),
	Transfer: t('types.transfer'), Debt: t('types.debt'),
	Receivable: t('types.receivable'),
}[name] ?? t('types.other'))
</script>

<template>
	<AuthenticatedLayout :fullWidth="true">
		<Head :title="wallet.name" />
		<div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-3xl mx-auto relative">
			<header class="hidden lg:block mb-6">
				<h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ wallet.name }}</h1>
			</header>

			<!-- HERO -->
			<div class="bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] px-4 py-5 text-center mb-4 shadow-card">
				<span class="w-14 h-14 rounded-[14px] bg-[var(--color-surface-container)] flex items-center justify-center mx-auto mb-3">
					<AppIcon :icon="wallet.icon" fallback="wallet" :class="['w-8 h-8', getWalletIconColor()]" />
				</span>

				<p class="text-[11px] leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)]">{{ wallet.name }}</p>
				<h2 class="tnum text-[32px] leading-10 font-bold tracking-tight mt-1"
					:class="parseFloat(wallet.balance) < 0 ? 'text-[var(--color-expense-text)]' : 'text-[var(--color-text-primary)]'">
					<span class="text-[18px] leading-7 font-semibold text-[var(--color-text-muted)] mr-1">Rp</span>{{ formatNumber(wallet.balance) }}
				</h2>

				<Link
					:href="route('wallets.edit', wallet.id)"
					class="inline-flex items-center justify-center h-11 px-5 mt-4 rounded-full bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] text-[14px] leading-5 font-semibold hover:bg-[var(--color-primary-container)]/80 active:scale-[0.99] transition-colors">
					{{ $t('wallet.titleEdit') }}
				</Link>
			</div>

			<!-- PERIODE -->
			<div class="flex items-center gap-2 mb-4">
				<span class="inline-flex items-center h-8 px-3 rounded-full bg-[var(--color-secondary-container)] text-[var(--color-on-secondary-container)] text-[12px] leading-4 font-semibold truncate">{{ activeDurationLabel }}</span>
				<div class="ml-auto">
					<DateModal :action="route('wallets.show', wallet.id)" :start-date="startDate" :end-date="endDate" />
				</div>
			</div>

			<div class="flex items-center gap-2 mb-3">
				<h2 class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em] text-[var(--color-text-muted)] shrink-0">{{ $t('wallet.recentMutation') }}</h2>
				<span class="flex-1 h-px bg-[var(--color-border-subtle)]" aria-hidden="true"></span>
			</div>

			<div class="space-y-2">
				<template v-if="transactions.data && transactions.data.length > 0">
					<button
						v-for="trx in transactions.data"
						:key="trx.id"
						type="button"
						@click="openDetailModal(trx)"
						class="w-full text-left bg-[var(--color-surface-raised)] p-3 rounded-[12px] border border-[var(--color-border-subtle)] hover:border-[var(--color-outline-variant)] active:scale-[0.99] transition-colors">
						<div class="flex items-center gap-3">
							<span class="w-11 h-11 rounded-[12px] bg-[var(--color-surface-container)] flex items-center justify-center shrink-0">
								<AppIcon :icon="trx.category?.icon" fallback="file-text" :class="['w-6 h-6', getCategoryIconColor(trx.type?.name)]" />
							</span>

							<div class="flex-1 min-w-0 pr-2">
								<p class="text-[15px] leading-6 font-semibold text-[var(--color-text-primary)] truncate">
									{{ trx.category?.category_name || 'Transfer' }}
								</p>
								<div class="flex items-center gap-1.5 min-w-0 mt-0.5">
									<span class="text-[13px] leading-5 text-[var(--color-text-muted)] truncate">{{ trx.source_wallet?.name }}</span>
									<svg class="w-3.5 h-3.5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
										<path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
									</svg>
									<span class="text-[13px] leading-5 text-[var(--color-text-muted)] truncate">{{ trx.destination_wallet?.name }}</span>
									<span class="text-[12px] text-[var(--color-text-disabled)] shrink-0">· {{ formatTime(trx.created_at) }}</span>
								</div>
							</div>

							<div class="text-right shrink-0">
								<p
									class="tnum text-[15px] leading-6 font-semibold"
									:class="trx.destination_wallet_id === wallet.id ? 'text-[var(--color-income-text)]' : 'text-[var(--color-expense-text)]'">
									{{ trx.destination_wallet_id === wallet.id ? '+' : '-' }}{{ formatNumber(trx.amount) }}
								</p>
								<div class="flex items-center justify-end gap-1.5 mt-1">
									<span class="text-[11px] uppercase tracking-[0.04em] font-semibold px-2 py-0.5 rounded-full" :class="getTypeColor(trx.type?.name)">
										{{ getTypeName(trx.type?.name) }}
									</span>
								</div>
							</div>
						</div>
					</button>
				</template>
				<div v-else class="text-center py-12 bg-[var(--color-surface-raised)] rounded-[16px] border border-dashed border-[var(--color-outline-variant)]">
					<p class="text-[14px] leading-5 text-[var(--color-text-muted)]">{{ $t('wallet.emptyMutation') }}</p>
				</div>
			</div>

			<div v-if="transactions.links && transactions.links.length > 3" class="mt-6 flex justify-center gap-1 flex-wrap">
				<template v-for="(link, k) in transactions.links" :key="k">
					<Link
						v-if="link.url"
						:href="link.url"
						v-html="link.label"
						:class="['min-w-9 h-9 inline-flex items-center justify-center px-2 text-[13px] font-semibold rounded-full transition-colors', link.active ? 'bg-[var(--color-primary)] text-[var(--color-on-primary)]' : 'bg-[var(--color-surface-raised)] text-[var(--color-text-secondary)] border border-[var(--color-outline-variant)] hover:bg-[var(--color-surface-container)]']" />
					<span v-else v-html="link.label" class="min-w-9 h-9 inline-flex items-center justify-center px-2 text-[13px] rounded-full bg-[var(--color-surface-raised)] text-[var(--color-text-disabled)] border border-[var(--color-border-subtle)]" />
				</template>
			</div>
		</div>

		<TransactionDetailModal :show="isModalOpen" :transaction="selectedTransaction" @close="closeDetailModal" />
	</AuthenticatedLayout>
</template>
