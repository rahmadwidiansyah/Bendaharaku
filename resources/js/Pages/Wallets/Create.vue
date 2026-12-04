<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import IconPicker from '@/Components/IconPicker.vue';
import FormLabel from '@/Components/FormLabel.vue';
import Button from '@/Components/Button.vue';
import { computed, ref, nextTick, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const form = useForm({
    name: '',
    balance: '0',
    icon: 'wallet',
    icon_file: null,
    keyword: '',
    group_type: 'Liquid',
});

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

const submit = () => {
    form.post(route('wallets.store'));
};

const setGroup = (group) => {
    form.group_type = group;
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
</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="t('wallet.titleCreate')" />
        <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full max-w-xl mx-auto relative">

            <header class="hidden lg:block mb-6">
                <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ t('wallet.titleCreate') }}</h1>
            </header>

            <!-- Segmented: Liquid / Asset -->
            <div class="grid grid-cols-2 gap-1 p-1 h-11 mb-5 rounded-full bg-[var(--color-surface-container)]" role="tablist" :aria-label="t('wallet.groupType')">
                <button type="button" role="tab" :aria-selected="form.group_type === 'Liquid'" @click="setGroup('Liquid')"
                    :class="form.group_type === 'Liquid'
                        ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm'
                        : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
                    class="w-full h-full rounded-full text-[14px] leading-5 font-semibold transition-colors">
                    {{ t('wallet.groupShort.liquid') }}
                </button>
                <button type="button" role="tab" :aria-selected="form.group_type === 'Asset'" @click="setGroup('Asset')"
                    :class="form.group_type === 'Asset'
                        ? 'bg-[var(--color-surface-raised)] text-[var(--color-text-primary)] shadow-sm'
                        : 'text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
                    class="w-full h-full rounded-full text-[14px] leading-5 font-semibold transition-colors">
                    {{ t('wallet.groupShort.asset') }}
                </button>
            </div>

            <form @submit.prevent="submit" class="space-y-5">

                <div>
                    <FormLabel for="wallet-balance" required>{{ t('wallet.balance') }}</FormLabel>
                    <div class="h-[var(--size-field)] bg-[var(--color-surface-raised)] border rounded-[12px] px-4 flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                        :class="form.errors.balance ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                        <span class="text-[15px] leading-6 font-semibold text-[var(--color-text-muted)] mr-3">Rp</span>
                        <input id="wallet-balance" type="text" inputmode="numeric" required :placeholder="t('wallet.balancePlaceholder')" v-model="displayAmount"
                            class="w-full bg-transparent border-none text-[var(--color-text-primary)] tnum p-0 text-[18px] leading-7 font-semibold placeholder:font-normal placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none">
                    </div>
                    <p v-if="form.errors.balance" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.balance }}</p>
                </div>

                <div class="flex gap-3 items-end">
                    <div class="flex-none">
                        <IconPicker v-model="form.icon" @file-selected="(file) => form.icon_file = file" />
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
                        {{ form.processing ? t('btn.saving') : t('btn.save') }}
                    </Button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
