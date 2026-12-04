<script setup>
import { ref } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import TextInput from '@/Components/TextInput.vue';
import FormLabel from '@/Components/FormLabel.vue';
import Button from '@/Components/Button.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { useForm } from '@inertiajs/vue3';

const form = useForm({ password: '' });
const showPassword = ref(false);
const submit = () => form.post(route('password.confirm'), { onFinish: () => form.reset() });
</script>

<template>
    <GuestLayout title="Konfirmasi Password">
        <template #header>
            <div class="mt-4">
                <h1 class="text-[24px] leading-8 font-bold tracking-tight text-[var(--color-text-primary)]">Area Aman</h1>
                <p class="text-[12px] leading-4 text-[var(--color-text-secondary)] mt-1">Verifikasi identitas Anda</p>
            </div>
        </template>

        <p class="text-[14px] leading-5 text-[var(--color-text-secondary)] mb-5">
            Area aman memerlukan konfirmasi password sebelum melanjutkan.
        </p>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <FormLabel for="confirm-password" required>Password Anda</FormLabel>
                <TextInput id="confirm-password" v-model="form.password" :type="showPassword ? 'text' : 'password'" :error="form.errors.password" required autocomplete="current-password" autofocus>
                    <template #icon-left><AppIcon icon="lock" iconClass="w-5 h-5" /></template>
                    <template #icon-right>
                        <button type="button" @click="showPassword = !showPassword" class="flex items-center justify-center w-8 h-8 rounded-full text-[var(--color-text-muted)] hover:text-[var(--color-text-primary)] transition-colors" aria-label="Tampilkan atau sembunyikan password" tabindex="-1">
                            <AppIcon :icon="showPassword ? 'eye-off' : 'eye'" iconClass="w-5 h-5" />
                        </button>
                    </template>
                </TextInput>
            </div>
            <Button type="submit" variant="primary" size="lg" fullWidth :loading="form.processing" class="!mt-6">Konfirmasi Akses</Button>
        </form>
    </GuestLayout>
</template>
