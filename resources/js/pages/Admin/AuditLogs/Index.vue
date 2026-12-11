<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, RotateCcw, ScrollText, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface AuditRow {
    id: number;
    action: string;
    description: string | null;
    auditable_type: string | null;
    auditable_id: number | null;
    ip_address: string | null;
    user_agent: string | null;
    changes: Record<string, unknown> | null;
    created_at: string;
    user?: { id: number; name: string } | null;
    meeting?: { id: number; title: string; deleted_at?: string | null } | null;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

interface Filters {
    search?: string;
    action?: string;
    from?: string;
    to?: string;
}

const { t } = useI18n();

const props = defineProps<{
    logs: Paginated<AuditRow>;
    filters: Filters;
    actions: string[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('admin.audit.title'), href: route('admin.system-logs.index') }]);

const search = ref(props.filters.search ?? '');
const action = ref(props.filters.action ?? '');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const detailOpen = ref(false);
const selectedLog = ref<AuditRow | null>(null);

const detailChanges = computed(() => (selectedLog.value?.changes ? JSON.stringify(selectedLog.value.changes, null, 2) : null));

function applyFilters() {
    router.get(
        route('admin.system-logs.index'),
        {
            search: search.value || undefined,
            action: action.value || undefined,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function resetFilters() {
    search.value = '';
    action.value = '';
    from.value = '';
    to.value = '';
    router.get(route('admin.system-logs.index'), {}, { preserveState: true, preserveScroll: true });
}

function openDetail(log: AuditRow) {
    selectedLog.value = log;
    detailOpen.value = true;
}

function documentTitle(log: AuditRow): string | null {
    if (log.meeting?.title) {
        return log.meeting.title;
    }

    const title = log.changes?.meeting_title;

    return typeof title === 'string' ? title : null;
}

function documentDeleted(log: AuditRow): boolean {
    return log.action === 'meeting.deleted' || Boolean(log.meeting?.deleted_at);
}

function documentLink(log: AuditRow): string | null {
    return log.meeting && !documentDeleted(log) ? route('meetings.show', log.meeting.id) : null;
}
</script>

<template>
    <Head :title="t('admin.audit.headTitle')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page lg:p-page-lg">
            <PageHeader :title="t('admin.audit.title')" :description="t('admin.audit.description')" />

            <form class="flex flex-wrap items-end gap-2" @submit.prevent="applyFilters">
                <div class="min-w-56 flex-1 space-y-1.5">
                    <Label for="system-log-search">{{ t('admin.audit.searchLabel') }}</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-subtle-foreground"
                            aria-hidden="true"
                        />
                        <Input id="system-log-search" v-model="search" :placeholder="t('admin.audit.searchPlaceholder')" class="pl-9" />
                    </div>
                </div>
                <div class="w-56 space-y-1.5">
                    <Label for="system-log-action">{{ t('admin.audit.actionFilter') }}</Label>
                    <Select id="system-log-action" v-model="action">
                        <option value="">{{ t('common.all') }}</option>
                        <option v-for="item in props.actions" :key="item" :value="item">{{ item }}</option>
                    </Select>
                </div>
                <div class="w-40 space-y-1.5">
                    <Label for="system-log-from">{{ t('admin.audit.dateFrom') }}</Label>
                    <Input id="system-log-from" v-model="from" type="date" />
                </div>
                <div class="w-40 space-y-1.5">
                    <Label for="system-log-to">{{ t('admin.audit.dateTo') }}</Label>
                    <Input id="system-log-to" v-model="to" type="date" />
                </div>
                <Button type="submit">{{ t('common.search') }}</Button>
                <Button type="button" variant="outline" @click="resetFilters">
                    <RotateCcw class="size-4" aria-hidden="true" />
                    {{ t('common.reset') }}
                </Button>
            </form>

            <EmptyState v-if="props.logs.data.length === 0" :icon="ScrollText" :title="t('admin.audit.empty')" />

            <div v-else class="min-w-0 overflow-x-auto rounded-lg border border-border/80 bg-card">
                <table class="hidden w-full min-w-[820px] text-sm md:table">
                    <thead class="border-b border-border/60 text-left">
                        <tr class="text-xs font-medium text-subtle-foreground">
                            <th class="p-3">{{ t('admin.audit.colTime') }}</th>
                            <th class="p-3">{{ t('admin.audit.colUser') }}</th>
                            <th class="p-3">{{ t('admin.audit.colAction') }}</th>
                            <th class="p-3">{{ t('admin.audit.colMinutes') }}</th>
                            <th class="p-3">{{ t('admin.audit.colIp') }}</th>
                            <th class="p-3">{{ t('admin.audit.colDetail') }}</th>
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
                                <template v-if="documentTitle(log)">
                                    <Link v-if="documentLink(log)" :href="documentLink(log) ?? '#'" class="text-primary underline">
                                        {{ documentTitle(log) }}
                                    </Link>
                                    <span v-else class="inline-flex flex-wrap items-center gap-1.5">
                                        <span>{{ documentTitle(log) }}</span>
                                        <span class="rounded-full bg-destructive/10 px-2 py-0.5 text-[11px] font-medium text-destructive">
                                            {{ t('admin.audit.deleted') }}
                                        </span>
                                    </span>
                                </template>
                                <span v-else>{{ t('admin.audit.notFound') }}</span>
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">{{ log.ip_address ?? '-' }}</td>
                            <td class="p-3">
                                <Button variant="ghost" size="sm" :aria-label="t('admin.audit.colDetail')" @click="openDetail(log)">
                                    <Eye class="size-4" />
                                </Button>
                            </td>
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
                            <template v-if="documentTitle(log)">
                                <span aria-hidden="true">·</span>
                                <Link v-if="documentLink(log)" :href="documentLink(log) ?? '#'" class="text-primary underline">
                                    {{ documentTitle(log) }}
                                </Link>
                                <span v-else class="inline-flex flex-wrap items-center gap-1.5">
                                    <span>{{ documentTitle(log) }}</span>
                                    <span class="rounded-full bg-destructive/10 px-2 py-0.5 text-[11px] font-medium text-destructive">
                                        {{ t('admin.audit.deleted') }}
                                    </span>
                                </span>
                            </template>
                        </div>
                        <Button variant="outline" size="sm" @click="openDetail(log)">
                            <Eye class="size-4" />
                            {{ t('admin.audit.colDetail') }}
                        </Button>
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

        <Dialog v-model:open="detailOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ t('admin.audit.detailTitle') }}</DialogTitle>
                    <DialogDescription>{{ t('admin.audit.detailDescription') }}</DialogDescription>
                </DialogHeader>

                <div v-if="selectedLog" class="space-y-4">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.colAction') }}</dt>
                            <dd class="mt-0.5 font-mono text-xs">{{ selectedLog.action }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailUser') }}</dt>
                            <dd class="mt-0.5">{{ selectedLog.user?.name ?? t('admin.audit.system') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailTime') }}</dt>
                            <dd class="mt-0.5">{{ formatDateTime(selectedLog.created_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailIp') }}</dt>
                            <dd class="mt-0.5">{{ selectedLog.ip_address ?? '-' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailAgent') }}</dt>
                            <dd class="mt-0.5 break-words text-xs text-muted-foreground">{{ selectedLog.user_agent ?? '-' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailDocument') }}</dt>
                            <dd class="mt-0.5">
                                <template v-if="documentTitle(selectedLog)">
                                    {{ documentTitle(selectedLog) }}
                                    <span
                                        v-if="documentDeleted(selectedLog)"
                                        class="ml-1.5 rounded-full bg-destructive/10 px-2 py-0.5 text-[11px] font-medium text-destructive"
                                    >
                                        {{ t('admin.audit.deleted') }}
                                    </span>
                                </template>
                                <span v-else>{{ t('admin.audit.notFound') }}</span>
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium text-subtle-foreground">{{ t('admin.audit.detailChanges') }}</dt>
                            <dd class="mt-0.5">
                                <pre
                                    v-if="detailChanges"
                                    class="max-h-72 overflow-auto whitespace-pre-wrap break-words rounded-md border border-border bg-muted/40 p-3 text-xs"
                                    >{{ detailChanges }}</pre
                                >
                                <p v-else class="text-sm text-muted-foreground">{{ t('admin.audit.noChanges') }}</p>
                            </dd>
                        </div>
                    </dl>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="detailOpen = false">{{ t('common.close') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
