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
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

interface DivisionRow {
    id: number;
    name: string;
    description: string | null;
    users_count: number;
    meetings_count: number;
    head?: { id: number; name: string } | null;
}

const { t } = useI18n();

const props = defineProps<{
    divisions: DivisionRow[];
    users: { id: number; name: string }[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.divisions.title'), href: '/admin/divisi' }]);

const form = useForm({
    name: '',
    description: '',
    head_id: '',
});

function submit() {
    form.post(route('admin.divisions.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Head :title="t('admin.divisions.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.divisions.title')" :description="t('admin.divisions.description')" />

            <div class="grid gap-4 lg:grid-cols-3">
                <Card class="h-fit">
                    <CardHeader
                        ><CardTitle class="text-base">{{ t('admin.divisions.createTitle') }}</CardTitle></CardHeader
                    >
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="submit">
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
                                    <option v-for="user in props.users" :key="user.id" :value="String(user.id)">{{ user.name }}</option>
                                </Select>
                            </div>
                            <Button type="submit" class="w-full" :loading="form.processing">{{ t('admin.divisions.save') }}</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card class="min-w-0 lg:col-span-2">
                    <CardContent class="min-w-0 overflow-x-auto p-0">
                        <table class="hidden w-full min-w-[520px] text-sm md:table">
                            <thead class="border-b border-border/60 text-left">
                                <tr class="text-xs font-medium text-subtle-foreground">
                                    <th class="p-3">{{ t('admin.divisions.colDivision') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colHead') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colMembers') }}</th>
                                    <th class="p-3">{{ t('admin.divisions.colMinutes') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60">
                                <tr v-for="division in props.divisions" :key="division.id" class="transition-colors hover:bg-muted/20">
                                    <td class="p-3">
                                        <p class="font-medium">{{ division.name }}</p>
                                        <p class="text-xs text-muted-foreground">{{ division.description || '-' }}</p>
                                    </td>
                                    <td class="p-3">{{ division.head?.name ?? '-' }}</td>
                                    <td class="p-3">{{ division.users_count }}</td>
                                    <td class="p-3">{{ division.meetings_count }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="divide-y divide-border md:hidden">
                            <div v-for="division in props.divisions" :key="division.id" class="space-y-2 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ division.name }}</p>
                                        <p class="mt-0.5 text-xs text-muted-foreground">{{ division.description || '-' }}</p>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                                        {{ t('admin.divisions.colMembers') }}: {{ division.users_count }}
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.divisions.colHead') }}</p>
                                        <p class="mt-0.5 font-medium">{{ division.head?.name ?? '-' }}</p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">{{ t('admin.divisions.colMinutes') }}</p>
                                        <p class="mt-0.5 font-medium">{{ division.meetings_count }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
