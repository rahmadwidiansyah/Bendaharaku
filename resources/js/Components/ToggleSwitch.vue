<script setup>
/**
 * ToggleSwitch — switch tema Default.
 * Menggantikan markup toggle (input.sr-only peer + track) yang sebelumnya
 * diduplikasi manual di halaman-halaman Settings.
 *
 * Aksesibilitas: input checkbox asli tetap jadi sumber state (keyboard
 * Space bekerja), ditambah role="switch" + aria-checked.
 */
defineProps({
    modelValue: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    ariaLabel: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'change'])
</script>

<template>
    <label class="relative inline-flex items-center cursor-pointer" :class="disabled ? 'opacity-60 cursor-not-allowed' : ''">
        <input
            type="checkbox"
            class="sr-only peer"
            role="switch"
            :aria-checked="modelValue"
            :checked="modelValue"
            :disabled="disabled"
            :aria-label="ariaLabel || undefined"
            @change="emit('update:modelValue', $event.target.checked); emit('change', $event)"
        />
        <div class="relative w-11 h-[26px] bg-[var(--color-surface-container-highest)] peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-[var(--color-brand)] peer-focus:ring-offset-2 peer-focus:ring-offset-[var(--color-surface-base)] rounded-full peer peer-checked:after:translate-x-[18px] after:content-[''] after:absolute after:top-[3px] after:left-[3px] after:bg-[var(--color-surface-raised)] after:rounded-full after:h-5 after:w-5 after:shadow-sm after:transition-transform peer-checked:bg-[var(--color-primary)]"></div>
    </label>
</template>
