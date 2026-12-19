<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface BranchRow {
    id: number;
    name: string;
    code: string | null;
    address: string | null;
    is_active: boolean;
    divisions_count: number;
    users_count: number;
    head?: { id: number; name: string } | null;
}

const { t } = useI18n();

const props = defineProps<{
    branches: BranchRow[];
    heads: { id: number; name: string; branch_id: number | null }[];
    canManage: boolean;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.branches.title'), href: '/admin/cabang' }]);

const editingId = ref<number | null>(null);
const form = useForm({
    name: '',
    code: '',
    head_id: '',
    address: '',
    is_active: true,
});

function submit() {
    if (editingId.value) {
        form.patch(route('admin.branches.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        });

        return;
    }

    form.post(route('admin.branches.store'), {
        preserveScroll: true,
        onSuccess: () => resetForm(),
    });
}

function edit(branch: BranchRow) {
    editingId.value = branch.id;
    form.name = branch.name;
    form.code = branch.code ?? '';
    form.head_id = branch.head ? String(branch.head.id) : '';
    form.address = branch.address ?? '';
    form.is_active = branch.is_active;
}

function resetForm() {
    editingId.value = null;
    form.reset();
}

function destroy(branch: BranchRow) {
    if (!confirm(t('admin.branches.deleteConfirm', { name: branch.name }))) {
        return;
    }

    router.delete(route('admin.branches.destroy', branch.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('admin.branches.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.branches.title')" :description="t('admin.branches.description')" />

            <div class="grid gap-4 lg:grid-cols-3">
                <Card v-if="props.canManage" class="h-fit">
                    <CardHeader>
                        <CardTitle class="text-base">{{ editingId ? t('admin.branches.editTitle') : t('admin.branches.createTitle') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="submit">
                            <div class="space-y-1">
                                <Label for="branch-name">{{ t('admin.branches.name') }}</Label>
                                <Input id="branch-name" v-model="form.name" :placeholder="t('admin.branches.namePlaceholder')" />
                                <p v-if="form.errors.name" class="text-xs font-medium text-destructive-strong">{{ form.errors.name }}</p>
                            </div>
                            <div class="space-y-1">
                                <Label for="branch-code">{{ t('admin.branches.code') }}</Label>
                                <Input id="branch-code" v-model="form.code" :placeholder="t('admin.branches.codePlaceholder')" />
                                <p v-if="form.errors.code" class="text-xs font-medium text-destructive-strong">{{ form.errors.code }}</p>
                            </div>
                            <div class="space-y-1">
                                <Label for="branch-head">{{ t('admin.branches.head') }}</Label>
                                <Select id="branch-head" v-model="form.head_id">
                                    <option value="">{{ t('admin.branches.noHead') }}</option>
                                    <option v-for="head in props.heads" :key="head.id" :value="String(head.id)">{{ head.name }}</option>
                                </Select>
                                <p class="text-[11px] text-subtle-foreground">{{ t('admin.branches.headHint') }}</p>
                                <p v-if="form.errors.head_id" class="text-xs font-medium text-destructive-strong">{{ form.errors.head_id }}</p>
                            </div>
                            <div class="space-y-1">
                                <Label for="branch-address">{{ t('admin.branches.address') }}</Label>
                                <Textarea id="branch-address" v-model="form.address" rows="2" />
                            </div>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input accent-primary" />
                                {{ t('admin.branches.active') }}
                            </label>
                            <div class="flex gap-2">
                                <Button type="submit" class="flex-1" :loading="form.processing">
                                    <Plus v-if="!editingId" class="size-4" aria-hidden="true" />
                                    <Pencil v-else class="size-4" aria-hidden="true" />
                                    {{ editingId ? t('common.save') : t('admin.branches.save') }}
                                </Button>
                                <Button v-if="editingId" type="button" variant="outline" @click="resetForm">{{ t('common.cancel') }}</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card class="min-w-0 lg:col-span-2">
                    <CardContent class="min-w-0 overflow-x-auto p-0">
                        <table class="hidden w-full min-w-[680px] text-sm md:table">
                            <thead class="border-b border-border/60 text-left">
                                <tr class="text-xs font-medium text-subtle-foreground">
                                    <th class="p-3">{{ t('admin.branches.colBranch') }}</th>
                                    <th class="p-3">{{ t('admin.branches.colHead') }}</th>
                                    <th class="p-3">{{ t('admin.branches.colDivisions') }}</th>
                                    <th class="p-3">{{ t('admin.branches.colUsers') }}</th>
                                    <th class="p-3">{{ t('admin.branches.colStatus') }}</th>
                                    <th v-if="props.canManage" class="p-3 text-right">{{ t('common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr v-for="branch in props.branches" :key="branch.id" class="transition-colors hover:bg-muted/20">
                                    <td class="p-3">
                                        <p class="font-medium">{{ branch.name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ branch.code || '—' }}</p>
                                    </td>
                                    <td class="p-3 text-sm text-muted-foreground">{{ branch.head?.name ?? '—' }}</td>
                                    <td class="p-3">{{ branch.divisions_count }}</td>
                                    <td class="p-3">{{ branch.users_count }}</td>
                                    <td class="p-3">
                                        <Badge variant="outline">{{ branch.is_active ? t('common.active') : t('common.inactive') }}</Badge>
                                    </td>
                                    <td v-if="props.canManage" class="p-3">
                                        <div class="flex justify-end gap-2">
                                            <Button size="sm" variant="ghost" @click="edit(branch)">
                                                <Pencil class="size-4" aria-hidden="true" />
                                                <span class="sr-only">{{ t('common.edit') }}</span>
                                            </Button>
                                            <Button size="sm" variant="ghost" @click="destroy(branch)">
                                                <Trash2 class="size-4" aria-hidden="true" />
                                                <span class="sr-only">{{ t('common.delete') }}</span>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="divide-y divide-border md:hidden">
                            <div v-for="branch in props.branches" :key="branch.id" class="space-y-2 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-medium">{{ branch.name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ branch.code || '—' }}</p>
                                    </div>
                                    <Badge variant="outline">{{ branch.is_active ? t('common.active') : t('common.inactive') }}</Badge>
                                </div>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.branches.colHead') }}</p>
                                        <p class="mt-0.5 font-medium">{{ branch.head?.name ?? '—' }}</p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.branches.colDivisions') }}</p>
                                        <p class="mt-0.5 font-medium">{{ branch.divisions_count }}</p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.branches.colUsers') }}</p>
                                        <p class="mt-0.5 font-medium">{{ branch.users_count }}</p>
                                    </div>
                                </div>
                                <div v-if="props.canManage" class="flex gap-2">
                                    <Button size="sm" variant="outline" @click="edit(branch)">{{ t('common.edit') }}</Button>
                                    <Button size="sm" variant="outline" @click="destroy(branch)">{{ t('common.delete') }}</Button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
