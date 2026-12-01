<script setup lang="ts">
import EditorSkeleton from '@/components/editor/EditorSkeleton.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { ArrowLeft } from 'lucide-vue-next';
import { computed, defineAsyncComponent } from 'vue';
import { useI18n } from 'vue-i18n';

const MeetingEditor = defineAsyncComponent({
    loader: () => import('@/components/MeetingEditor.vue'),
    loadingComponent: EditorSkeleton,
    delay: 120,
});

interface Template {
    id: number;
    name: string;
    document_type: string;
    meeting_type: string;
    description: string | null;
    is_active: boolean;
    content?: JSONContent | null;
}

const { t } = useI18n();

const props = defineProps<{
    template: Template;
    defaultContent: JSONContent;
    documentTypes: { value: string; label: string; description: string }[];
    meetingTypes: { value: string; label: string }[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('admin.templates.title'), href: '/admin/template' },
    { title: props.template.name, href: `/admin/template/${props.template.id}/sunting` },
]);

const form = useForm({
    name: props.template.name,
    document_type: props.template.document_type,
    meeting_type: props.template.meeting_type,
    description: props.template.description ?? '',
    is_active: props.template.is_active,
    content: props.template.content ?? props.defaultContent,
});

const selectedType = computed(() => props.documentTypes.find((type) => type.value === form.document_type));

function submit() {
    form.patch(route('admin.templates.update', props.template.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('admin.templates.editTitle', { name: props.template.name })" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-col gap-section p-page lg:p-page-lg" @submit.prevent="submit">
            <PageHeader :title="t('admin.templates.editTitle', { name: props.template.name })" :description="t('admin.templates.editDescription')">
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="route('admin.templates.index')">
                            <ArrowLeft class="size-4" />
                            {{ t('admin.templates.back') }}
                        </Link>
                    </Button>
                    <Button type="submit" :loading="form.processing">{{ t('admin.templates.save') }}</Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 lg:grid-cols-4">
                <div class="space-y-4 lg:col-span-3">
                    <div class="space-y-1.5">
                        <Label for="template-name">{{ t('admin.templates.name') }}</Label>
                        <Input id="template-name" v-model="form.name" required />
                        <p v-if="form.errors.name" class="text-xs font-medium text-destructive-strong">{{ form.errors.name }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>{{ t('admin.templates.content') }}</Label>
                        <MeetingEditor v-model="form.content" :show-tag-picker="false" />
                        <p class="text-xs text-muted-foreground">
                            {{ t('admin.templates.contentHint') }}
                        </p>
                    </div>
                </div>

                <div class="space-y-4">
                    <Card>
                        <CardHeader
                            ><CardTitle class="text-base">{{ t('admin.templates.settings') }}</CardTitle></CardHeader
                        >
                        <CardContent class="space-y-3">
                            <div class="space-y-1.5">
                                <Label for="document-type">{{ t('admin.templates.documentType') }}</Label>
                                <Select id="document-type" v-model="form.document_type">
                                    <option v-for="type in props.documentTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                </Select>
                                <p v-if="selectedType" class="text-xs text-muted-foreground">{{ selectedType.description }}</p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="meeting-type">{{ t('admin.templates.meetingType') }}</Label>
                                <Select id="meeting-type" v-model="form.meeting_type">
                                    <option v-for="type in props.meetingTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                </Select>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="description">{{ t('admin.templates.descriptionLabel') }}</Label>
                                <Textarea id="description" v-model="form.description" rows="3" />
                            </div>

                            <label class="flex cursor-pointer items-center gap-2 text-sm">
                                <input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input accent-primary" />
                                {{ t('admin.templates.activeHint') }}
                            </label>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader
                            ><CardTitle class="text-base">{{ t('admin.templates.tipsTitle') }}</CardTitle></CardHeader
                        >
                        <CardContent class="space-y-2 text-xs text-muted-foreground">
                            <p>{{ t('admin.templates.tipsMeeting') }}</p>
                            <p>{{ t('admin.templates.tipsProposal') }}</p>
                            <p>{{ t('admin.templates.tipsReport') }}</p>
                            <p>{{ t('admin.templates.tipsBrochure') }}</p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
