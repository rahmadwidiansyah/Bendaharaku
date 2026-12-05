<template>
    <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-3xl mx-auto space-y-4 animate-pulse">
        <div class="hidden lg:block mb-6">
            <div class="h-7 w-40 rounded-full bg-[var(--color-surface-muted)]"></div>
        </div>

        <div class="rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)] px-4 py-5 text-center">
            <div class="w-14 h-14 rounded-2xl bg-[var(--color-surface-muted)] mx-auto mb-3"></div>
            <div class="h-3 w-28 rounded-full bg-[var(--color-surface-muted)] mx-auto"></div>
            <div class="h-9 w-48 rounded-full bg-[var(--color-surface-muted)] mx-auto mt-2"></div>
            <div class="h-11 w-32 rounded-full bg-[var(--color-surface-muted)] mx-auto mt-4"></div>
        </div>

        <div class="flex items-center gap-2">
            <div class="h-8 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-10 w-28 rounded-full bg-[var(--color-surface-muted)] ml-auto"></div>
        </div>
        <div class="flex items-center gap-2">
            <div class="h-4 w-40 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-px bg-[var(--color-border-subtle)] flex-1"></div>
        </div>

        <div class="space-y-2">
            <div v-for="row in 5" :key="row" class="flex items-center gap-3 p-3 rounded-xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)]">
                <div class="w-11 h-11 rounded-xl bg-[var(--color-surface-muted)] shrink-0"></div>
                <div class="flex-1 space-y-2 min-w-0">
                    <div class="h-4 w-3/5 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="h-3 w-4/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
                </div>
                <div class="h-4 w-16 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
            </div>
        </div>
    </div>
</template>
