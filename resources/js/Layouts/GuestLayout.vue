<script setup>
import { Head } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

defineProps({
    title: {
        type: String,
        default: 'Bendaharaku',
    },
});
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-[var(--color-surface-base)] text-[var(--color-text-primary)] font-sans antialiased selection:bg-[var(--color-primary-container)] selection:text-[var(--color-on-primary-container)]">
        <div class="w-full max-w-[420px] mx-auto min-h-screen flex flex-col px-4 sm:px-6 pt-6 pb-6">
            <!-- Brand row: tile 32 + wordmark 15 -->
            <div class="flex items-center gap-2.5 h-10 shrink-0">
                <ApplicationLogo class="w-8 h-8 text-[17px]" />
                <span class="text-[15px] leading-5 font-bold tracking-tight text-[var(--color-text-primary)]">
                    Bendaharaku
                </span>
            </div>

            <slot name="header" />

            <div class="mt-6">
                <slot />
            </div>

            <p class="mt-auto pt-10 text-center text-[12px] leading-4 text-[var(--color-text-muted)]">
                &copy; {{ new Date().getFullYear() }} Bendaharaku
            </p>
        </div>
    </div>
</template>
