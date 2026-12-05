<template>
    <div class="px-4 pt-4 pb-8 sm:px-6 lg:px-8 w-full lg:max-w-7xl mx-auto space-y-5 animate-pulse">
        <div class="space-y-4">
            <div class="hidden lg:block space-y-2">
                <div class="h-3 w-24 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="h-8 w-48 rounded-full bg-[var(--color-surface-muted)]"></div>
            </div>
            <div class="grid grid-cols-2 gap-1 p-1 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)]">
                <div class="h-10 rounded-lg bg-[var(--color-surface-muted)]"></div>
                <div class="h-10 rounded-lg bg-[var(--color-surface-muted)]"></div>
            </div>
        </div>

        <div class="rounded-2xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)] p-5 space-y-3">
            <div class="h-3 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-9 w-56 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-3 w-28 rounded-full bg-[var(--color-surface-overlay)]"></div>
        </div>

        <div class="flex items-center gap-3 px-1">
            <div class="h-4 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-px flex-1 bg-[var(--color-border-default)]"></div>
        </div>
        <div class="space-y-2">
            <div v-for="row in 5" :key="row" class="flex items-center gap-3 p-3 rounded-xl border border-[var(--color-border-default)] bg-[var(--color-surface-raised)]">
                <div class="w-1 h-10 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
                <div class="flex-1 space-y-2 min-w-0">
                    <div class="h-4 w-2/5 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="h-3 w-3/5 rounded-full bg-[var(--color-surface-overlay)]"></div>
                </div>
                <div class="h-8 w-14 rounded-lg bg-[var(--color-surface-muted)] shrink-0"></div>
            </div>
        </div>
    </div>
</template>
