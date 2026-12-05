<template>
    <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full lg:max-w-5xl mx-auto space-y-4 sm:space-y-5 animate-pulse">
        <div class="hidden lg:block space-y-2 mb-4">
            <div class="h-3 w-24 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="h-7 w-40 rounded-full bg-[var(--color-surface-overlay)]"></div>
        </div>

        <div class="h-32 sm:h-36 rounded-2xl bg-[var(--color-surface-muted)]"></div>
        <div class="h-12 rounded-full bg-[var(--color-surface-muted)]"></div>

        <section v-for="group in 2" :key="group" class="space-y-3">
            <div class="h-6 w-32 rounded-full bg-[var(--color-surface-muted)]"></div>
            <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-3">
                <div v-for="wallet in 3" :key="wallet" class="flex flex-col justify-between min-h-24 p-4 rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface-raised)]">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-full bg-[var(--color-surface-muted)] shrink-0"></div>
                        <div class="h-4 w-3/5 rounded-full bg-[var(--color-surface-muted)]"></div>
                    </div>
                    <div class="h-5 w-2/3 rounded-full bg-[var(--color-surface-muted)] mt-3"></div>
                </div>
            </div>
        </section>
    </div>
</template>
