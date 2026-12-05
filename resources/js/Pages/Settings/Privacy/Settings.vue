<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsLayout from '../Layouts/SettingsLayout.vue';
import SettingsCard from '@/Components/Settings/SettingsCard.vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();


</script>

<template>
  <AuthenticatedLayout :fullWidth="true">
    <Head :title="t('settings.privacy.settings.title')" />
    
    <SettingsLayout
      :title="t('settings.privacy.settings.title')"
      :description="t('settings.privacy.settings.description')"
    >
      <SettingsCard :title="t('settings.privacy.settings.data_collection.title')" :description="t('settings.privacy.settings.data_collection.description')">
        <div class="px-3 py-1.5 sm:px-4 sm:py-2.5 bg-[var(--color-status-info)]/10 border border-[var(--color-status-info)]/20 rounded-lg sm:rounded-xl">
          <p class="text-2xs sm:text-sm text-[var(--color-status-info)] leading-relaxed">
            Semua data transaksi, kategori, dan pengaturan disimpan dalam database aplikasi Anda. Kami tidak membagikan data dengan pihak ketiga tanpa persetujuan.
          </p>
        </div>
      </SettingsCard>

      <SettingsCard :title="t('settings.privacy.settings.analytics.title')" :description="t('settings.privacy.settings.analytics.description')">
        <div class="px-3 py-1.5 sm:px-4 sm:py-2.5 bg-[var(--color-status-info)]/10 border border-[var(--color-status-info)]/20 rounded-lg sm:rounded-xl">
          <p class="text-2xs sm:text-sm text-[var(--color-status-info)] leading-relaxed">
            Kebijakan privasi organisasi berlaku untuk semua pengguna aplikasi ini. Semua log dan data audit disimpan secara internal untuk keamanan dan compliance.
          </p>
        </div>
      </SettingsCard>
    </SettingsLayout>
  </AuthenticatedLayout>
</template>
