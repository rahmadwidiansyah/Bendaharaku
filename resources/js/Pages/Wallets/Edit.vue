<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import IconPicker from '@/Components/IconPicker.vue';
import ConfirmationDialog from '@/Components/ConfirmationDialog.vue';
import FormLabel from '@/Components/FormLabel.vue';
import Button from '@/Components/Button.vue';
import { computed, ref, nextTick, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    wallet: Object,
});

const form = useForm({
    name: props.wallet.name,
    balance: props.wallet.balance,
    icon: props.wallet.icon || 'wallet',
    icon_file: null,
    keyword: props.wallet.keyword || '',

    _method: 'PUT'
});

const submit = () => {
    form.post(route('wallets.update', props.wallet.id));
};

const displayAmount = computed({
    get() {
        return form.balance ? new Intl.NumberFormat('id-ID').format(form.balance) : '';
    },
    set(val) {
        const num = String(val).replace(/\D/g, '');
        form.balance = num;
    }
});

const deleteForm = useForm({});
const showDeleteConfirm = ref(false);
const deleteWallet = () => {
    showDeleteConfirm.value = true;
};
const confirmDeleteWallet = () => {
    deleteForm.delete(route('wallets.destroy', props.wallet.id));
};

const keywordRef = ref(null);
const autoResizeKeyword = () => {
    nextTick(() => {
        const el = keywordRef.value;
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = Math.min(el.scrollHeight, 160) + 'px';
    });
};
onMounted(() => autoResizeKeyword());
</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="t('wallet.titleEdit')" />
        <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full max-w-xl mx-auto relative">

            <header class="hidden lg:block mb-6">
                <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ t('wallet.titleEdit') }}</h1>
            </header>

            <form @submit.prevent="submit" class="space-y-5">

                <div>
                    <FormLabel for="wallet-balance" required>{{ t('wallet.balance') }}</FormLabel>
                    <div class="h-[var(--size-field)] bg-[var(--color-surface-raised)] border rounded-[12px] px-4 flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                        :class="form.errors.balance ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                        <span class="text-[15px] leading-6 font-semibold text-[var(--color-text-muted)] mr-3">Rp</span>
                        <input id="wallet-balance" type="text" inputmode="numeric" required v-model="displayAmount"
                            class="w-full bg-transparent border-none text-[var(--color-text-primary)] tnum p-0 text-[18px] leading-7 font-semibold placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none">
                    </div>
                    <p v-if="form.errors.balance" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.balance }}</p>
                </div>

                <div class="flex gap-3 items-end">
                    <div class="flex-none">
                        <IconPicker v-model="form.icon" @file-selected="(file) => form.icon_file = file"
                            :defaultIcon="wallet.icon || 'wallet'" />
                    </div>

                    <div class="flex-1 min-w-0">
                        <FormLabel for="wallet-name" required>{{ t('wallet.name') }}</FormLabel>
                        <div class="h-[var(--size-field)] bg-[var(--color-surface-raised)] border rounded-[12px] px-4 flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                            :class="form.errors.name ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                            <input id="wallet-name" type="text" v-model="form.name" required :placeholder="t('wallet.namePlaceholder')"
                                class="w-full bg-transparent border-none text-[var(--color-text-primary)] p-0 text-[15px] leading-6 placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none">
                        </div>
                        <p v-if="form.errors.name" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.name }}</p>
                    </div>
                </div>

                <div>
                    <FormLabel for="wallet-keyword">{{ t('wallet.keyword') }}</FormLabel>
                    <div class="bg-[var(--color-surface-raised)] border rounded-[12px] px-4 py-3 min-h-[64px] flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                        :class="form.errors.keyword ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                        <textarea id="wallet-keyword" ref="keywordRef" v-model="form.keyword" :placeholder="t('wallet.keywordHint')" rows="1"
                            @input="autoResizeKeyword"
                            class="w-full bg-transparent border-none text-[var(--color-text-primary)] p-0 text-[14px] leading-5 placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none resize-none overflow-hidden min-h-[20px] max-h-[160px] break-words whitespace-pre-wrap"></textarea>
                    </div>
                    <p v-if="form.errors.keyword" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.keyword }}</p>
                    <p v-else class="text-[12px] leading-4 text-[var(--color-text-muted)] mt-2 ml-1">{{ t('wallet.keywordHint') }}</p>
                </div>

                <div class="pt-2">
                    <Button type="submit" variant="primary" size="lg" fullWidth :loading="form.processing" class="!rounded-full">
                        {{ form.processing ? t('btn.saving') : t('btn.update') }}
                    </Button>
                </div>
            </form>

            <!-- Danger zone: hapus dompet (perilaku tetap seperti sebelumnya) -->
            <div class="mt-5 pt-5 border-t border-[var(--color-border-subtle)]">
                <button type="button" :disabled="deleteForm.processing" @click="deleteWallet"
                    class="w-full h-12 flex items-center justify-center gap-2 rounded-full bg-[var(--color-error-container)] text-[var(--color-on-error-container)] text-[14px] leading-5 font-semibold hover:bg-[var(--color-error-container)]/80 active:scale-[0.99] transition-colors disabled:opacity-60">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                    {{ deleteForm.processing ? t('btn.deleting') : t('btn.delete') }}
                </button>
            </div>
        </div>

        <ConfirmationDialog
            :show="showDeleteConfirm"
            :title="t('wallet.deleteTitle')"
            :message="t('wallet.deleteMsg')"
            :confirm-text="t('btn.delete')"
            :cancel-text="t('common.cancel')"
            variant="danger"
            :loading="deleteForm.processing"
            @close="showDeleteConfirm = false"
            @confirm="confirmDeleteWallet"
        />
    </AuthenticatedLayout>
</template>
