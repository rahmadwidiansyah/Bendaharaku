<script setup>
/**
 * NavItem.vue
 *
 * Komponen navigasi reusable yang mendukung dua mode tampilan:
 *   - mobile: icon + label vertikal (BottomNav) dengan animasi Material 3
 *   - desktop: icon + label horizontal (Sidebar)
 *
 * Props:
 *   href         — URL tujuan (wajib)
 *   label        — Teks label navigasi (wajib)
 *   active       — Apakah item ini sedang aktif
 *   isDesktop    — Apakah sedang dalam mode desktop/sidebar
 *   sidebarOpen  — Apakah sidebar sedang terbuka (hanya relevan di desktop)
 *
 * Slots:
 *   icon         — SVG icon yang ditampilkan
 *
 * Accessibility:
 *   - aria-current="page" saat aktif
 *   - aria-label dari prop label
 */

import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({
    href: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    active: {
        type: Boolean,
        default: false,
    },
    isDesktop: {
        type: Boolean,
        default: false,
    },
    sidebarOpen: {
        type: Boolean,
        default: true,
    },
})

const linkClasses = computed(() => {
    const base = 'flex items-center transition-colors duration-150 group focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-brand)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--color-surface-base)]'

    if (props.isDesktop) {
        const desktopBase = 'flex-row gap-3 w-full min-h-[44px] px-3 py-2.5 rounded-[12px] text-[13px] font-medium'
        if (props.active) {
            return `${base} ${desktopBase} text-[var(--color-on-primary-container)] bg-[var(--color-primary-container)]`
        }
        return `${base} ${desktopBase} text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)] hover:bg-[var(--color-surface-container)]`
    }

    // Mobile: ikon 24 + label 12, center di dalam pill nav.
    return `${base} flex-col justify-center gap-0.5 flex-1 h-full min-w-0`
})

const iconWrapperClasses = computed(() => {
    if (props.isDesktop) return 'w-5 h-5 shrink-0'
    return props.active
        ? 'w-6 h-6 shrink-0 text-[var(--color-primary)]'
        : 'w-6 h-6 shrink-0 text-[var(--color-on-surface-variant)]'
})

const labelClasses = computed(() => {
    if (props.isDesktop) {
        if (!props.sidebarOpen) return 'hidden'
        return 'text-[13px] font-medium leading-5'
    }
    return props.active
        ? 'text-[12px] font-semibold leading-4 text-[var(--color-primary)]'
        : 'text-[12px] font-medium leading-4 text-[var(--color-on-surface-variant)]'
})
</script>

<template>
    <Link
        :href="href"
        :prefetch="true"
        cache-for="60"
        :class="linkClasses"
        :aria-current="active ? 'page' : undefined"
        :aria-label="label"
        :title="label"
    >
        <span :class="iconWrapperClasses" aria-hidden="true">
            <slot name="icon" />
        </span>

        <span :class="labelClasses">{{ label }}</span>
    </Link>
</template>
