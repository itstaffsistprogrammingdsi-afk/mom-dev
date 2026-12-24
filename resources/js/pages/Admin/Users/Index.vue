<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { roleLabels } from '@/lib/labels';
import { type BreadcrumbItem, type Division, type RoleOption, type SharedData, type UserRole } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, RefreshCw, Search, Trash2, Users } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface AdminUser {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    role_id: number | null;
    job_title: string | null;
    is_active: boolean;
    tracko_user_id: string | null;
    tracko_linked_at: string | null;
    division_id: number | null;
    division?: Division | null;
    branch_id: number | null;
    branch?: { id: number; name: string } | null;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const { t } = useI18n();
const page = usePage<SharedData>();
const currentUserId = computed(() => page.props.auth.user.id);

const props = defineProps<{
    users: Paginated<AdminUser>;
    divisions: Division[];
    branches: { id: number; name: string; is_active: boolean }[];
    roles: RoleOption[];
    filters: { search?: string; branch?: string };
    tracko: { configured: boolean; linked: number; total: number };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.users.title'), href: '/admin/pengguna' }]);
const search = ref(props.filters.search ?? '');
const branchFilter = ref(props.filters.branch ?? '');

const editingId = ref<number | null>(null);

const createForm = useForm({
    name: '',
    email: '',
    password: '',
    role: 'member',
    role_id: undefined as number | undefined,
    branch_id: '',
    division_id: '',
    job_title: '',
    is_active: true,
});

const selectedRole = computed(() => props.roles.find((role) => String(role.id) === String(createForm.role_id)) ?? null);
const isSuperAdminRole = computed(() => selectedRole.value?.base_role === 'super_admin' || selectedRole.value?.value === 'super_admin');

const filteredDivisions = computed(() => {
    if (!createForm.branch_id || isSuperAdminRole.value) {
        return props.divisions;
    }

    return props.divisions.filter((division) => String((division as Division & { branch_id?: number }).branch_id ?? '') === createForm.branch_id);
});

function isSuperAdminUser(user: AdminUser): boolean {
    return user.role === 'super_admin';
}

watch(isSuperAdminRole, (isSuperAdmin) => {
    if (isSuperAdmin) {
        createForm.branch_id = '';
        createForm.division_id = '';
    }
});

function submitUser() {
    if (isSuperAdminRole.value) {
        createForm.branch_id = '';
        createForm.division_id = '';
    }

    if (editingId.value) {
        createForm.patch(route('admin.users.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => resetUserForm(),
        });

        return;
    }

    createForm.post(route('admin.users.store'), {
        preserveScroll: true,
        onSuccess: () => createForm.reset('name', 'email', 'password', 'job_title'),
    });
}

function editUser(user: AdminUser) {
    editingId.value = user.id;
    createForm.name = user.name;
    createForm.email = user.email;
    createForm.password = '';
    createForm.role = user.role;
    createForm.role_id = user.role_id ?? undefined;
    createForm.branch_id = user.branch_id ? String(user.branch_id) : '';
    createForm.division_id = user.division_id ? String(user.division_id) : '';
    createForm.job_title = user.job_title ?? '';
    createForm.is_active = user.is_active;
    createForm.clearErrors();

    document.getElementById('user-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function resetUserForm() {
    editingId.value = null;
    createForm.reset();
    createForm.clearErrors();
}

function destroyUser(user: AdminUser) {
    if (!confirm(t('admin.users.deleteConfirm', { name: user.name }))) {
        return;
    }

    router.delete(route('admin.users.destroy', user.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingId.value === user.id) {
                resetUserForm();
            }
        },
    });
}

function applySearch() {
    router.get(
        route('admin.users.index'),
        { search: search.value, ...(branchFilter.value ? { branch: branchFilter.value } : {}) },
        { preserveState: true, replace: true },
    );
}

const syncing = ref(false);

function syncTracko() {
    syncing.value = true;
    router.post(route('admin.users.tracko-sync'), {}, { preserveScroll: true, onFinish: () => (syncing.value = false) });
}

function updateUser(user: AdminUser, field: 'role_id' | 'division_id' | 'branch_id' | 'is_active', value: string | number | boolean | null) {
    const targetRole = field === 'role_id' ? props.roles.find((role) => role.id === Number(value)) : null;
    const targetIsSuperAdmin = targetRole?.base_role === 'super_admin' || targetRole?.value === 'super_admin' || isSuperAdminUser(user);
    const payload = {
        role: user.role,
        role_id: user.role_id,
        branch_id: targetIsSuperAdmin ? null : field === 'branch_id' ? value : user.branch_id,
        division_id: targetIsSuperAdmin ? null : field === 'branch_id' ? null : user.division_id,
        job_title: user.job_title,
        is_active: user.is_active,
        [field]: value,
    };

    router.patch(route('admin.users.update', user.id), payload, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('admin.users.headTitle')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.users.title')" :description="t('admin.users.description')">
                <template #actions>
                    <span v-if="props.tracko.configured" class="text-xs text-muted-foreground">
                        {{ t('admin.users.trackoSummary', { linked: props.tracko.linked, total: props.tracko.total }) }}
                    </span>
                    <Button
                        variant="outline"
                        :disabled="!props.tracko.configured"
                        :loading="syncing"
                        :title="props.tracko.configured ? t('admin.users.trackoSyncHint') : t('admin.users.trackoNotConfigured')"
                        @click="syncTracko"
                    >
                        <RefreshCw class="size-4" aria-hidden="true" />
                        {{ t('admin.users.trackoSync') }}
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="route('admin.roles.index')">{{ t('admin.users.rolesAction') }}</Link>
                    </Button>
                </template>
            </PageHeader>

            <Card id="user-form">
                <CardHeader>
                    <CardTitle>{{ editingId ? t('admin.users.editTitle') : t('admin.users.createTitle') }}</CardTitle>
                    <CardDescription>{{ editingId ? t('admin.users.editDescription') : t('admin.users.createDescription') }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" @submit.prevent="submitUser">
                        <div class="space-y-1.5">
                            <Label for="new-user-name">{{ t('admin.users.name') }}</Label>
                            <Input id="new-user-name" v-model="createForm.name" required :placeholder="t('admin.users.namePlaceholder')" />
                            <InputError :message="createForm.errors.name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="new-user-email">{{ t('admin.users.email') }}</Label>
                            <Input
                                id="new-user-email"
                                v-model="createForm.email"
                                required
                                type="email"
                                :placeholder="t('admin.users.emailPlaceholder')"
                            />
                            <InputError :message="createForm.errors.email" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="new-user-password">{{ t('admin.users.password') }}</Label>
                            <Input
                                id="new-user-password"
                                v-model="createForm.password"
                                :required="!editingId"
                                type="password"
                                :placeholder="editingId ? t('admin.users.passwordEditPlaceholder') : t('admin.users.passwordPlaceholder')"
                            />
                            <p v-if="editingId" class="text-xs text-muted-foreground">{{ t('admin.users.passwordEditHint') }}</p>
                            <InputError :message="createForm.errors.password" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="new-user-role">{{ t('admin.users.role') }}</Label>
                            <Select id="new-user-role" v-model="createForm.role_id">
                                <option v-for="role in props.roles" :key="role.id" :value="role.id">
                                    {{ roleLabels[role.base_role] ?? role.name }}
                                </option>
                            </Select>
                            <input type="hidden" name="role" :value="createForm.role" />
                            <InputError :message="createForm.errors.role_id ?? createForm.errors.role" />
                            <InputError :message="createForm.errors.role" />
                        </div>
                        <div v-if="!isSuperAdminRole" class="space-y-1.5">
                            <Label for="new-user-branch">{{ t('admin.users.branch') }}</Label>
                            <Select id="new-user-branch" v-model="createForm.branch_id" @update:model-value="createForm.division_id = ''">
                                <option value="">{{ t('admin.users.noBranch') }}</option>
                                <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">
                                    {{ branch.name }}
                                </option>
                            </Select>
                            <InputError :message="createForm.errors.branch_id" />
                        </div>
                        <div v-if="!isSuperAdminRole" class="space-y-1.5">
                            <Label for="new-user-division">{{ t('admin.users.division') }}</Label>
                            <Select id="new-user-division" v-model="createForm.division_id">
                                <option value="">{{ t('admin.users.noDivision') }}</option>
                                <option v-for="division in filteredDivisions" :key="division.id" :value="String(division.id)">
                                    {{ division.name }}
                                </option>
                            </Select>
                            <InputError :message="createForm.errors.division_id" />
                        </div>
                        <p
                            v-if="isSuperAdminRole"
                            class="rounded-md bg-muted/50 p-3 text-xs leading-5 text-muted-foreground sm:col-span-2 xl:col-span-3"
                        >
                            {{ t('admin.users.superAdminScopeHint') }}
                        </p>
                        <div class="space-y-1.5">
                            <Label for="new-user-job">{{ t('admin.users.jobTitle') }}</Label>
                            <Input id="new-user-job" v-model="createForm.job_title" :placeholder="t('admin.users.jobTitlePlaceholder')" />
                            <InputError :message="createForm.errors.job_title" />
                        </div>
                        <div class="flex flex-wrap items-end gap-2 sm:col-span-2 xl:col-span-3">
                            <Button type="submit" :loading="createForm.processing">
                                <Pencil v-if="editingId" class="size-4" aria-hidden="true" />
                                <Plus v-else class="size-4" aria-hidden="true" />
                                {{ editingId ? t('admin.users.saveChanges') : t('admin.users.addUser') }}
                            </Button>
                            <Button v-if="editingId" type="button" variant="outline" @click="resetUserForm">
                                {{ t('common.cancel') }}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <form class="flex max-w-2xl flex-wrap items-end gap-2" @submit.prevent="applySearch">
                <div class="min-w-56 flex-1 space-y-1.5">
                    <Label for="user-search">{{ t('admin.users.searchLabel') }}</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-subtle-foreground"
                            aria-hidden="true"
                        />
                        <Input id="user-search" v-model="search" :placeholder="t('admin.users.searchPlaceholder')" class="pl-9" />
                    </div>
                </div>
                <div class="w-44 space-y-1.5">
                    <Label for="user-branch-filter">{{ t('admin.users.branch') }}</Label>
                    <Select id="user-branch-filter" v-model="branchFilter">
                        <option value="">{{ t('common.all') }}</option>
                        <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">{{ branch.name }}</option>
                    </Select>
                </div>
                <Button type="submit">{{ t('admin.users.search') }}</Button>
            </form>

            <EmptyState
                v-if="props.users.data.length === 0"
                :icon="Users"
                :title="t('admin.users.emptyTitle')"
                :description="t('admin.users.emptyBody')"
            />

            <div v-else class="hidden min-w-0 overflow-x-auto rounded-lg border border-border/80 bg-card md:block">
                <table class="w-full min-w-[1040px] text-sm">
                    <thead class="border-b border-border/60 text-left">
                        <tr class="text-xs font-medium text-subtle-foreground">
                            <th class="p-3">{{ t('admin.users.colName') }}</th>
                            <th class="p-3">{{ t('admin.users.branch') }}</th>
                            <th class="p-3">{{ t('admin.users.colDivision') }}</th>
                            <th class="p-3">{{ t('admin.users.colRole') }}</th>
                            <th class="p-3">{{ t('admin.users.colStatus') }}</th>
                            <th class="p-3">{{ t('admin.users.trackoColumn') }}</th>
                            <th class="p-3 text-right">{{ t('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr v-for="user in props.users.data" :key="user.id" class="transition-colors hover:bg-muted/20">
                            <td class="p-3">
                                <p class="font-medium">{{ user.name }}</p>
                                <p class="text-xs text-muted-foreground">{{ user.email }}</p>
                                <p v-if="user.job_title" class="mt-0.5 text-xs font-medium text-muted-foreground">{{ user.job_title }}</p>
                            </td>
                            <td class="p-3">
                                <Select
                                    :model-value="user.branch_id ?? ''"
                                    class="h-8 text-xs"
                                    :disabled="isSuperAdminUser(user)"
                                    :aria-label="t('admin.users.branch')"
                                    @update:model-value="updateUser(user, 'branch_id', $event ? Number($event) : null)"
                                >
                                    <option value="">{{ t('admin.users.noBranch') }}</option>
                                    <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">
                                        {{ branch.name }}
                                    </option>
                                </Select>
                            </td>
                            <td class="p-3">
                                <Select
                                    :model-value="user.division_id ?? ''"
                                    class="h-8 text-xs"
                                    :disabled="isSuperAdminUser(user)"
                                    :aria-label="t('admin.users.divisionAria', { name: user.name })"
                                    @update:model-value="updateUser(user, 'division_id', $event ? Number($event) : '')"
                                >
                                    <option value="">{{ t('admin.users.noDivision') }}</option>
                                    <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                        {{ division.name }}
                                    </option>
                                </Select>
                            </td>
                            <td class="p-3">
                                <Select
                                    :model-value="user.role_id ?? ''"
                                    class="h-8 text-xs"
                                    :aria-label="t('admin.users.roleAria', { name: user.name })"
                                    @update:model-value="updateUser(user, 'role_id', Number($event))"
                                >
                                    <option v-for="role in props.roles" :key="role.id" :value="role.id">
                                        {{ roleLabels[role.base_role] ?? role.name }}
                                    </option>
                                </Select>
                            </td>
                            <td class="p-3">
                                <button
                                    type="button"
                                    class="rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-offset-2"
                                    :aria-pressed="user.is_active"
                                    :title="t('admin.users.changeStatus', { name: user.name })"
                                    @click="updateUser(user, 'is_active', !user.is_active)"
                                >
                                    <Badge :variant="user.is_active ? 'success' : 'neutral'">
                                        {{ user.is_active ? t('admin.users.active') : t('admin.users.inactive') }}
                                    </Badge>
                                </button>
                            </td>
                            <td class="p-3">
                                <Badge :variant="user.tracko_user_id ? 'success' : 'neutral'">
                                    {{ user.tracko_user_id ? t('admin.users.trackoLinked') : t('admin.users.trackoUnlinked') }}
                                </Badge>
                            </td>
                            <td class="p-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        :aria-label="t('admin.users.editUser', { name: user.name })"
                                        :title="t('common.edit')"
                                        @click="editUser(user)"
                                    >
                                        <Pencil class="size-4" aria-hidden="true" />
                                    </Button>
                                    <Button
                                        v-if="user.id !== currentUserId"
                                        size="sm"
                                        variant="ghost"
                                        class="text-destructive-strong"
                                        :aria-label="t('admin.users.deleteUser', { name: user.name })"
                                        :title="t('common.delete')"
                                        @click="destroyUser(user)"
                                    >
                                        <Trash2 class="size-4" aria-hidden="true" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="props.users.data.length > 0" class="space-y-2 md:hidden">
                <div v-for="user in props.users.data" :key="user.id" class="space-y-3 rounded-lg border border-border/80 bg-card p-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-medium">{{ user.name }}</p>
                            <p class="truncate text-xs text-muted-foreground">{{ user.email }}</p>
                            <p class="mt-0.5 text-xs font-medium text-muted-foreground">{{ user.branch?.name ?? '—' }}</p>
                            <p v-if="user.job_title" class="mt-0.5 text-xs font-medium text-muted-foreground">{{ user.job_title }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <button
                                type="button"
                                class="rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-offset-2"
                                :aria-pressed="user.is_active"
                                :title="t('admin.users.changeStatus', { name: user.name })"
                                @click="updateUser(user, 'is_active', !user.is_active)"
                            >
                                <Badge :variant="user.is_active ? 'success' : 'neutral'">
                                    {{ user.is_active ? t('admin.users.active') : t('admin.users.inactive') }}
                                </Badge>
                            </button>
                            <Badge :variant="user.tracko_user_id ? 'success' : 'neutral'">
                                {{ user.tracko_user_id ? t('admin.users.trackoLinked') : t('admin.users.trackoUnlinked') }}
                            </Badge>
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <div class="space-y-1">
                            <p class="text-xs text-muted-foreground">{{ t('admin.users.branch') }}</p>
                            <Select
                                :model-value="user.branch_id ?? ''"
                                class="h-9 text-xs"
                                :disabled="isSuperAdminUser(user)"
                                :aria-label="t('admin.users.branch')"
                                @update:model-value="updateUser(user, 'branch_id', $event ? Number($event) : null)"
                            >
                                <option value="">{{ t('admin.users.noBranch') }}</option>
                                <option v-for="branch in props.branches" :key="branch.id" :value="String(branch.id)">
                                    {{ branch.name }}
                                </option>
                            </Select>
                        </div>
                        <div class="space-y-1">
                            <p class="text-xs text-muted-foreground">{{ t('admin.users.division') }}</p>
                            <Select
                                :model-value="user.division_id ?? ''"
                                class="h-9 text-xs"
                                :disabled="isSuperAdminUser(user)"
                                :aria-label="t('admin.users.divisionAria', { name: user.name })"
                                @update:model-value="updateUser(user, 'division_id', $event ? Number($event) : '')"
                            >
                                <option value="">{{ t('admin.users.noDivision') }}</option>
                                <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                    {{ division.name }}
                                </option>
                            </Select>
                        </div>
                        <div class="space-y-1">
                            <p class="text-xs text-muted-foreground">{{ t('admin.users.role') }}</p>
                            <Select
                                :model-value="user.role_id ?? ''"
                                class="h-9 text-xs"
                                :aria-label="t('admin.users.roleAria', { name: user.name })"
                                @update:model-value="updateUser(user, 'role_id', Number($event))"
                            >
                                <option v-for="role in props.roles" :key="role.id" :value="role.id">
                                    {{ roleLabels[role.base_role] ?? role.name }}
                                </option>
                            </Select>
                        </div>
                    </div>
                    <div class="flex gap-2 border-t border-border/60 pt-3">
                        <Button size="sm" variant="outline" class="flex-1" @click="editUser(user)">
                            <Pencil class="size-4" aria-hidden="true" />
                            {{ t('common.edit') }}
                        </Button>
                        <Button
                            v-if="user.id !== currentUserId"
                            size="sm"
                            variant="outline"
                            class="flex-1 text-destructive-strong"
                            @click="destroyUser(user)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                            {{ t('common.delete') }}
                        </Button>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.users.showing', { from: props.users.from ?? 0, to: props.users.to ?? 0, total: props.users.total }) }}
                </p>
                <Pagination :links="props.users.links" />
            </div>
        </div>
    </AppLayout>
</template>
