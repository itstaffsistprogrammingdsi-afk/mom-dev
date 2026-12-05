<script setup lang="ts">
import { useI18n } from 'vue-i18n';

interface Props {
    class?: string;
}

defineProps<Props>();

const { t } = useI18n();
</script>

<template>
    <div class="grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none tracking-tight">{{ t('app.name') }}</span>
        <span class="truncate text-[11px] text-subtle-foreground">{{ t('app.tagline') }}</span>
    </div>
</template>
