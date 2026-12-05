<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useScrollRestore } from '@/Composables/useScrollRestore.js';

const { t } = useI18n();

interface Props {
  title?: string;
  description?: string;
  hideBack?: boolean;
}

withDefaults(defineProps<Props>(), {
  title: '',
  description: '',
  hideBack: false,
});

useScrollRestore();
</script>

<template>
  <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <!-- Custom header (mis. MemoryManage/MemoryDetail yang membawa tombol kembali) -->
    <div v-if="$slots.header" class="mb-4 sm:mb-6">
      <slot name="header" />
    </div>

    <!-- Page title -->
    <div v-if="title" class="mb-4 sm:mb-6">
      <h1 class="text-lg sm:text-2xl font-black text-[var(--color-text-primary)] tracking-tight leading-none">{{ title }}</h1>
      <p v-if="description" class="text-xs sm:text-sm text-[var(--color-text-secondary)] mt-1 sm:mt-1.5 font-medium">{{ description }}</p>
    </div>

    <!-- Page content -->
    <div class="space-y-4">
      <slot />
    </div>

  </div>
</template>
