<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/Components/AppIcon.vue';
import EmptyState from '@/Components/EmptyState.vue';
import { getCategoryIconColor } from '@/Composables/useIcon.js';

const { t } = useI18n();

const props = defineProps({
    groupedCategories: Object,
    totalCategories: Number,
});

const desiredOrder = ['Income', 'Expense', 'Transfer', 'Debt', 'Receivable'];

const sortedGroups = computed(() => {
    return Object.entries(props.groupedCategories).sort((a, b) => {
        const posA = desiredOrder.indexOf(a[0]);
        const posB = desiredOrder.indexOf(b[0]);
        return (posA === -1 ? 999 : posA) - (posB === -1 ? 999 : posB);
    });
});

const getTheme = (typeName) => {
    return {
        'Income': { text: 'text-[var(--color-income-text)]', bg: 'bg-[var(--color-income-bg)]' },
        'Expense': { text: 'text-[var(--color-expense-text)]', bg: 'bg-[var(--color-expense-bg)]' },
        'Transfer': { text: 'text-[var(--color-transfer-text)]', bg: 'bg-[var(--color-transfer-bg)]' },
        'Debt': { text: 'text-[var(--color-debt-text)]', bg: 'bg-[var(--color-debt-bg)]' },
        'Receivable': { text: 'text-[var(--color-receivable-text)]', bg: 'bg-[var(--color-receivable-bg)]' },
    }[typeName] || { text: 'text-[var(--color-text-muted)]', bg: 'bg-[var(--color-surface-container)]' };
};

const getHeaderText = (typeName) => {
    return t('category.typeHeaders.' + typeName) || t('types.other');
};
</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="$t('category.title')" />

        <div class="px-4 pt-4 pb-6 w-full lg:max-w-3xl mx-auto sm:px-6 lg:px-8 relative z-10">

            <header class="hidden lg:flex justify-between items-end mb-6">
                <div>
                    <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ $t('category.title') }}</h1>
                    <p class="text-[13px] leading-5 text-[var(--color-text-muted)] mt-0.5">
                        {{ $t('category.totalLabel') }} · {{ totalCategories }}
                    </p>
                </div>
                <Link :href="route('categories.create')"
                    class="inline-flex items-center gap-2 h-11 px-5 rounded-full bg-[var(--color-primary)] text-[var(--color-on-primary)] text-[14px] font-semibold hover:bg-[var(--color-brand-hover)] active:scale-[0.99] transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                    </svg>
                    {{ $t('category.addNew') }}
                </Link>
            </header>

            <!-- Aksi utama di mobile -->
            <Link :href="route('categories.create')"
                class="lg:hidden flex items-center gap-3 min-h-[64px] p-3 mb-5 bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] active:scale-[0.99] transition-colors">
                <span class="w-11 h-11 rounded-[12px] bg-[var(--color-surface-container)] flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6 text-[var(--color-text-secondary)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                    </svg>
                </span>
                <span class="flex-1 min-w-0">
                    <span class="block text-[15px] leading-6 font-semibold text-[var(--color-text-primary)]">{{ $t('category.addNew') }}</span>
                    <span class="block text-[13px] leading-5 text-[var(--color-text-muted)]">{{ $t('category.titleCreate') }}</span>
                </span>
                <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </Link>

            <section v-for="([typeName, categories], index) in sortedGroups" :key="typeName"
                class="mb-5 animate-fade-in-up" :style="{ animationDelay: (index * 80) + 'ms' }">
                <div class="flex items-center gap-2 mb-2 px-1">
                    <span class="w-1.5 h-1.5 rounded-full" :class="getTheme(typeName).bg"></span>
                    <h2 class="text-label-sm leading-4 font-semibold uppercase tracking-[0.06em]" :class="getTheme(typeName).text">
                        {{ getHeaderText(typeName) }}
                    </h2>
                    <span class="text-[11px] leading-4 text-[var(--color-text-disabled)]">· {{ categories.length }}</span>
                </div>

                <div class="bg-[var(--color-surface-raised)] border border-[var(--color-border-subtle)] rounded-[16px] overflow-hidden">
                    <Link v-for="category in categories" :key="category.id"
                        :href="route('categories.show', category.id)"
                        :title="category.category_name"
                        class="flex items-center gap-3 min-h-[64px] px-3 py-2 border-b border-[var(--color-border-subtle)] last:border-b-0 hover:bg-[var(--color-surface-container)] active:bg-[var(--color-surface-container-high)] transition-colors">

                        <span class="relative w-11 h-11 rounded-[12px] flex items-center justify-center shrink-0" :class="getTheme(typeName).bg">
                            <AppIcon :icon="category.icon" fallback="folder" :class="['w-6 h-6', getCategoryIconColor(category.type?.name)]" />
                            <svg v-if="category.system_key" class="absolute -top-1 -right-1 w-3.5 h-3.5 text-[var(--color-text-muted)]" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                            </svg>
                        </span>

                        <span class="flex-1 min-w-0 text-[15px] leading-6 font-medium text-[var(--color-text-primary)] truncate">
                            {{ category.category_name }}
                        </span>

                        <svg class="w-5 h-5 text-[var(--color-text-muted)] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </Link>
                </div>
            </section>

            <EmptyState
                v-if="Object.keys(groupedCategories).length === 0"
                icon="folder-open"
                :title="$t('empty.category')"
                :message="$t('empty.categoryMsg')"
            />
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
</style>
