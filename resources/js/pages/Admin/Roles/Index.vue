<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { roleLabels } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Check, Minus } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

interface Role {
    value: string;
    label: string;
    description: string;
}

const { t } = useI18n();

const props = defineProps<{
    roles: Role[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.roles.title'), href: '/admin/peran' }]);

const capabilityRoles: string[][] = [
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis', 'member', 'reader'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis'],
    ['super_admin', 'admin'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis'],
    ['super_admin', 'admin'],
    ['kepala_cabang', 'manager', 'spv', 'notulis'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis', 'member'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis'],
    ['super_admin', 'admin'],
    ['super_admin', 'admin'],
    ['super_admin', 'admin'],
    ['super_admin', 'admin', 'kepala_cabang', 'manager', 'spv', 'notulis', 'member', 'reader'],
];

const capabilities = computed(() => capabilityRoles.map((roles, index) => ({ label: t(`admin.roles.capabilities.${index}`), roles })));
</script>

<template>
    <Head :title="t('admin.roles.headTitle')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.roles.title')" :description="t('admin.roles.description')" />

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card v-for="role in props.roles" :key="role.value">
                    <CardHeader class="pb-2">
                        <CardTitle class="text-base">{{ role.label }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-sm text-muted-foreground">{{ role.description }}</p>
                    </CardContent>
                </Card>
            </div>

            <Card class="min-w-0">
                <CardHeader
                    ><CardTitle class="text-base">{{ t('admin.roles.matrixTitle') }}</CardTitle></CardHeader
                >
                <CardContent>
                    <div class="min-w-0 overflow-x-auto">
                        <table class="w-full min-w-[1000px] text-sm">
                            <thead class="border-b border-border/60 text-left text-xs font-medium text-subtle-foreground">
                                <tr>
                                    <th class="py-3 pr-4">{{ t('admin.roles.capability') }}</th>
                                    <th v-for="role in props.roles" :key="role.value" class="px-3 py-3 text-center">
                                        {{ roleLabels[role.value] ?? role.label }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="capability in capabilities" :key="capability.label">
                                    <td class="py-3 pr-4">{{ capability.label }}</td>
                                    <td v-for="role in props.roles" :key="role.value" class="px-3 py-3 text-center">
                                        <span
                                            class="inline-flex size-6 items-center justify-center rounded-full"
                                            :class="
                                                capability.roles.includes(role.value)
                                                    ? 'bg-success-soft text-success-strong'
                                                    : 'bg-muted text-muted-foreground'
                                            "
                                            :aria-label="capability.roles.includes(role.value) ? t('admin.roles.allowed') : t('admin.roles.denied')"
                                        >
                                            <Check v-if="capability.roles.includes(role.value)" class="size-4" aria-hidden="true" />
                                            <Minus v-else class="size-4" aria-hidden="true" />
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-4 text-xs text-muted-foreground">
                        {{ t('admin.roles.note1') }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ t('admin.roles.note2') }}
                    </p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
