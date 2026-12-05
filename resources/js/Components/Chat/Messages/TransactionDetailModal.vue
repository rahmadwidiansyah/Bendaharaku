<script setup>
/**
 * TransactionDetailModal.vue
 *
 * Bottom sheet / modal detail transaksi yang dibuat via AI.
 * Tab Detail: nominal, kategori, wallet, tanggal, catatan (financial).
 * Tab Stats (!): sumber, intent, model AI, tokens, confidence, latency, raw prompt, JSON metadata.
 *
 * Pakai useClipboard untuk copy ID.
 */

import { ref, computed, watch } from 'vue'
import { useClipboard }  from '@/Composables/useClipboard.js'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/Composables/useToast'
import AppIcon from '@/Components/AppIcon.vue'
import Badge from '@/Components/Badge.vue'
import DetailRow from '@/Components/DetailRow.vue'
import ConfirmationDialog from '@/Components/ConfirmationDialog.vue'
import BaseModal from '@/Components/BaseModal.vue'

const { t, locale } = useI18n()
const { showToast } = useToast()

const props = defineProps({
    modelValue:  { type: Boolean, default: false },
    transaction: { type: Object,  default: null },
    metadata:    { type: Object,  default: () => ({}) },
    initialTab:  { type: String, default: 'detail' },
})

const emit = defineEmits(['update:modelValue', 'deleted'])

function close() { emit('update:modelValue', false) }

const isDeleting = ref(false)
const showDeleteConfirm = ref(false)
const activeTab = ref(props.initialTab)
watch(() => props.modelValue, (open) => {
    if (open) activeTab.value = props.initialTab || 'detail'
})
watch(() => props.initialTab, (v) => {
    if (props.modelValue) activeTab.value = v
})

// Accordion
const openAccordion = ref(null)
function toggleAccordion(name) {
    openAccordion.value = openAccordion.value === name ? null : name
}

// Copy ID via composable
const { copied: copySuccess, copy: copyToClipboard } = useClipboard()
async function copyId() {
    const id = props.transaction?.reference_number ?? props.transaction?.id ?? ''
    await copyToClipboard(String(id))
}

// Sumber berdasarkan prefix reference_number
const sourceInfo = computed(() => {
    const ref = props.transaction?.reference_number ?? ''
    const prefix = ref.split('-')[0] ?? ''
    const map = {
        'WEB': { label: t('chat.source.web'),       icon: 'message-circle', color: 'text-[var(--color-brand)]' },
        'TEL': { label: t('chat.source.telegram'),  icon: 'send',           color: 'text-[var(--color-source-telegram-text)]' },
        'WA':  { label: t('chat.source.whatsapp'),  icon: 'smartphone',     color: 'text-[var(--color-source-whatsapp-text)]' },
        'DSC': { label: t('chat.source.discord'),   icon: 'gamepad-2',      color: 'text-[var(--color-source-discord-text)]' },
        'API': { label: t('chat.source.api'),       icon: 'zap',            color: 'text-[var(--color-source-api-text)]' },
        'IMP': { label: t('chat.source.import'),    icon: 'folder-down',    color: 'text-[var(--color-source-import-text)]' },
        'MNL': { label: t('chat.source.manual'),    icon: 'pencil',         color: 'text-[var(--color-text-secondary)]' },
    }
    return map[prefix] ?? { label: t('chat.source.dashboard'), icon: 'globe', color: 'text-[var(--color-text-secondary)]' }
})

function formatDateTime(dt) {
    if (!dt) return '-'
    try {
        return new Date(dt).toLocaleString(locale.value === 'en' ? 'en-US' : 'id-ID', {
            year: 'numeric', month: 'short', day: 'numeric',
            hour: '2-digit', minute: '2-digit', second: '2-digit',
            hour12: false,
        })
    } catch { return dt }
}

const confidenceLabel = computed(() => {
    const c = props.transaction?.confidence ?? props.metadata?.confidence
    if (c === null || c === undefined) return null
    const pct   = Math.round(c * 100)
    const level = pct >= 90
        ? t('chatTransaction.confidence.high')
        : pct >= 70
            ? t('chatTransaction.confidence.medium')
            : t('chatTransaction.confidence.low')
    const color = pct >= 90 ? 'text-income-text' : pct >= 70 ? 'text-debt-text' : 'text-expense-text'
    return { pct, level, color }
})

