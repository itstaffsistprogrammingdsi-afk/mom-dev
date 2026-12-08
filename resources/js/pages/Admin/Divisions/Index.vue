<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface DivisionRow {
    id: number;
    name: string;
    description: string | null;
    branch_id: number;
    users_count: number;
    meetings_count: number;
    head?: { id: number; name: string } | null;
    branch?: { id: number; name: string; code: string | null } | null;
}

const { t } = useI18n();

const props = defineProps<{
    divisions: DivisionRow[];
    branches: { id: number; name: string; code: string | null; is_active: boolean }[];
    users: { id: number; name: string; branch_id: number | null }[];
    canManage: boolean;
    filters: { branch?: string | null };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.divisions.title'), href: '/admin/divisi' }]);

const editingId = ref<number | null>(null);
const form = useForm({
    branch_id: '',
    name: '',
    description: '',
    head_id: '',
});

const filteredUsers = computed(() => props.users.filter((user) => String(user.branch_id ?? '') === String(form.branch_id)));

function submit() {
    if (editingId.value) {
        form.patch(route('admin.divisions.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        });

        return;
    }

    form.post(route('admin.divisions.store'), {
        preserveScroll: true,
        onSuccess: () => resetForm(),
    });
}

function edit(division: DivisionRow) {
    editingId.value = division.id;
    form.branch_id = String(division.branch_id);
    form.name = division.name;
    form.description = division.description ?? '';
    form.head_id = division.head ? String(division.head.id) : '';
}

function resetForm() {
    editingId.value = null;
    form.reset();
}

function destroy(division: DivisionRow) {
    if (!confirm(t('admin.divisions.deleteConfirm', { name: division.name }))) {
        return;
    }

    router.delete(route('admin.divisions.destroy', division.id), { preserveScroll: true });
}

function filterBranch(event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    router.get(route('admin.divisions.index'), value ? { branch: value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <Head :title="t('admin.divisions.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.divisions.title')" :description="t('admin.divisions.description')" />

            <div class="grid gap-4 lg:grid-cols-3">
                <Card v-if="props.canManage" class="h-fit">
                    <CardHeader>
                        <CardTitle class="text-base">{{ editingId ? t('admin.divisions.editTitle') : t('admin.divisions.createTitle') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="submit">
                            <div class="space-y-1">
                                <Label for="division-branch">{{ t('admin.divisions.branch') }}</Label>
                                <Select id="division-branch" v-model="form.branch_id">
                                    <option value="">{{ t('admin.divisions.noBranch') }}</option>
                                    <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">
                                        {{ branch.name }}
                                    </option>
                                </Select>
                                <p v-if="form.errors.branch_id" class="text-xs font-medium text-destructive-strong">{{ form.errors.branch_id }}</p>
                            </div>
                            <div class="space-y-1">
                                <Label for="division-name">{{ t('admin.divisions.name') }}</Label>
                                <Input id="division-name" v-model="form.name" :placeholder="t('admin.divisions.namePlaceholder')" />
                                <p v-if="form.errors.name" class="text-xs font-medium text-destructive-strong">{{ form.errors.name }}</p>
                            </div>
                            <div class="space-y-1">
                                <Label for="division-description">{{ t('admin.divisions.descriptionLabel') }}</Label>
                                <Textarea id="division-description" v-model="form.description" rows="2" />
                            </div>
                            <div class="space-y-1">
                                <Label for="division-head">{{ t('admin.divisions.head') }}</Label>
                                <Select id="division-head" v-model="form.head_id">
                                    <option value="">{{ t('admin.divisions.noHead') }}</option>
                                    <option v-for="user in filteredUsers" :key="user.id" :value="String(user.id)">{{ user.name }}</option>
                                </Select>
                                <p class="text-[11px] text-subtle-foreground">{{ t('admin.divisions.headHint') }}</p>
                                <p v-if="form.errors.head_id" class="text-xs font-medium text-destructive-strong">{{ form.errors.head_id }}</p>
                            </div>
                            <div class="flex gap-2">
                                <Button type="submit" class="flex-1" :loading="form.processing">
                                    <Plus v-if="!editingId" class="size-4" aria-hidden="true" />
                                    <Pencil v-else class="size-4" aria-hidden="true" />
                                    {{ editingId ? t('common.save') : t('admin.divisions.save') }}
                                </Button>
                                <Button v-if="editingId" type="button" variant="outline" @click="resetForm">{{ t('common.cancel') }}</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card class="min-w-0 lg:col-span-2">
                    <CardHeader class="flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle class="text-base">{{ t('admin.divisions.title') }}</CardTitle>
                        <Select :model-value="props.filters.branch ?? ''" class="h-9 w-44 text-xs" :aria-label="t('admin.divisions.branch')" @change="filterBranch">
                            <option value="">{{ t('common.all') }}</option>
                            <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">{{ branch.name }}</option>
                        </Select>
                    </CardHeader>
                    <CardContent class="min-w-0 overflow-x-auto p-0">
                        <table class="hidden w-full min-w-[680px] text-sm md:table">
                            <thead class="border-b border-border/60 text-left">
                                <tr class="text-xs font-medium text-subtle-foreground">
                                    <th class="p-3">{{ t('admin.divisions.colDivision') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colBranch') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colHead') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colMembers') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colMinutes') }}</th>
                                    <th v-if="props.canManage" class="p-3 text-right">{{ t('common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr v-for="division in props.divisions" :key="division.id" class="transition-colors hover:bg-muted/20">
                                    <td class="p-3">
                                        <p class="font-medium">{{ division.name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ division.description || '-' }}</p>
                                    </td>
                                    <td class="p-3">{{ division.branch?.name ?? '-' }}</td>
                                    <td class="p-3">{{ division.head?.name ?? '-' }}</td>
                                    <td class="p-3">{{ division.users_count }}</td>
                                    <td class="p-3">{{ division.meetings_count }}</td>
                                    <td v-if="props.canManage" class="p-3">
                                        <div class="flex justify-end gap-2">
                                            <Button size="sm" variant="ghost" @click="edit(division)">
                                                <Pencil class="size-4" aria-hidden="true" />
                                                <span class="sr-only">{{ t('common.edit') }}</span>
                                            </Button>
                                            <Button size="sm" variant="ghost" @click="destroy(division)">
                                                <Trash2 class="size-4" aria-hidden="true" />
                                                <span class="sr-only">{{ t('common.delete') }}</span>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="divide-y divide-border md:hidden">
                            <div v-for="division in props.divisions" :key="division.id" class="space-y-2 p-4">
                                <div>
                                    <p class="font-medium">{{ division.name }}</p>
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ division.branch?.name ?? '-' }}</p>
                                </div>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.divisions.colHead') }}</p>
                                        <p class="mt-0.5 font-medium">{{ division.head?.name ?? '-' }}</p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.divisions.colMembers') }}</p>
                                        <p class="mt-0.5 font-medium">{{ division.users_count }}</p>
                                    </div>
                                </div>
                                <div v-if="props.canManage" class="flex gap-2">
                                    <Button size="sm" variant="outline" @click="edit(division)">{{ t('common.edit') }}</Button>
                                    <Button size="sm" variant="outline" @click="destroy(division)">{{ t('common.delete') }}</Button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
