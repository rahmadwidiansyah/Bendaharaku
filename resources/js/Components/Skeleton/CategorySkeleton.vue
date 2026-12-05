<template>
    <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-3xl mx-auto space-y-5 animate-pulse">
        <div class="hidden lg:flex items-end justify-between mb-6">
            <div class="space-y-2">
                <div class="h-7 w-40 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="h-3 w-28 rounded-full bg-[var(--color-surface-overlay)]"></div>
            </div>
            <div class="h-11 w-36 rounded-full bg-[var(--color-surface-muted)]"></div>
        </div>

        <div class="lg:hidden h-16 rounded-2xl bg-[var(--color-surface-muted)]"></div>

        <section v-for="group in 3" :key="group" class="space-y-2">
            <div class="flex items-center gap-2 px-1">
                <div class="h-3 w-20 rounded-full bg-[var(--color-surface-muted)]"></div>
                <div class="h-3 w-6 rounded-full bg-[var(--color-surface-overlay)]"></div>
            </div>
            <div class="overflow-hidden rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)]">
                <div v-for="row in 3" :key="row" class="flex items-center gap-3 px-3 py-2 min-h-16 border-b border-[var(--color-border-subtle)] last:border-b-0">
                    <div class="w-11 h-11 rounded-xl bg-[var(--color-surface-muted)] shrink-0"></div>
                    <div class="h-4 w-2/5 rounded-full bg-[var(--color-surface-muted)]"></div>
                    <div class="w-5 h-5 rounded-full bg-[var(--color-surface-muted)] ml-auto shrink-0"></div>
                </div>
            </div>
        </section>
    </div>
</template>
