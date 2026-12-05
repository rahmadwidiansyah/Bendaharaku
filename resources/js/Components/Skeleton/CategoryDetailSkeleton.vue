<template>
    <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-3xl mx-auto space-y-4 animate-pulse">
        <div class="hidden lg:flex items-center justify-between mb-6">
            <div class="h-7 w-36 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-11 w-28 rounded-full bg-[var(--color-surface-muted)]"></div>
        </div>

        <div class="rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)] p-4">
            <div class="flex items-center gap-3">
                <div class="w-16 h-16 rounded-2xl bg-[var(--color-surface-muted)] shrink-0"></div>
                <div class="flex-1 space-y-2">
                    <div class="h-5 w-2/3 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="h-6 w-24 rounded-full bg-[var(--color-surface-overlay)]"></div>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-[var(--color-border-subtle)] space-y-2">
                <div class="h-3 w-36 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="h-8 w-48 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="flex justify-between items-center pt-1">
                    <div class="h-4 w-24 rounded-full bg-[var(--color-surface-overlay)]"></div>
                    <div class="h-10 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <div class="h-4 w-36 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-px bg-[var(--color-border-subtle)] flex-1"></div>
        </div>
        <div class="overflow-hidden rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)]">
            <div v-for="row in 4" :key="row" class="flex items-center gap-3 px-3 py-3 min-h-16 border-b border-[var(--color-border-subtle)] last:border-b-0">
                <div class="w-11 h-11 rounded-xl bg-[var(--color-surface-muted)] shrink-0"></div>
                <div class="flex-1 space-y-2 min-w-0">
                    <div class="h-4 w-3/4 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="h-3 w-1/2 rounded-full bg-[var(--color-surface-overlay)]"></div>
                </div>
                <div class="h-4 w-16 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
            </div>
        </div>
        <div class="lg:hidden h-12 rounded-full bg-[var(--color-surface-muted)]"></div>
    </div>
</template>
