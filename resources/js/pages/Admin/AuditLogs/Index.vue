<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ScrollText } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

interface AuditRow {
    id: number;
    action: string;
    description: string | null;
    ip_address: string | null;
    created_at: string;
    user?: { id: number; name: string } | null;
    meeting?: { id: number; title: string } | null;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const { t } = useI18n();

const props = defineProps<{
    logs: Paginated<AuditRow>;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.audit.title'), href: '/admin/audit' }]);
</script>

<template>
    <Head :title="t('admin.audit.headTitle')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.audit.title')" :description="t('admin.audit.description')" />

            <EmptyState v-if="props.logs.data.length === 0" :icon="ScrollText" :title="t('admin.audit.empty')" />

            <div v-else class="min-w-0 overflow-x-auto rounded-lg border border-border/80 bg-card">
                <table class="hidden w-full min-w-[720px] text-sm md:table">
                    <thead class="border-b border-border/60 text-left">
                        <tr class="text-xs font-medium text-subtle-foreground">
                            <th class="p-3">{{ t('admin.audit.colTime') }}</th>
                            <th class="p-3">{{ t('admin.audit.colUser') }}</th>
                            <th class="p-3">{{ t('admin.audit.colAction') }}</th>
                            <th class="p-3">{{ t('admin.audit.colMinutes') }}</th>
                            <th class="p-3">{{ t('admin.audit.colIp') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr v-for="log in props.logs.data" :key="log.id" class="transition-colors hover:bg-muted/20">
                            <td class="whitespace-nowrap p-3">{{ formatDateTime(log.created_at) }}</td>
                            <td class="p-3">{{ log.user?.name ?? t('admin.audit.system') }}</td>
                            <td class="p-3">
                                <p class="font-mono text-xs">{{ log.action }}</p>
                                <p class="text-xs text-muted-foreground">{{ log.description }}</p>
                            </td>
                            <td class="p-3">
                                <Link v-if="log.meeting" :href="route('meetings.show', log.meeting.id)" class="text-primary underline">
                                    {{ log.meeting.title }}
                                </Link>
                                <span v-else>-</span>
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">{{ log.ip_address ?? '-' }}</td>
                        </tr>
                    </tbody>
                </table>

                <div class="divide-y divide-border md:hidden">
                    <div v-for="log in props.logs.data" :key="log.id" class="space-y-2 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs text-muted-foreground">{{ formatDateTime(log.created_at) }}</p>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">{{ log.ip_address ?? '-' }}</span>
                        </div>
                        <div>
                            <p class="font-mono text-xs">{{ log.action }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">{{ log.description }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-medium">{{ log.user?.name ?? t('admin.audit.system') }}</span>
                            <span v-if="log.meeting" aria-hidden="true">·</span>
                            <Link v-if="log.meeting" :href="route('meetings.show', log.meeting.id)" class="text-primary underline">
                                {{ log.meeting.title }}
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    {{ t('admin.audit.showing', { from: props.logs.from ?? 0, to: props.logs.to ?? 0, total: props.logs.total }) }}
                </p>
                <Pagination :links="props.logs.links" />
            </div>
        </div>
    </AppLayout>
</template>
