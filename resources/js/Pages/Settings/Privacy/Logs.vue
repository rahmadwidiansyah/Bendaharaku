<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsLayout from '../Layouts/SettingsLayout.vue';

const props = defineProps<{
  logs: any[];
  pagination: { current_page: number; per_page: number; total: number; total_pages: number; has_more: boolean };
  filters: { filter: string };
  stats: Record<string, number>;
}>();

const { t } = useI18n();

const activeFilter = ref(props.filters?.filter || 'all');

const filterOptions = computed(() => [
  { value: 'all', label: t('settings.privacy.logs.filters.all'), icon: 'M4 6h16M4 12h16M4 18h16' },
  { value: 'transaction', label: t('settings.privacy.logs.filters.transaction'), icon: 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z' },
  { value: 'memory', label: t('settings.privacy.logs.filters.memory'), icon: 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4' },
  { value: 'settings', label: t('settings.privacy.logs.filters.settings'), icon: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z' },
  { value: 'ai', label: t('settings.privacy.logs.filters.ai'), icon: 'M13 10V3L4 14h7v7l9-11h-7z' },
  { value: 'chat', label: t('settings.privacy.logs.filters.chat'), icon: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z' },
]);

const typeBadge = (type: string) => {
  switch (type) {
    case 'transaction': return 'bg-[var(--color-audit-transaction)]/15 text-[var(--color-audit-transaction)] border-[var(--color-audit-transaction)]/20';
    case 'memory': return 'bg-[var(--color-audit-memory)]/15 text-[var(--color-audit-memory)] border-[var(--color-audit-memory)]/20';
    case 'settings': return 'bg-[var(--color-audit-settings)]/15 text-[var(--color-audit-settings)] border-[var(--color-audit-settings)]/20';
    case 'ai': return 'bg-[var(--color-audit-ai)]/15 text-[var(--color-audit-ai)] border-[var(--color-audit-ai)]/20';
    case 'chat': return 'bg-[var(--color-audit-chat)]/15 text-[var(--color-audit-chat)] border-[var(--color-audit-chat)]/20';
    default: return 'bg-gray-500/15 text-[var(--color-text-secondary)] border-gray-500/20';
  }
};

const typeDot = (type: string) => {
  switch (type) {
    case 'transaction': return 'bg-[var(--color-audit-transaction)]';
    case 'memory': return 'bg-[var(--color-audit-memory)]';
    case 'settings': return 'bg-[var(--color-audit-settings)]';
    case 'ai': return 'bg-[var(--color-audit-ai)]';
    case 'chat': return 'bg-[var(--color-audit-chat)]';
    default: return 'bg-gray-500';
  }
};

const applyFilter = (val: string) => {
  activeFilter.value = val;
  router.get(route('settings.privacy.logs'), { filter: val }, { preserveState: false, replace: true });
};

const goPage = (p: number) => {
  if (p < 1 || p > props.pagination.total_pages) return;
  router.get(route('settings.privacy.logs'), { filter: activeFilter.value, page: p }, { preserveState: false });
};
</script>

<template>
  <AuthenticatedLayout :fullWidth="true">
    <Head :title="t('settings.privacy.logs.page_title')" />
    <SettingsLayout
      :title="t('settings.privacy.logs.page_title')"
      :description="t('settings.privacy.logs.page_desc')"
    >
      <!-- Stats -->
      <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 mb-5">
        <button
          v-for="opt in filterOptions"
          :key="opt.value"
          @click="applyFilter(opt.value)"
          :class="[
            'rounded-xl border p-3 text-left transition-all',
            activeFilter === opt.value
              ? 'bg-[var(--color-brand)] border-[var(--color-brand)] text-[var(--color-brand-on)] shadow-lg shadow-[var(--color-brand)]/20'
              : 'bg-[var(--color-surface-raised)] border-white/5 hover:border-[var(--color-border-default)] hover:bg-[var(--color-surface-muted)] text-gray-300'
          ]"
        >
          <p :class="['text-[10px] font-bold tracking-widest uppercase', activeFilter === opt.value ? 'text-[var(--color-brand-on)]' : 'text-[var(--color-text-muted)]']">{{ opt.label }}</p>
          <p class="text-lg font-black tabular-nums mt-1">{{ stats[opt.value] ?? 0 }}</p>
        </button>
      </div>

      <!-- Filter pills -->
      <div class="flex gap-1.5 overflow-x-auto pb-2 mb-4 -mx-1 px-1">
        <button
          v-for="opt in filterOptions"
          :key="'pill-' + opt.value"
          @click="applyFilter(opt.value)"
          :class="[
            'inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold border whitespace-nowrap transition-colors shrink-0',
            activeFilter === opt.value
              ? 'bg-white text-gray-900 border-white'
              : 'bg-[var(--color-surface-muted)] text-[var(--color-text-secondary)] border-[var(--color-border-default)] hover:text-[var(--color-text-primary)] hover:bg-[var(--color-surface-muted)]'
          ]"
        >
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" :d="opt.icon" />
          </svg>
          {{ opt.label }}
        </button>
      </div>

      <!-- Timeline -->
      <div v-if="logs && logs.length > 0" class="relative">
        <!-- vertical line -->
        <div class="absolute left-[15px] top-2 bottom-2 w-px bg-white/5 hidden sm:block" />
        <div class="space-y-3">
          <div
            v-for="item in logs"
            :key="item.id"
            class="relative bg-[var(--color-surface-raised)] border border-white/5 rounded-2xl p-4 hover:border-[var(--color-border-default)] transition-colors sm:pl-10"
          >
            <!-- dot -->
            <span :class="['hidden sm:block absolute left-[11px] top-5 w-2 h-2 rounded-full ring-4 ring-gray-900', typeDot(item.type)]" />

            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                  <span :class="['inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black tracking-widest uppercase border', typeBadge(item.type)]">
                    {{ item.type_label }}
                  </span>
                  <span class="text-[11px] text-[var(--color-text-muted)]">{{ item.created_at_human }}</span>
                  <span v-if="item.metadata?.amount" class="text-[11px] font-bold text-[var(--color-text-primary)]">
                    Rp {{ Number(item.metadata.amount).toLocaleString('id-ID') }}
                  </span>
                </div>
                <h3 class="text-sm font-bold text-[var(--color-text-primary)] leading-tight truncate">{{ item.title }}</h3>
                <p class="text-xs text-[var(--color-text-secondary)] mt-1 line-clamp-2">{{ item.description }}</p>
                <div v-if="item.metadata" class="flex flex-wrap gap-1.5 mt-2">
                  <span v-if="item.metadata.category" class="px-2 py-0.5 bg-white/5 border border-white/5 rounded-full text-[11px] text-gray-300"># {{ item.metadata.category }}</span>
                  <span v-if="item.metadata.source_wallet" class="px-2 py-0.5 bg-white/5 border border-white/5 rounded-full text-[11px] text-gray-300">{{ item.metadata.source_wallet }}</span>
                  <span v-if="item.metadata.source" class="px-2 py-0.5 bg-white/5 border border-white/5 rounded-full text-[11px] text-[var(--color-text-muted)]">src: {{ item.metadata.source }}</span>
                  <span v-if="item.metadata.provider" class="px-2 py-0.5 bg-white/5 border border-white/5 rounded-full text-[11px] text-[var(--color-source-label)]">{{ item.metadata.provider }}</span>
                  <span v-if="item.metadata.fallback_from" class="px-2 py-0.5 bg-white/5 border border-white/5 rounded-full text-[11px] text-[var(--color-source-label)]/80" :title="item.metadata.fallback_reason || ''">{{ item.metadata.fallback_from }} → {{ item.metadata.fallback_to }}</span>
                </div>
              </div>
              <div class="shrink-0 text-right hidden sm:block">
                <p class="text-[11px] text-[var(--color-text-muted)] whitespace-nowrap">{{ new Date(item.created_at_raw).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) }}</p>
                <p class="text-label-sm text-[var(--color-text-muted)]">{{ new Date(item.created_at_raw).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Empty -->
      <div v-else class="text-center py-16 border border-dashed border-[var(--color-border-default)] rounded-2xl bg-[var(--color-surface-raised)]/50">
        <div class="w-12 h-12 mx-auto rounded-xl bg-white/5 flex items-center justify-center mb-3">
          <svg class="w-6 h-6 text-[var(--color-text-muted)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </div>
        <p class="text-sm font-bold text-[var(--color-text-primary)]">{{ t('settings.privacy.logs.empty_title') }}</p>
        <p class="text-xs text-[var(--color-text-muted)] mt-1 max-w-sm mx-auto">{{ t('settings.privacy.logs.empty_desc') }}</p>
        <p v-if="activeFilter !== 'all'" class="text-xs text-[var(--color-text-muted)] mt-3">{{ t('settings.privacy.logs.empty_filter') }} <span class="font-bold text-[var(--color-text-secondary)]">{{ activeFilter }}</span> — <button @click="applyFilter('all')" class="underline hover:text-[var(--color-text-primary)]">{{ t('settings.privacy.logs.show_all') }}</button></p>
      </div>

      <!-- Pagination -->
      <div v-if="pagination.total_pages > 1" class="mt-6 flex items-center justify-between">
        <p class="text-xs text-[var(--color-text-muted)]">{{ t('settings.privacy.logs.pagination.page') }} {{ pagination.current_page }} {{ t('settings.privacy.logs.pagination.of') }} {{ pagination.total_pages }} • {{ pagination.total }} {{ t('settings.privacy.logs.pagination.activities') }}</p>
        <div class="flex gap-2">
          <button
            @click="goPage(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-lg bg-[var(--color-surface-muted)] border border-[var(--color-border-default)] text-xs font-bold text-[var(--color-text-primary)] disabled:opacity-40 disabled:cursor-not-allowed hover:bg-[var(--color-surface-muted)]"
          >
            Prev
          </button>
          <button
            @click="goPage(pagination.current_page + 1)"
            :disabled="!pagination.has_more"
            class="px-3 py-1.5 rounded-lg bg-[var(--color-brand)] border border-[var(--color-brand)] text-xs font-bold text-[var(--color-brand-on)] disabled:opacity-40 disabled:cursor-not-allowed hover:bg-[var(--color-brand-hover)]"
          >
            Next
          </button>
        </div>
      </div>

      <!-- Hint diagnostic — hanya tampil saat filter memory atau all & memory kosong, agar tidak bocor ke transaksi/settings/ai/chat -->
      <div v-if="activeFilter === 'memory' || (activeFilter === 'all' && (stats.memory ?? 0) === 0)" class="mt-6 rounded-xl border border-[var(--color-status-warning)]/20 bg-[var(--color-status-warning)]/5 px-4 py-3">
        <p class="text-xs font-bold text-[var(--color-status-warning)]">{{ t('settings.privacy.logs.hint_title') }}</p>
        <p class="text-xs text-[var(--color-status-warning)]/70 mt-1 leading-relaxed">
          {{ t('settings.privacy.logs.hint_desc') }}
        </p>
      </div>
    </SettingsLayout>
  </AuthenticatedLayout>
</template>
