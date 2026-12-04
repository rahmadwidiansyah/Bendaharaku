<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IconPicker from '@/Components/IconPicker.vue';
import FormLabel from '@/Components/FormLabel.vue';
import Button from '@/Components/Button.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { ref, nextTick, onMounted } from 'vue';

const { t } = useI18n();

const props = defineProps({
    types: Array,
    defaultType: String,
});

const form = useForm({
    category_name: '',
    type_id: props.types.find(t => t.name === props.defaultType)?.id || props.types.find(t => t.name === 'Expense')?.id || '',
    icon: 'folder',
    icon_file: null,
    keyword: '',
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

const handleFileSelected = (file) => {
    form.icon_file = file;
    form.icon = '';
};

const submit = () => {
    form.post(route('categories.store'));
};
</script>

<template>
    <AuthenticatedLayout :fullWidth="true">

        <Head :title="t('category.titleCreate')" />

        <div class="px-4 pt-4 pb-6 sm:px-6 lg:px-8 w-full max-w-xl mx-auto relative">

            <header class="hidden lg:block mb-6">
                <h1 class="text-[24px] leading-8 font-bold text-[var(--color-text-primary)] tracking-tight">{{ t('category.titleCreate') }}</h1>
            </header>

            <form @submit.prevent="submit" class="space-y-5">

                <div class="flex gap-3 items-end">
                    <div class="flex-none">
                        <IconPicker v-model="form.icon" @file-selected="handleFileSelected" defaultIcon="folder" />
                    </div>

                    <div class="flex-1 min-w-0">
                        <FormLabel for="category-name" required>{{ t('category.name') }}</FormLabel>
                        <div class="h-[var(--size-field)] bg-[var(--color-surface-raised)] border rounded-[12px] px-4 flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                            :class="form.errors.category_name ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                            <input id="category-name" type="text" v-model="form.category_name" required
                                :placeholder="t('category.namePlaceholder')"
                                class="w-full bg-transparent border-none text-[var(--color-text-primary)] p-0 text-[15px] leading-6 placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none">
                        </div>
                        <p v-if="form.errors.category_name" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.category_name }}</p>
                    </div>
                </div>

                <div>
                    <FormLabel>{{ t('category.type') }}</FormLabel>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="type in types"
                            :key="type.id"
                            type="button"
                            @click="form.type_id = type.id"
                            :aria-pressed="form.type_id === type.id"
                            class="inline-flex items-center gap-1.5 h-11 px-4 rounded-full text-[14px] leading-5 font-semibold transition-colors"
                            :class="form.type_id === type.id
                                ? 'bg-[var(--color-primary)] text-[var(--color-on-primary)]'
                                : 'bg-[var(--color-surface-container)] text-[var(--color-on-surface-variant)] hover:text-[var(--color-text-primary)]'"
                        >
                            <svg v-if="type.name === 'Income'" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 5v14m0 0l-7-7m7 7l7-7" />
                            </svg>
                            <svg v-else class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 19V5m0 0l-7 7m7-7l7 7" />
                            </svg>
                            {{ type.name === 'Income' ? t('types.income') : (type.name === 'Expense' ? t('types.expense') : type.name) }}
                        </button>
                    </div>
                    <p v-if="form.errors.type_id" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.type_id }}</p>
                </div>

                <div>
                    <FormLabel for="category-keyword">{{ t('category.keyword') }}</FormLabel>
                    <div class="bg-[var(--color-surface-raised)] border rounded-[12px] px-4 py-3 min-h-[64px] flex items-center transition-colors focus-within:border-[var(--color-primary)] focus-within:ring-2 focus-within:ring-[var(--color-primary)]/25"
                        :class="form.errors.keyword ? 'border-[var(--color-error)]' : 'border-[var(--color-outline-variant)]'">
                        <textarea id="category-keyword" ref="keywordRef" v-model="form.keyword" :placeholder="t('category.keywordHint')" rows="1"
                            @input="autoResizeKeyword"
                            class="w-full bg-transparent border-none text-[var(--color-text-primary)] p-0 text-[14px] leading-5 placeholder:text-[var(--color-text-muted)] focus:ring-0 focus:outline-none resize-none overflow-hidden min-h-[20px] max-h-[160px] break-words whitespace-pre-wrap"></textarea>
                    </div>
                    <p v-if="form.errors.keyword" class="text-[12px] leading-4 text-[var(--color-error)] mt-1.5 ml-1 font-medium">{{ form.errors.keyword }}</p>
                    <p v-else class="text-[12px] leading-4 text-[var(--color-text-muted)] mt-2 ml-1">{{ t('category.keywordHint') }}</p>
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
