<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Monitor, Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { appearance, updateAppearance } = useAppearance();
const { t } = useI18n();

const options = computed(() => [
    { value: 'light' as const, label: t('theme.light'), Icon: Sun },
    { value: 'dark' as const, label: t('theme.dark'), Icon: Moon },
    { value: 'system' as const, label: t('theme.system'), Icon: Monitor },
]);

const current = computed(() => options.value.find((option) => option.value === appearance.value) ?? options.value[2]);

function changeTheme(event: Event) {
    updateAppearance((event.target as HTMLSelectElement).value as 'light' | 'dark' | 'system');
}
</script>

<template>
    <div class="relative inline-flex rounded-md focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2">
        <button
            type="button"
            tabindex="-1"
            aria-hidden="true"
            :title="`${t('theme.change')}: ${current.label}`"
            class="pointer-events-none inline-flex size-9 items-center justify-center rounded-md text-foreground"
        >
            <component :is="current.Icon" class="size-4" />
        </button>
        <select
            :value="appearance"
            :aria-label="t('theme.change')"
            :title="`${t('theme.change')}: ${current.label}`"
            class="absolute inset-0 cursor-pointer opacity-0"
            @change="changeTheme"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
    </div>
</template>
