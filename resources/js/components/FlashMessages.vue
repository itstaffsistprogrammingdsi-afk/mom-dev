<script setup lang="ts">
import ToastViewport from '@/components/ui/toast/ToastViewport.vue';
import { useToast } from '@/composables/useToast';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const page = usePage<SharedData>();
const toast = useToast();

const success = computed(() => page.props.flash?.success);
const error = computed(() => page.props.flash?.error);

watch(
    [success, error],
    ([successMessage, errorMessage]) => {
        if (successMessage) {
            toast.success(t('common.success'), successMessage);
        }

        if (errorMessage) {
            toast.error(t('common.errorTitle'), errorMessage);
        }
    },
    { immediate: true },
);
</script>

<template>
    <ToastViewport />
</template>
