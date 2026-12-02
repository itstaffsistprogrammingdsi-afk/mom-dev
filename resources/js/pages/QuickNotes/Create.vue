<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import QuickNoteComposer from '@/components/QuickNoteComposer.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Division } from '@/types';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps<{
    users: { id: number; name: string; email?: string; division_id?: number | null; job_title?: string | null; role?: string }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    responseOptions: { value: number; label: string }[];
    emptyContent: Record<string, unknown>;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.quickNotes'), href: '/quick-notes' },
    { title: t('quickNotes.index.new'), href: '/quick-notes/buat' },
]);
</script>

<template>
    <Head :title="t('quickNotes.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-[1800px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="t('quickNotes.create.title')" :description="t('quickNotes.create.description')" />

            <QuickNoteComposer
                :users="props.users"
                :divisions="props.divisions"
                :topics="props.topics"
                :response-options="props.responseOptions"
                :empty-content="props.emptyContent"
            />
        </div>
    </AppLayout>
</template>
