<script setup>
/**
 * EmptyState.vue
 *
 * Empty state konsisten: ikon vektor + sebab + satu aksi.
 * `icon` menerima nama ikon Lucide (mis. "inbox", "wallet").
 * Nilai lama berupa emoji tetap aman — jatuh ke ikon netral.
 */

import { computed } from 'vue'
import AppIcon from '@/Components/AppIcon.vue'

const props = defineProps({
    icon: {
        type: String,
        default: 'inbox',
    },
    title: {
        type: String,
        required: true,
    },
    message: {
        type: String,
        default: null,
    },
    compact: {
        type: Boolean,
        default: false,
    },
})

// Nama ikon Lucide = huruf kecil + tanda hubung. Emoji / karakter lain
// tidak dikenali AppIcon, jadi pakai ikon netral.
const iconName = computed(() =>
    /^[a-z0-9-]+$/.test(props.icon) ? props.icon : 'inbox'
)
</script>

<template>
    <div
        :class="[
            'flex flex-col items-center justify-center text-center',
            compact ? 'py-8 px-4' : 'py-14 px-6',
        ]"
        role="status"
        :aria-label="title"
    >
        <span
            :class="[
                'w-14 h-14 mb-4 rounded-full bg-[var(--color-surface-container)] flex items-center justify-center text-[var(--color-on-surface-variant)]',
            ]"
            aria-hidden="true"
        >
            <AppIcon :icon="iconName" class="w-7 h-7" />
        </span>

        <p class="text-[16px] leading-6 font-semibold text-[var(--color-text-primary)]">
            {{ title }}
        </p>

        <p
            v-if="message"
            class="text-[14px] leading-5 text-[var(--color-text-muted)] mt-1 max-w-xs"
        >
            {{ message }}
        </p>

        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
