<script setup lang="ts">
import { setLocale, supportedLocales, type Locale } from '@/i18n';
import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { Languages } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage<SharedData>();
const { t, locale } = useI18n();

const activeLocale = computed(() => locale.value as Locale);

async function changeLocale(value: Locale) {
    await setLocale(value);

    if (page.props.auth?.user) {
        router.put(
            route('interface-preferences.update'),
            { locale: value },
            { preserveScroll: true, preserveState: false, onSuccess: () => window.location.reload() },
        );

        return;
    }

    window.location.reload();
}

function onLocaleChange(event: Event) {
    void changeLocale((event.target as HTMLSelectElement).value as Locale);
}
</script>

<template>
    <div class="relative inline-flex rounded-md focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2">
        <button
            type="button"
            tabindex="-1"
            aria-hidden="true"
            :title="t('language.change')"
            class="pointer-events-none inline-flex size-9 items-center justify-center rounded-md text-foreground"
        >
            <Languages class="size-4" />
        </button>
        <select
            :value="activeLocale"
            :aria-label="t('language.change')"
            :title="t('language.change')"
            class="absolute inset-0 cursor-pointer opacity-0"
            @change="onLocaleChange"
        >
            <option v-for="option in supportedLocales" :key="option" :value="option">{{ t(`language.${option}`) }}</option>
        </select>
    </div>
</template>
