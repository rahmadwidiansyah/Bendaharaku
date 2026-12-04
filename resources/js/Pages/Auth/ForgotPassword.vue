<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import TextInput from '@/Components/TextInput.vue';
import FormLabel from '@/Components/FormLabel.vue';
import Button from '@/Components/Button.vue';
import AppIcon from '@/Components/AppIcon.vue';
import { Link, useForm } from '@inertiajs/vue3';

defineProps({ status: String });
const form = useForm({ email: '' });
const submit = () => form.post(route('password.email'));
</script>

<template>
    <GuestLayout title="Lupa Password">
        <template #header>
            <div class="mt-4">
                <h1 class="text-[24px] leading-8 font-bold tracking-tight text-[var(--color-text-primary)]">Lupa Password?</h1>
                <p class="text-[12px] leading-4 text-[var(--color-text-secondary)] mt-1">Kami bantu meresetnya</p>
            </div>
        </template>

        <p class="text-[14px] leading-5 text-[var(--color-text-secondary)] mb-5">
            Masukkan email Anda, kami akan mengirim tautan reset password.
        </p>

        <div v-if="status" role="alert" class="mb-5 px-4 py-3 rounded-[12px] bg-[var(--color-primary-container)] text-[var(--color-on-primary-container)] text-[13px] leading-5">
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <FormLabel for="forgot-email" required>Email</FormLabel>
                <TextInput id="forgot-email" v-model="form.email" type="email" placeholder="email@contoh.com" :error="form.errors.email" required autofocus autocomplete="email">
                    <template #icon-left><AppIcon icon="mail" iconClass="w-5 h-5" /></template>
                </TextInput>
            </div>
            <Button type="submit" variant="primary" size="lg" fullWidth :loading="form.processing" class="!mt-6">Kirim Link Reset</Button>
        </form>

        <div class="flex items-center justify-center gap-1 min-h-[44px] mt-4 text-[12px] leading-4 text-[var(--color-text-secondary)]">
            <span>Ingat password?</span>
            <Link :href="route('login')" class="font-semibold text-[var(--color-primary)] hover:underline underline-offset-2">Masuk</Link>
        </div>
    </GuestLayout>
</template>
