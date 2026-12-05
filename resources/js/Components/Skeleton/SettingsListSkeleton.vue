<template>
    <div class="px-4 py-4 sm:px-6 sm:py-6 lg:px-8 w-full max-w-7xl mx-auto space-y-4 animate-pulse">
        <div class="space-y-2">
            <div class="h-3 w-28 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-7 w-48 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-4 w-3/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
        </div>
        <div class="flex gap-2 overflow-hidden">
            <div v-for="filter in 4" :key="filter" class="h-9 w-20 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
        </div>
        <div class="overflow-hidden rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)]">
            <div v-for="row in 6" :key="row" class="flex items-center gap-3 p-3 sm:p-4 border-b border-[var(--color-border-subtle)] last:border-b-0">
                <div class="w-10 h-10 rounded-xl bg-[var(--color-surface-muted)] shrink-0"></div>
                <div class="flex-1 space-y-2 min-w-0">
                    <div class="h-4 w-3/5 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="h-3 w-4/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
                </div>
                <div class="h-3 w-16 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
            </div>
        </div>
    </div>
</template>
