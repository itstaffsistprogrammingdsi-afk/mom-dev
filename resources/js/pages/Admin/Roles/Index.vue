<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { roleLabels } from '@/lib/labels';
import { type BreadcrumbItem, type PermissionOption, type RoleDefinition, type RoleOption } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Minus, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const props = defineProps<{
    roles: RoleDefinition[];
    permissions: PermissionOption[];
    canManage: boolean;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.roles.title'), href: '/admin/peran' }]);
const dialogOpen = ref(false);
const editing = ref<RoleDefinition | null>(null);
const form = useForm({
    name: '',
    description: '',
    base_role: 'reader',
    permissions: [] as string[],
});

const groupedPermissions = computed(() => {
    const groups = new Map<string, PermissionOption[]>();
    props.permissions.forEach((permission) => groups.set(permission.group, [...(groups.get(permission.group) ?? []), permission]));
    return [...groups.entries()];
});

const baseRoles = computed<RoleOption[]>(() =>
    props.roles.filter((role) => role.is_system && role.base_role !== 'super_admin'),
);

function hasPermission(role: RoleDefinition, permission: PermissionOption): boolean {
    return permission.baseline || role.base_role === 'super_admin' || role.permissions.includes(permission.value);
}

function openCreate() {
    editing.value = null;
    form.reset();
    form.base_role = 'reader';
    form.permissions = props.permissions.filter((permission) => permission.baseline).map((permission) => permission.value);
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(role: RoleDefinition) {
    if (!props.canManage || (role.is_system && role.base_role === 'super_admin')) return;
    editing.value = role;
    form.name = role.name;
    form.description = role.description ?? '';
    form.base_role = role.base_role;
    form.permissions = [...role.permissions];
    form.clearErrors();
    dialogOpen.value = true;
}

function togglePermission(value: string) {
    form.permissions = form.permissions.includes(value)
        ? form.permissions.filter((permission) => permission !== value)
        : [...form.permissions, value];
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (dialogOpen.value = false) };
    if (editing.value) {
        form.patch(route('admin.roles.update', editing.value.id), options);
    } else {
        form.post(route('admin.roles.store'), options);
    }
}

function deleteRole(role: RoleDefinition) {
    if (!props.canManage || role.is_system || role.users_count > 0) return;
    if (confirm(t('admin.roles.deleteConfirm', { name: role.name }))) {
        router.delete(route('admin.roles.destroy', role.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('admin.roles.headTitle')" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.roles.title')" :description="t('admin.roles.description')">
                <Button v-if="props.canManage" @click="openCreate">
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('admin.roles.create') }}
                </Button>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card v-for="role in props.roles" :key="role.id">
                    <CardHeader class="flex-row items-start justify-between gap-2 pb-2">
                        <CardTitle class="text-base">{{ roleLabels[role.base_role] ?? role.name }}</CardTitle>
                        <div v-if="props.canManage && !(role.is_system && role.base_role === 'super_admin')" class="flex gap-1">
                            <Button size="sm" variant="ghost" :title="t('common.edit')" @click="openEdit(role)"><Pencil class="size-4" /></Button>
                            <Button v-if="!role.is_system && role.users_count === 0" size="sm" variant="ghost" class="text-destructive-strong" :title="t('common.delete')" @click="deleteRole(role)"><Trash2 class="size-4" /></Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <p class="text-sm text-muted-foreground">{{ role.description || t('admin.roles.noDescription') }}</p>
                        <p class="mt-2 text-xs text-muted-foreground">{{ role.users_count }} {{ t('admin.roles.users') }}</p>
                    </CardContent>
                </Card>
            </div>

            <Card class="min-w-0">
                <CardHeader><CardTitle class="text-base">{{ t('admin.roles.matrixTitle') }}</CardTitle></CardHeader>
                <CardContent>
                    <div class="min-w-0 overflow-x-auto">
                        <table class="w-full min-w-[1000px] text-sm">
                            <thead class="border-b border-border/60 text-left text-xs font-medium text-subtle-foreground">
                                <tr>
                                    <th class="py-3 pr-4">{{ t('admin.roles.capability') }}</th>
                                    <th v-for="role in props.roles" :key="role.id" class="px-3 py-3 text-center">{{ roleLabels[role.base_role] ?? role.name }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <template v-for="[group, permissions] in groupedPermissions" :key="group">
                                    <tr><th colspan="99" class="bg-muted/40 py-2 text-left text-xs font-semibold">{{ group }}</th></tr>
                                    <tr v-for="permission in permissions" :key="permission.value">
                                        <td class="py-3 pr-4">{{ permission.label }}</td>
                                        <td v-for="role in props.roles" :key="role.id" class="px-3 py-3 text-center">
                                            <span class="inline-flex size-6 items-center justify-center rounded-full" :class="hasPermission(role, permission) ? 'bg-success-soft text-success-strong' : 'bg-muted text-muted-foreground'">
                                                <Check v-if="hasPermission(role, permission)" class="size-4" /><Minus v-else class="size-4" />
                                            </span>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-4 text-xs text-muted-foreground">{{ t('admin.roles.note1') }}</p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>

    <Dialog v-model:open="dialogOpen">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>{{ editing ? t('admin.roles.edit') : t('admin.roles.create') }}</DialogTitle>
                <DialogDescription>{{ t('admin.roles.dialogDescription') }}</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5"><Label for="role-name">{{ t('admin.roles.name') }}</Label><Input id="role-name" v-model="form.name" /><InputError :message="form.errors.name" /></div>
                <div class="space-y-1.5"><Label for="role-description">{{ t('admin.roles.descriptionField') }}</Label><Input id="role-description" v-model="form.description" /><InputError :message="form.errors.description" /></div>
                <div class="space-y-1.5">
                    <Label for="role-base">{{ t('admin.roles.baseRole') }}</Label>
                    <Select id="role-base" v-model="form.base_role" :disabled="!!editing">
                        <option v-for="role in baseRoles" :key="role.id" :value="role.base_role">{{ roleLabels[role.base_role] ?? role.name }}</option>
                    </Select>
                    <InputError :message="form.errors.base_role" />
                </div>
                <div class="space-y-2">
                    <Label>{{ t('admin.roles.permissions') }}</Label>
                    <div v-for="[group, permissions] in groupedPermissions" :key="group" class="space-y-2 rounded-md border p-3">
                        <p class="text-sm font-medium">{{ group }}</p>
                        <label v-for="permission in permissions" :key="permission.value" class="flex items-center gap-2 text-sm">
                            <Checkbox :model-value="permission.baseline || form.permissions.includes(permission.value)" :disabled="permission.baseline" @update:model-value="togglePermission(permission.value)" />
                            {{ permission.label }}
                        </label>
                    </div>
                    <InputError :message="form.errors.permissions" />
                </div>
                <DialogFooter><Button type="button" variant="outline" @click="dialogOpen = false">{{ t('admin.roles.cancel') }}</Button><Button type="submit" :loading="form.processing">{{ t('admin.roles.save') }}</Button></DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