const latencyLabel = computed(() => {
    const ms = props.metadata?.latency_ms
    if (ms === null || ms === undefined || ms === '') return null
    const num = Number(ms)
    if (Number.isNaN(num)) return null
    return num >= 1000 ? `${(num / 1000).toFixed(2)} ${t('chatTransaction.seconds')}` : `${num} ms`
})

const modelLabel = computed(() => {
    const m = props.metadata?.model ?? ''
    return m || props.metadata?.provider || null
})

const intentLabel = computed(() => {
    const intent = props.metadata?.intent ?? ''
    const map = {
        'single_transaction': t('chatTransaction.intent.single'),
        'multi_transaction':  t('chatTransaction.intent.multi'),
        'command':            t('chatTransaction.intent.command'),
        'error':              t('common.error'),
        'draft':              t('transaction.draft'),
    }
    return map[intent] ?? (intent || null)
})

const parseStatus = computed(() =>
    props.transaction?.is_cancelled
        ? { label: t('transaction.cancelled'), color: 'text-[var(--color-text-secondary)]' }
        : props.transaction?.is_cleared
        ? { label: t('chatTransaction.aiParsed'), color: 'text-income-text' }
        : { label: t('transaction.draft'), color: 'text-debt-text' }
)

const tokens = computed(() => props.metadata?.total_tokens ?? props.metadata?.tokens ?? props.metadata?.usage?.total_tokens ?? null)
const isRegexFallback = computed(() => (props.metadata?.model === 'regex' || props.metadata?.provider === 'local-rules'))

const detailTypeConfig = computed(() => {
    const map = {
        income:   { label: t('types.income'), icon: 'trending-up', variant: 'income', color: 'text-income-text' },
        expense:  { label: t('types.expense'), icon: 'trending-down', variant: 'expense', color: 'text-expense-text' },
        transfer: { label: t('types.transfer'), icon: 'arrow-left-right', variant: 'transfer', color: 'text-transfer-text' },
        debt:     { label: t('types.debt'), icon: 'hand-coins', variant: 'debt', color: 'text-debt-text' },
        receivable: { label: t('types.receivable'), icon: 'handshake', variant: 'receivable', color: 'text-receivable-text' },
        other:    { label: t('transaction.title'), icon: 'file-text', variant: 'neutral', color: 'text-[var(--color-text-secondary)]' },
    }
    return map[props.transaction?.type_key ?? 'other'] ?? map.other
})
const detailAmountColor = computed(() => detailTypeConfig.value.color)
const detailBadgeVariant = computed(() => detailTypeConfig.value.variant)

const jsonMeta = computed(() => JSON.stringify(props.metadata ?? {}, null, 2))

function deleteTransaction() {
    if (!props.transaction?.id || isDeleting.value) return
    showDeleteConfirm.value = true
}

async function confirmDeleteTransaction() {
    if (!props.transaction?.id || isDeleting.value) return

    isDeleting.value = true
    try {
        const { data } = await axios.delete(route('chat.transaction.cancel', { id: props.transaction.id }))
        if (data.success) {
            emit('deleted')
            showDeleteConfirm.value = false
            showToast(t('toast.deleted'), 'success')
            close()
        }
    } catch (e) {
        if (e.response?.status === 404) {
            emit('deleted')
            close()
        }
        showToast(t('toast.error'), 'error')
        console.error('deleteTransaction error', e)
    } finally {
        isDeleting.value = false
    }
}
</script>

