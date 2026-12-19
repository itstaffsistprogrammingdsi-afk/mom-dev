<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import DocumentTypeBadge from '@/components/DocumentTypeBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { meetingTypeLabels } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FilePenLine, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface Template {
    id: number;
    name: string;
    document_type: string;
    meeting_type: string;
    description: string | null;
    sections: string[] | null;
    is_active: boolean;
    meetings_count: number;
    divisions: { id: number; name: string }[];
}

const { t } = useI18n();

const props = defineProps<{
    templates: Template[];
    divisions: { id: number; name: string; branch?: { id: number; name: string } | null }[];
    documentTypes: { value: string; label: string; description: string }[];
    meetingTypes: { value: string; label: string }[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.templates.title'), href: '/admin/template' }]);

const form = useForm({
    name: '',
    document_type: 'meeting',
    meeting_type: 'weekly',
    description: '',
    is_active: true,
    division_ids: [] as number[],
});

const selectedType = computed(() => props.documentTypes.find((type) => type.value === form.document_type));

const deletingTemplate = ref<Template | null>(null);
const deleting = ref(false);

const deleteDescription = computed(() => {
    const template = deletingTemplate.value;

    if (!template) {
        return '';
    }

    return template.meetings_count > 0
        ? t('admin.templates.deleteBodyUsed', { name: template.name, n: template.meetings_count })
        : t('admin.templates.deleteBodyUnused', { name: template.name });
});

const deleteTitle = computed(() => {
    const template = deletingTemplate.value;

    return template
        ? t('admin.templates.deleteTitleNamed', { name: template.name })
        : t('admin.templates.deleteTitle');
});

watch(
    () => form.document_type,
    (type) => {
        if (type !== 'meeting') {
            form.meeting_type = 'other';
        }
    },
);

function submit() {
    form.post(route('admin.templates.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('name', 'description', 'division_ids'),
    });
}

function toggle(template: Template) {
    router.patch(route('admin.templates.toggle', template.id), {}, { preserveScroll: true });
}

function askDelete(template: Template) {
    deletingTemplate.value = template;
}

function confirmDelete() {
    const template = deletingTemplate.value;

    if (!template) {
        return;
    }

    deleting.value = true;
    router.delete(route('admin.templates.destroy', template.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deletingTemplate.value = null;
        },
    });
}

function handleDeleteOpen(open: boolean) {
    if (!open && !deleting.value) {
        deletingTemplate.value = null;
    }
}
</script>

<template>
    <Head :title="t('admin.templates.headTitle')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.templates.title')" :description="t('admin.templates.description')" />

            <Card>
                <CardHeader
                    ><CardTitle class="text-base">{{ t('admin.templates.createTitle') }}</CardTitle></CardHeader
                >
                <CardContent class="space-y-3">
                    <form class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="submit">
                        <div class="space-y-1.5">
                            <Label for="template-name">{{ t('admin.templates.name') }}</Label>
                            <Input id="template-name" v-model="form.name" required :placeholder="t('admin.templates.namePlaceholder')" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="template-document-type">{{ t('admin.templates.documentType') }}</Label>
                            <Select id="template-document-type" v-model="form.document_type">
                                <option v-for="type in props.documentTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                            </Select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="template-meeting-type">{{ t('admin.templates.meetingType') }}</Label>
                            <Select id="template-meeting-type" v-model="form.meeting_type">
                                <option v-for="type in props.meetingTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                            </Select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="template-description">{{ t('admin.templates.descriptionLabel') }}</Label>
                            <Input id="template-description" v-model="form.description" :placeholder="t('admin.templates.descriptionPlaceholder')" />
                        </div>
                        <div class="space-y-2 sm:col-span-2 xl:col-span-4">
                            <Label>{{ t('admin.templates.divisions') }}</Label>
                            <div class="flex flex-wrap gap-x-4 gap-y-2 rounded-md border border-border/70 bg-muted/20 p-3">
                                <label
                                    v-for="division in props.divisions"
                                    :key="division.id"
                                    class="flex cursor-pointer items-center gap-2 text-sm"
                                >
                                    <input
                                        v-model="form.division_ids"
                                        type="checkbox"
                                        :value="division.id"
                                        class="size-4 rounded border-input accent-primary"
                                    />
                                    <span>{{ division.name }}</span>
                                    <span v-if="division.branch" class="text-xs text-muted-foreground">· {{ division.branch.name }}</span>
                                </label>
                            </div>
                            <p class="text-xs text-muted-foreground">{{ t('admin.templates.divisionsHint') }}</p>
                            <p v-if="form.errors.division_ids" class="text-xs font-medium text-destructive-strong">{{ form.errors.division_ids }}</p>
                        </div>
                        <div class="flex items-end sm:col-span-2 xl:col-span-4">
                            <Button type="submit" :loading="form.processing">
                                <Plus class="size-4" aria-hidden="true" />
                                {{ t('admin.templates.create') }}
                            </Button>
                        </div>
                    </form>
                    <p v-if="selectedType" class="text-xs text-muted-foreground">
                        {{ selectedType.description }} {{ t('admin.templates.structureHint') }}
                    </p>
                    <p v-if="form.errors.name" class="text-xs font-medium text-destructive-strong">{{ form.errors.name }}</p>
                </CardContent>
            </Card>

            <Card class="min-w-0"
                ><CardHeader
                    ><CardTitle class="text-base">{{ t('admin.templates.listTitle') }}</CardTitle></CardHeader
                ><CardContent class="min-w-0 overflow-x-auto">
                    <div class="overflow-x-auto">
                        <table class="hidden w-full min-w-[1060px] text-sm md:table">
                            <thead class="border-b border-border/60 text-left text-xs font-medium text-subtle-foreground">
                                <tr>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colName') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colDocumentType') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colMeetingType') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colDivisions') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colStructure') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colUsage') }}</th>
                                    <th class="py-2 pr-3">{{ t('admin.templates.colStatus') }}</th>
                                    <th class="py-2">{{ t('admin.templates.colActions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr v-for="template in props.templates" :key="template.id" class="transition-colors hover:bg-muted/20">
                                    <td class="py-3 pr-3">
                                        <p class="font-medium">{{ template.name }}</p>
                                        <p class="max-w-xs text-xs text-muted-foreground">{{ template.description ?? '-' }}</p>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <DocumentTypeBadge :type="template.document_type" />
                                    </td>
                                    <td class="py-3 pr-3 text-muted-foreground">
                                        {{ meetingTypeLabels[template.meeting_type] ?? template.meeting_type }}
                                    </td>
                                    <td class="py-3 pr-3 text-xs text-muted-foreground">
                                        <span v-if="template.divisions.length">{{ template.divisions.map((division) => division.name).join(', ') }}</span>
                                        <span v-else>{{ t('admin.templates.allDivisions') }}</span>
                                    </td>
                                    <td class="py-3 pr-3 text-xs text-muted-foreground">
                                        {{ t('admin.templates.sections', { n: template.sections?.length ?? 0 }) }}
                                        <span v-if="template.sections?.length" class="block max-w-xs truncate">
                                            {{ template.sections.join(' · ') }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-3 text-xs text-muted-foreground">
                                        {{ t('admin.templates.usageCount', { n: template.meetings_count }) }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        <Badge :variant="template.is_active ? 'success' : 'neutral'">
                                            {{ template.is_active ? t('admin.templates.active') : t('admin.templates.inactive') }}
                                        </Badge>
                                    </td>
                                    <td class="py-3">
                                        <div class="flex items-center gap-1">
                                            <Button size="sm" variant="outline" as-child>
                                                <Link :href="route('admin.templates.edit', template.id)">
                                                    <FilePenLine class="size-4" />
                                                    {{ t('admin.templates.editContent') }}
                                                </Link>
                                            </Button>
                                            <Button size="sm" variant="ghost" @click="toggle(template)">
                                                {{ template.is_active ? t('admin.templates.deactivate') : t('admin.templates.activate') }}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                class="text-destructive-strong hover:bg-destructive-soft hover:text-destructive-strong"
                                                :aria-label="t('admin.templates.deleteAria', { name: template.name })"
                                                @click="askDelete(template)"
                                            >
                                                <Trash2 class="size-4" aria-hidden="true" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="divide-y divide-border md:hidden">
                        <div v-for="template in props.templates" :key="template.id" class="space-y-3 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ template.name }}</p>
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ template.description ?? '-' }}</p>
                                </div>
                                <Badge :variant="template.is_active ? 'success' : 'neutral'" class="shrink-0">
                                    {{ template.is_active ? t('admin.templates.active') : t('admin.templates.inactive') }}
                                </Badge>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <DocumentTypeBadge :type="template.document_type" />
                                <span>{{ meetingTypeLabels[template.meeting_type] ?? template.meeting_type }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ t('admin.templates.sections', { n: template.sections?.length ?? 0 }) }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ t('admin.templates.usageCount', { n: template.meetings_count }) }}</span>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                {{ template.divisions.length ? template.divisions.map((division) => division.name).join(', ') : t('admin.templates.allDivisions') }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <Button size="sm" variant="outline" as-child>
                                    <Link :href="route('admin.templates.edit', template.id)">
                                        <FilePenLine class="size-4" />
                                        {{ t('admin.templates.editContent') }}
                                    </Link>
                                </Button>
                                <Button size="sm" variant="ghost" @click="toggle(template)">
                                    {{ template.is_active ? t('admin.templates.deactivate') : t('admin.templates.activate') }}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive-strong hover:bg-destructive-soft hover:text-destructive-strong"
                                    @click="askDelete(template)"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                    {{ t('common.delete') }}
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <ConfirmDialog
            :open="Boolean(deletingTemplate)"
            :title="deleteTitle"
            :description="deleteDescription"
            :confirm-label="t('admin.templates.deleteConfirm')"
            :cancel-label="t('common.cancel')"
            variant="danger"
            :loading="deleting"
            @update:open="handleDeleteOpen"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
