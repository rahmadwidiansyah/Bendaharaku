<template>
    <div class="px-4 py-4 sm:px-6 sm:py-6 lg:px-8 w-full max-w-7xl mx-auto space-y-5 animate-pulse">
        <div class="space-y-2">
            <div class="h-3 w-28 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-7 w-48 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-4 w-3/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
        </div>
        <div class="space-y-4 rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)] p-4 sm:p-5">
            <div v-for="field in 4" :key="field" class="space-y-2">
                <div class="h-4 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="h-11 w-full rounded-xl bg-[var(--color-surface-muted)]"></div>
                <div v-if="field === 1" class="h-3 w-3/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
            </div>
            <div class="h-11 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
        </div>
    </div>
</template>