<template>
    <BaseModal
        :show="modelValue && !!transaction"
        max-width="2xl"
        align="bottom-sheet"
        @close="close"
    >
        <!-- Header + Tabs -->
        <template #header>
            <div class="w-full">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-[var(--color-text-primary)]">{{ $t('transaction.detail.title') }}</h2>
                        <p class="text-2xs text-[var(--color-text-muted)] mt-0.5">{{ parseStatus.label }}</p>
                    </div>
                    <Badge :variant="detailBadgeVariant" size="sm" pill>
                        <AppIcon :icon="detailTypeConfig.icon" iconClass="w-3 h-3" />
                        {{ transaction.type_label ?? detailTypeConfig.label }}
                    </Badge>
                </div>
                <div class="flex gap-1 mt-3 p-1 rounded-full bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] w-fit">
                    <button
                        type="button"
                        @click="activeTab = 'detail'"
                        :class="['px-3 py-1 rounded-full text-2xs font-bold transition-all', activeTab === 'detail' ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm border border-white/10' : 'text-[var(--color-text-muted)] hover:text-[var(--color-text-secondary)]']"
                    >
                        Detail
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'stats'"
                        :class="['px-3 py-1 rounded-full text-2xs font-bold transition-all inline-flex items-center gap-1', activeTab === 'stats' ? 'bg-[var(--color-status-warning)]/15 text-[var(--color-status-warning)] border border-[var(--color-status-warning)]/20 shadow-sm' : 'text-[var(--color-text-muted)] hover:text-[var(--color-text-secondary)]']"
                    >
                        <AppIcon icon="info" iconClass="w-3 h-3" />
                        AI Stats
                    </button>
                </div>
            </div>
        </template>

        <!-- Scrollable content -->
        <div class="overflow-y-auto w-full max-h-[calc(100dvh-240px)] border-t border-[var(--color-border-default)]">

            <!-- ===== Detail Tab ===== -->
            <template v-if="activeTab === 'detail'">
                <!-- Amount hero -->
                <div class="border border-[var(--color-border-default)] bg-[var(--color-surface-muted)]/40 rounded-2xl px-4 py-4 text-center mt-3">
                    <p class="text-2xs font-bold text-[var(--color-text-muted)] uppercase tracking-[0.2em] mb-2">{{ $t('transaction.amount') }}</p>
                    <p :class="['text-2xl font-black tracking-tight tabular-nums', detailAmountColor]">
                        {{ transaction.amount_formatted ?? transaction.amount ?? '-' }}
                    </p>
                    <p v-if="transaction.notes" class="text-2xs text-[var(--color-text-muted)] mt-1 truncate">{{ transaction.notes }}</p>
                </div>

                <!-- ID Transaksi -->
                <div class="py-3">
                    <p class="text-2xs text-[var(--color-text-muted)] mb-1">{{ $t('transaction.detail.transactionId') }}</p>
                    <div class="flex items-center gap-2">
                        <code class="text-xs font-mono text-[var(--color-text-primary)] bg-[var(--color-surface-muted)] px-2.5 py-1 rounded-lg border border-[var(--color-border-default)] flex-1 truncate">
                            {{ transaction.reference_number ?? transaction.id ?? '-' }}
                        </code>
                        <button
                            @click="copyId"
                            class="shrink-0 flex items-center gap-1 px-2.5 py-1 rounded-lg text-2xs border transition-all"
                            :class="copySuccess
                                ? 'bg-income-bg border-income-border text-income-text'
                                : 'bg-[var(--color-surface-muted)] border-[var(--color-border-default)] text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)] hover:border-white/20'"
                        >
                            <svg v-if="!copySuccess" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                            </svg>
                            <svg v-else class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                            {{ copySuccess ? $t('chatTransaction.copied') : $t('chatTransaction.copy') }}
                        </button>
                    </div>
                </div>

                <!-- Detail rows -->
                <div class="flex flex-col divide-y divide-[var(--color-border-subtle)] border-t border-[var(--color-border-default)]">
                    <DetailRow v-if="transaction.category" :label="$t('transaction.detail.category')">
                        <span class="font-semibold text-[var(--color-text-primary)]">{{ transaction.category }}</span>
                    </DetailRow>
                    <DetailRow v-if="transaction.source_wallet" :label="$t('transaction.detail.wallet')">
                        <span class="font-semibold text-[var(--color-text-primary)]">{{ transaction.source_wallet }}</span>
                    </DetailRow>
                    <DetailRow v-if="transaction.dest_wallet" :label="$t('transaction.detail.to') + ' ' + $t('transaction.detail.wallet')">
                        <span class="font-semibold text-[var(--color-text-primary)]">{{ transaction.dest_wallet }}</span>
                    </DetailRow>
                    <DetailRow v-if="transaction.subject" :label="$t('transaction.detail.party')">
                        <span class="font-semibold text-[var(--color-text-primary)]">{{ transaction.subject }}</span>
                    </DetailRow>
                    <DetailRow v-if="transaction.date || transaction.created_at" :label="$t('transaction.detail.date')">
                        <span class="font-semibold text-[var(--color-text-primary)]">{{ formatDateTime(transaction.created_at ?? transaction.date) }}</span>
                    </DetailRow>
                    <DetailRow :label="$t('transaction.detail.note')">
                        <span class="font-medium text-[var(--color-text-secondary)] italic">{{ transaction.notes || $t('transaction.detail.noNote') }}</span>
                    </DetailRow>
                    <DetailRow :label="$t('common.status')">
                        <span :class="['text-sm font-bold', parseStatus.color]">{{ parseStatus.label }}</span>
                    </DetailRow>
                </div>
            </template>

            <!-- ===== Stats Tab ===== -->
            <template v-else>
            <!-- ID Transaksi (compact) -->
            <div class="py-3">
                <p class="text-2xs text-[var(--color-text-muted)] mb-1">{{ $t('transaction.detail.transactionId') }}</p>
                <div class="flex items-center gap-2">
                    <code class="text-xs font-mono text-[var(--color-text-primary)] bg-[var(--color-surface-muted)] px-2.5 py-1 rounded-lg border border-[var(--color-border-default)] flex-1 truncate">
                        {{ transaction.reference_number ?? transaction.id ?? '-' }}
                    </code>
                    <button
                        @click="copyId"
                        class="shrink-0 flex items-center gap-1 px-2.5 py-1 rounded-lg text-2xs border transition-all"
                        :class="copySuccess
                            ? 'bg-income-bg border-income-border text-income-text'
                            : 'bg-[var(--color-surface-muted)] border-[var(--color-border-default)] text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)] hover:border-white/20'"
                    >
                        <svg v-if="!copySuccess" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                        <svg v-else class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        {{ copySuccess ? $t('chatTransaction.copied') : $t('chatTransaction.copy') }}
                    </button>
                </div>
            </div>

            <!-- Info rows -->
            <div class="divide-y divide-white/5">

                <div class="flex items-center gap-3 py-2.5">
                    <AppIcon :icon="sourceInfo.icon" iconClass="w-5 h-5 shrink-0" :class="sourceInfo.color" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.recordedFrom') }}</p>
                        <p :class="['text-sm font-medium', sourceInfo.color]">{{ sourceInfo.label }}</p>
                    </div>
                </div>

                <div v-if="intentLabel" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="target" iconClass="w-5 h-5 shrink-0 text-[var(--color-palette-violet-text)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.intent.label') }}</p>
                        <p class="text-sm font-medium text-[var(--color-text-primary)]">{{ intentLabel }}</p>
                    </div>
                </div>

                <div v-if="modelLabel" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="bot" iconClass="w-5 h-5 shrink-0 text-[var(--color-status-info)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.processedBy') }}</p>
                        <p class="text-sm font-medium text-[var(--color-text-primary)]">{{ modelLabel }}<span v-if="isRegexFallback" class="ml-2 text-2xs text-debt-text">(regex)</span></p>
                    </div>
                </div>

                <div v-if="tokens !== null" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="hash" iconClass="w-5 h-5 shrink-0 text-[var(--color-palette-violet-text)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">Tokens</p>
                        <p class="text-sm font-medium text-[var(--color-text-primary)]">{{ tokens }}<span v-if="isRegexFallback" class="ml-2 text-2xs text-[var(--color-text-muted)]">0 (fallback)</span></p>
                    </div>
                </div>

                <div v-if="latencyLabel" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="clock-3" iconClass="w-5 h-5 shrink-0 text-[var(--color-status-warning)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.processingDuration') }}</p>
                        <p class="text-sm font-medium text-[var(--color-text-primary)]">{{ latencyLabel }}</p>
                    </div>
                </div>

                <div v-if="confidenceLabel" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="bar-chart-3" iconClass="w-5 h-5 shrink-0 text-[var(--color-brand)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.aiConfidence') }}</p>
                        <p :class="['text-sm font-medium', confidenceLabel.color]">
                            {{ confidenceLabel.pct }}% &mdash; {{ confidenceLabel.level }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="check" iconClass="w-5 h-5 shrink-0 text-[var(--color-status-success)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('common.status') }}</p>
                        <p :class="['text-sm font-medium', parseStatus.color]">{{ parseStatus.label }}</p>
                    </div>
                </div>

                <div v-if="transaction.date || transaction.created_at" class="flex items-center gap-3 py-2.5">
                    <AppIcon icon="calendar" iconClass="w-5 h-5 shrink-0 text-[var(--color-status-info)]" />
                    <div class="flex-1">
                        <p class="text-2xs text-[var(--color-text-muted)]">{{ $t('chatTransaction.transactionTime') }}</p>
                        <p class="text-sm font-medium text-[var(--color-text-primary)]">
                            {{ formatDateTime(transaction.created_at ?? transaction.date) }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Accordions -->
            <div class="border-t border-[var(--color-border-default)] mt-1">

                <!-- Raw Prompt -->
                <div v-if="metadata?.raw_prompt" class="border-b border-white/5">
                    <button
                        @click="toggleAccordion('prompt')"
                        class="w-full flex items-center justify-between py-3 text-left hover:bg-white/3 transition-colors"
                    >
                        <div class="flex items-center gap-2">
                            <AppIcon icon="message-square" iconClass="w-4 h-4 shrink-0 text-[var(--color-text-muted)]" />
                            <span class="text-sm text-[var(--color-text-secondary)] font-medium">{{ $t('chatTransaction.rawPrompt') }}</span>
                        </div>
                        <svg :class="['w-4 h-4 text-[var(--color-text-muted)] transition-transform', openAccordion === 'prompt' ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div v-if="openAccordion === 'prompt'" class="pb-4">
                        <div class="text-xs text-gray-300 bg-[var(--color-surface-overlay)] rounded-xl p-3 border border-[var(--color-border-default)] whitespace-pre-wrap break-words leading-relaxed">{{ metadata.raw_prompt }}</div>
                    </div>
                </div>

                <!-- JSON Metadata -->
                <div class="border-b border-white/5">
                    <button
                        @click="toggleAccordion('json')"
                        class="w-full flex items-center justify-between py-3 text-left hover:bg-white/3 transition-colors"
                    >
                        <div class="flex items-center gap-2">
                            <AppIcon icon="code-2" iconClass="w-4 h-4 shrink-0 text-[var(--color-text-muted)]" />
                            <span class="text-sm text-[var(--color-text-secondary)] font-medium">JSON Metadata</span>
                        </div>
                        <svg :class="['w-4 h-4 text-[var(--color-text-muted)] transition-transform', openAccordion === 'json' ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div v-if="openAccordion === 'json'" class="pb-4">
                        <pre class="text-2xs font-mono text-[var(--color-text-secondary)] bg-[var(--color-surface-overlay)] rounded-xl p-3 overflow-x-auto border border-[var(--color-border-default)] max-h-48 overflow-y-auto">{{ jsonMeta }}</pre>
                    </div>
                </div>
            </div>
            </template>
        </div>

        <!-- Footer -->
        <template #footer>
            <Link
                v-if="!transaction.is_cancelled"
                :href="route('transactions.edit', { transaction: transaction.id })"
                class="w-9 h-9 rounded-xl bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)] hover:bg-gray-700 transition-all flex items-center justify-center"
                :title="$t('common.edit')"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L6.832 19.82a4.5 4.5 0 01-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 011.13-1.897L16.863 4.487z" />
                </svg>
            </Link>
            <button
                v-if="!transaction.is_cancelled"
                type="button"
                :disabled="isDeleting"
                @click="deleteTransaction"
                class="w-9 h-9 rounded-xl bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] text-[var(--color-text-secondary)] hover:text-expense-text hover:bg-expense-bg-hover hover:border-expense-border transition-all flex items-center justify-center disabled:opacity-50"
                :title="$t('common.delete')"
            >
                <svg v-if="!isDeleting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
                <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                </svg>
            </button>
            <button
                @click="close"
                class="flex-1 py-2.5 rounded-xl bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] text-sm text-gray-300 hover:text-[var(--color-text-primary)] hover:bg-gray-700 transition-all font-medium"
            >
                {{ $t('common.close') }}
            </button>
        </template>
    </BaseModal>

    <ConfirmationDialog
        :show="showDeleteConfirm"
        title="Konfirmasi Hapus"
        :message="t('chatTransaction.confirmDelete')"
        :confirm-text="t('btn.delete')"
        :cancel-text="t('common.cancel')"
        variant="danger"
        :loading="isDeleting"
        @close="showDeleteConfirm = false"
        @confirm="confirmDeleteTransaction"
    />
</template>
