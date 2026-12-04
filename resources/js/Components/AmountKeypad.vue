<script setup>
/**
 * AmountKeypad.vue
 *
 * Keypad numerik mobile untuk input nominal transaksi.
 * Diekstrak dari Create.vue dan Edit.vue — grid tombol identik di keduanya.
 *
 * Emits:
 *   key — String key yang ditekan: '0'-'9', '000', 'del', 'C'
 *
 * Usage:
 *   <AmountKeypad @key="handleKeypad" />
 */

defineEmits(['key'])

// Urutan tombol keypad — standar bank & e-wallet (1 di kiri atas, bukan kiri bawah)
const keys = [
    '1', '2', '3',
    '4', '5', '6',
    '7', '8', '9',
    '000', '0', 'del',
]
</script>

<template>
    <div class="grid grid-cols-3 gap-2" role="group" aria-label="Keypad input nominal">
        <button
            v-for="k in keys"
            :key="k"
            type="button"
            :aria-label="k === 'del' ? 'Hapus digit terakhir' : k === '000' ? 'Tambah tiga nol' : `Digit ${k}`"
            class="h-12 rounded-[10px] bg-[var(--color-surface-container-low)] border border-[var(--color-border-subtle)] text-[var(--color-text-primary)] flex items-center justify-center transition-colors hover:bg-[var(--color-surface-container)] active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-primary)]/40"
            @click="$emit('key', k)"
        >
            <!-- Delete icon — backspace keyboard style -->
            <template v-if="k === 'del'">
                <svg class="w-5 h-5 text-[var(--color-expense-text)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 3H7L2 12l5 9h15a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2z" />
                    <line x1="17" y1="9" x2="11" y2="15" stroke-linecap="round"/>
                    <line x1="11" y1="9" x2="17" y2="15" stroke-linecap="round"/>
                </svg>
            </template>

            <!-- 000 shortcut -->
            <template v-else-if="k === '000'">
                <span class="text-[15px] leading-6 font-semibold text-[var(--color-text-secondary)]">000</span>
            </template>

            <!-- Digit biasa -->
            <template v-else>
                <span class="text-[20px] leading-7 font-semibold text-[var(--color-text-primary)]">{{ k }}</span>
            </template>
        </button>
    </div>
</template>
