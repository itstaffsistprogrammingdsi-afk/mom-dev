<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MapPin, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface LocationRow {
    id: number;
    name: string;
    slug: string;
    code: string | null;
    type: string;
    address: string | null;
    city: string | null;
    is_active: boolean;
    meetings_count: number;
    branch?: { id: number; name: string; code: string | null } | null;
}

const { t } = useI18n();

const props = defineProps<{
    locations: LocationRow[];
    branches: { id: number; name: string; code: string | null }[];
    locationTypes: { value: string; label: string }[];
    canManage: boolean;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.locations.title'), href: '/admin/lokasi' }]);

const editingId = ref<number | null>(null);
const deletingLocation = ref<LocationRow | null>(null);
const deleting = ref(false);

const form = useForm({
    name: '',
    code: '',
    type: 'branch',
    branch_id: '',
    city: '',
    address: '',
    is_active: true,
});

function typeLabel(value: string): string {
    return props.locationTypes.find((type) => type.value === value)?.label ?? value;
}

function submit() {
    if (editingId.value) {
        form.patch(route('admin.locations.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        });

        return;
    }

    form.post(route('admin.locations.store'), {
        preserveScroll: true,
        onSuccess: () => resetForm(),
    });
}

function edit(location: LocationRow) {
    editingId.value = location.id;
    form.name = location.name;
    form.code = location.code ?? '';
    form.type = location.type;
    form.branch_id = location.branch ? String(location.branch.id) : '';
    form.city = location.city ?? '';
    form.address = location.address ?? '';
    form.is_active = location.is_active;
}

function resetForm() {
    editingId.value = null;
    form.reset();
}

function askDelete(location: LocationRow) {
    deletingLocation.value = location;
}

function confirmDelete() {
    const location = deletingLocation.value;

    if (!location) {
        return;
    }

    deleting.value = true;
    router.delete(route('admin.locations.destroy', location.id), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deletingLocation.value = null;
        },
    });
}

function handleDeleteOpen(open: boolean) {
    if (!open && !deleting.value) {
        deletingLocation.value = null;
    }
}

const deleteDescription = computed(() => {
    const location = deletingLocation.value;

    if (!location) {
        return '';
    }

    return location.meetings_count > 0
        ? t('admin.locations.deleteUsed', { name: location.name, n: location.meetings_count })
        : t('admin.locations.deleteConfirm', { name: location.name });
});
</script>

<template>
    <Head :title="t('admin.locations.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.locations.title')" :description="t('admin.locations.description')" />

            <div class="grid gap-4 lg:grid-cols-3">
                <Card v-if="props.canManage" class="h-fit">
                    <CardHeader>
                        <CardTitle class="text-base">{{ editingId ? t('admin.locations.editTitle') : t('admin.locations.createTitle') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="submit">
                            <div class="space-y-1">
                                <Label for="location-name">{{ t('admin.locations.name') }}</Label>
                                <Input id="location-name" v-model="form.name" :placeholder="t('admin.locations.namePlaceholder')" />
                                <p v-if="form.errors.name" class="text-xs font-medium text-destructive-strong">{{ form.errors.name }}</p>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <Label for="location-type">{{ t('admin.locations.type') }}</Label>
                                    <Select id="location-type" v-model="form.type">
                                        <option v-for="type in props.locationTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </Select>
                                    <p v-if="form.errors.type" class="text-xs font-medium text-destructive-strong">{{ form.errors.type }}</p>
                                </div>
                                <div class="space-y-1">
                                    <Label for="location-code">{{ t('admin.locations.code') }}</Label>
                                    <Input id="location-code" v-model="form.code" :placeholder="t('admin.locations.codePlaceholder')" />
                                    <p v-if="form.errors.code" class="text-xs font-medium text-destructive-strong">{{ form.errors.code }}</p>
                                </div>
                            </div>
                            <div class="space-y-1">
                                <Label for="location-branch">{{ t('admin.locations.branch') }}</Label>
                                <Select id="location-branch" v-model="form.branch_id">
                                    <option value="">{{ t('admin.locations.noBranch') }}</option>
                                    <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">
                                        {{ branch.name }}{{ branch.code ? ` (${branch.code})` : '' }}
                                    </option>
                                </Select>
                                <p class="text-[11px] text-subtle-foreground">{{ t('admin.locations.branchHint') }}</p>
                                <p v-if="form.errors.branch_id" class="text-xs font-medium text-destructive-strong">{{ form.errors.branch_id }}</p>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <Label for="location-city">{{ t('admin.locations.city') }}</Label>
                                    <Input id="location-city" v-model="form.city" :placeholder="t('admin.locations.cityPlaceholder')" />
                                </div>
                                <div class="space-y-1">
                                    <Label for="location-address">{{ t('admin.locations.address') }}</Label>
                                    <Textarea id="location-address" v-model="form.address" rows="2" />
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input accent-primary" />
                                {{ t('admin.locations.active') }}
                            </label>
                            <div class="flex gap-2">
                                <Button type="submit" class="flex-1" :loading="form.processing">
                                    <Plus v-if="!editingId" class="size-4" aria-hidden="true" />
                                    <Pencil v-else class="size-4" aria-hidden="true" />
                                    {{ editingId ? t('common.save') : t('admin.locations.save') }}
                                </Button>
                                <Button v-if="editingId" type="button" variant="outline" @click="resetForm">{{ t('common.cancel') }}</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card class="min-w-0 lg:col-span-2">
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2 text-base">
                            <MapPin class="size-4 text-muted-foreground" aria-hidden="true" />
                            {{ t('admin.locations.listTitle') }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="min-w-0 overflow-x-auto p-0">
                        <table class="hidden w-full min-w-[760px] text-sm md:table">
                            <thead class="border-b border-border/60 text-left">
                                <tr class="text-xs font-medium text-subtle-foreground">
                                    <th class="p-3">{{ t('admin.locations.colLocation') }}</th>
                                    <th class="p-3">{{ t('admin.locations.colType') }}</th>
                                    <th class="p-3">{{ t('admin.locations.colBranch') }}</th>
                                    <th class="p-3">{{ t('admin.locations.colMeetings') }}</th>
                                    <th class="p-3">{{ t('admin.locations.colStatus') }}</th>
                                    <th v-if="props.canManage" class="p-3 text-right">{{ t('common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr v-for="location in props.locations" :key="location.id" class="transition-colors hover:bg-muted/20">
                                    <td class="p-3">
                                        <p class="font-medium">{{ location.name }}</p>
                                        <p class="text-xs text-muted-foreground">
                                            {{ [location.code, location.city, location.address].filter(Boolean).join(' · ') || '—' }}
                                        </p>
                                    </td>
                                    <td class="p-3">
                                        <Badge variant="outline">{{ typeLabel(location.type) }}</Badge>
                                    </td>
                                    <td class="p-3 text-sm text-muted-foreground">{{ location.branch?.name ?? '—' }}</td>
                                    <td class="p-3 text-sm text-muted-foreground">{{ location.meetings_count }}</td>
                                    <td class="p-3">
                                        <Badge :variant="location.is_active ? 'success' : 'neutral'">
                                            {{ location.is_active ? t('common.active') : t('common.inactive') }}
                                        </Badge>
                                    </td>
                                    <td v-if="props.canManage" class="p-3">
                                        <div class="flex justify-end gap-2">
                                            <Button size="sm" variant="ghost" :aria-label="t('common.edit')" @click="edit(location)">
                                                <Pencil class="size-4" aria-hidden="true" />
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                class="text-destructive-strong hover:bg-destructive-soft hover:text-destructive-strong"
                                                :aria-label="t('common.delete')"
                                                @click="askDelete(location)"
                                            >
                                                <Trash2 class="size-4" aria-hidden="true" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="divide-y divide-border md:hidden">
                            <div v-for="location in props.locations" :key="location.id" class="space-y-2 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ location.name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ [location.code, location.city].filter(Boolean).join(' · ') || '—' }}</p>
                                    </div>
                                    <Badge :variant="location.is_active ? 'success' : 'neutral'">{{ location.is_active ? t('common.active') : t('common.inactive') }}</Badge>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                    <Badge variant="outline">{{ typeLabel(location.type) }}</Badge>
                                    <span>{{ location.branch?.name ?? '—' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ t('admin.locations.meetingsCount', { n: location.meetings_count }) }}</span>
                                </div>
                                <div v-if="props.canManage" class="flex gap-2">
                                    <Button size="sm" variant="outline" @click="edit(location)">{{ t('common.edit') }}</Button>
                                    <Button size="sm" variant="outline" class="text-destructive-strong" @click="askDelete(location)">{{ t('common.delete') }}</Button>
                                </div>
                            </div>
                        </div>
                        <p v-if="props.locations.length === 0" class="p-6 text-center text-sm text-muted-foreground">{{ t('admin.locations.empty') }}</p>
                    </CardContent>
                </Card>
            </div>
        </div>

        <ConfirmDialog
            :open="Boolean(deletingLocation)"
            :title="t('admin.locations.deleteTitle')"
            :description="deleteDescription"
            :confirm-label="t('common.delete')"
            :cancel-label="t('common.cancel')"
            variant="danger"
            :loading="deleting"
            @update:open="handleDeleteOpen"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
