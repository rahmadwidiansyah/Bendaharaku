<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Button from '@/Components/Button.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ status: String });
const form = useForm({});
const submit = () => form.post(route('verification.send'));
const verificationLinkSent = computed(() => props.status === 'verification-link-sent');
const logout = () => useForm().post(route('logout'));
</script>

<template>
    <GuestLayout title="Verifikasi Email">
        <template #header>
            <div class="mt-4">
                <h1 class="text-[24px] leading-8 font-bold tracking-tight text-[var(--color-text-primary)]">Cek Email Anda</h1>
                <p class="text-[12px] leading-4 text-[var(--color-text-secondary)] mt-1">Verifikasi untuk melanjutkan</p>
            </div>
        </template>

        <p class="text-[14px] leading-5 text-[var(--color-text-secondary)] mb-5">
            Terima kasih telah mendaftar! Silakan verifikasi email Anda melalui tautan yang kami kirim. Jika belum menerima, kami bisa kirim ulang.
        </p>

        <div v-if="verificationLinkSent" role="alert" class="mb-5 px-4 py-3 rounded-[12px] bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] text-[13px] leading-5">
            Link verifikasi baru telah dikirim ke email Anda.
        </div>

        <form @submit.prevent="submit">
            <Button type="submit" variant="primary" size="lg" fullWidth :loading="form.processing">
                <template #icon-left><AppIcon icon="mail" iconClass="w-[18px] h-[18px]" /></template>
                Kirim Ulang Email
            </Button>
        </form>

        <button @click="logout" class="w-full h-11 mt-3 text-[13px] leading-5 font-semibold text-[var(--color-text-muted)] hover:text-[var(--color-text-primary)] rounded-full hover:bg-[var(--color-surface-container)] transition-colors">
            Keluar Akun
        </button>
    </GuestLayout>
</template>
