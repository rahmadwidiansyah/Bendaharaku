<script setup>
/**
 * Button.vue
 *
 * Komponen button reusable untuk seluruh aplikasi.
 * Menggantikan semua hardcode button class yang tersebar di setiap halaman.
 *
 * Props:
 *   variant   — Varian visual button:
 *               'primary'   → bg purple gradient (CTA utama)
 *               'secondary' → bg gray gradient, border subtle (aksi sekunder)
 *               'danger'    → bg red gradient (destructive/hapus)
 *               'ghost'     → transparan, border, teks saja
 *               'link'      → tanpa background/border, seperti teks link
 *               (default: 'primary')
 *
 *   size      — Ukuran button:
 *               'xs'  → sangat kecil, untuk badge-like button
 *               'sm'  → kecil
 *               'md'  → default
 *               'lg'  → besar (form submit utama)
 *               (default: 'md')
 *
 *   type      — Native button type: 'button' | 'submit' | 'reset'
 *               (default: 'button')
 *
 *   disabled  — Nonaktifkan button (default: false)
 *
 *   loading   — Tampilkan spinner loading & nonaktifkan button (default: false)
 *
 *   fullWidth — Melebar penuh (w-full) (default: false)
 *
 *   as        — Render sebagai elemen lain: 'button' | 'a' | Link
 *               Gunakan 'a' untuk external link.
 *               Untuk Inertia Link, pakai :href + as="a" atau gunakan slot.
 *               (default: 'button')
 *
 * Slots:
 *   default   — Konten button (teks, icon, dsb)
 *   icon-left — Icon di sebelah kiri teks (opsional)
 *   icon-right— Icon di sebelah kanan teks (opsional)
 *
 * Emits:
 *   click     — Dipancarkan saat button diklik (hanya jika tidak disabled/loading)
 *
 * Usage:
 *   <Button variant="primary" size="lg" :loading="form.processing" @click="submit">
 *     Simpan
 *   </Button>
 *
 *   <Button variant="secondary" size="sm">
 *     <template #icon-left><IconEdit /></template>
 *     Edit
 *   </Button>
 *
 *   <Button variant="danger" @click="hapus">Hapus</Button>
 */

import { computed } from 'vue'

const props = defineProps({
    variant: {
        type: String,
        default: 'primary',
        validator: (v) => ['primary', 'tonal', 'secondary', 'outlined', 'danger', 'ghost', 'link'].includes(v),
    },
    size: {
        type: String,
        default: 'md',
        validator: (v) => ['xs', 'sm', 'md', 'lg'].includes(v),
    },
    type: {
        type: String,
        default: 'button',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    fullWidth: {
        type: Boolean,
        default: false,
    },
    as: {
        type: String,
        default: 'button',
    },
})

const emit = defineEmits(['click'])

const isDisabled = computed(() => props.disabled || props.loading)

const handleClick = (e) => {
    if (isDisabled.value) {
        e.preventDefault()
        return
    }
    emit('click', e)
}

// ─── Variant classes ──────────────────────────────────────────────
const variantClasses = computed(() => ({
    primary: [
        'bg-[var(--color-primary)] text-[var(--color-on-primary)]',
        'hover:bg-[var(--color-primary)]/90',
        'border border-transparent',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    tonal: [
        'bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)]',
        'hover:bg-[var(--color-primary-container)]/80',
        'border border-transparent',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    secondary: [
        'bg-[var(--color-surface-container)]',
        'text-[var(--color-text-primary)]',
        'border border-[var(--color-border-default)] hover:border-[var(--color-border-strong)]',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    outlined: [
        'bg-transparent',
        'text-[var(--color-text-primary)]',
        'border border-[var(--color-outline)] hover:bg-[var(--color-surface-container)]',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    danger: [
        'bg-[var(--color-error)] text-[var(--color-on-error)]',
        'hover:bg-[var(--color-error)]/90',
        'border border-transparent',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    ghost: [
        'bg-transparent',
        'text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)]',
        'hover:bg-[var(--color-surface-container)]',
        'border border-transparent',
        'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100',
    ].join(' '),

    link: [
        'bg-transparent border-transparent',
        'text-[var(--color-primary)] hover:underline underline-offset-2',
        'disabled:opacity-50 disabled:cursor-not-allowed',
    ].join(' '),
}[props.variant]))

// ─── Size classes ─────────────────────────────────────────────────
// Kontrak FigCraft: 44dp default, 48dp untuk CTA form. xs/sm hanya
// untuk chip inline dan tetap punya hit area ≥ 36dp.
const sizeClasses = computed(() => ({
    xs: 'text-[12px] leading-4 px-2.5 py-1 gap-1 rounded-full min-h-7',
    sm: 'text-[13px] leading-5 px-3.5 py-1.5 gap-1.5 rounded-full min-h-9',
    md: 'text-[14px] leading-5 px-4 py-2.5 gap-2 rounded-full min-h-[44px]',
    lg: 'text-[14px] leading-5 font-semibold px-5 gap-2 rounded-[12px] min-h-[48px]',
}[props.size]))

// ─── Assembled classes ────────────────────────────────────────────
const buttonClasses = computed(() => [
    // Base
    'inline-flex items-center justify-center',
    'font-semibold',
    'transition-colors duration-150',
    'active:scale-[0.98] focus:outline-none',
    'focus-visible:ring-2 focus-visible:ring-[var(--color-brand)] focus-visible:ring-offset-2 focus-visible:ring-offset-[var(--color-surface-base)]',
    // Conditional
    props.fullWidth ? 'w-full' : '',
    isDisabled.value ? 'pointer-events-none' : '',
    variantClasses.value,
    sizeClasses.value,
].filter(Boolean).join(' '))
</script>

<template>
    <component
        :is="as"
        :type="as === 'button' ? type : undefined"
        :disabled="as === 'button' ? isDisabled : undefined"
        :aria-disabled="isDisabled ? 'true' : undefined"
        :aria-busy="loading ? 'true' : undefined"
        :class="buttonClasses"
        @click="handleClick"
        v-bind="$attrs"
    >
        <!-- Loading spinner -->
        <svg
            v-if="loading"
            class="animate-spin shrink-0"
            :class="size === 'xs' || size === 'sm' ? 'w-3.5 h-3.5' : 'w-4 h-4'"
            fill="none"
            viewBox="0 0 24 24"
            aria-hidden="true"
        >
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
        </svg>

        <!-- Icon kiri -->
        <span v-else-if="$slots['icon-left']" class="shrink-0" aria-hidden="true">
            <slot name="icon-left" />
        </span>

        <!-- Konten utama -->
        <slot />

        <!-- Icon kanan -->
        <span v-if="$slots['icon-right'] && !loading" class="shrink-0" aria-hidden="true">
            <slot name="icon-right" />
        </span>
    </component>
</template>
