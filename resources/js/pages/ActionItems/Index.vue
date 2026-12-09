<script setup lang="ts">
import ActionItemFeedbackDialog from '@/components/ActionItemFeedbackDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PriorityBadge from '@/components/PriorityBadge.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import StatStrip from '@/components/StatStrip.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TrackoAssignButton from '@/components/TrackoAssignButton.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { actionPriorityLabels, actionStatusLabels, formatDate, formatDateTime } from '@/lib/labels';
import { can } from '@/lib/permissions';
import { type ActionItem, type BreadcrumbItem, type Division, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ListChecks, Lock, MessageSquare, RotateCcw, Search, SlidersHorizontal, UserPlus, X } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    items: Paginated<ActionItem>;
    board?: Record<string, ActionItem[]> | null;
    view?: 'list' | 'board';
    filters: Record<string, string | null>;
    stats: { total: number; open: number; overdue: number; done: number };
    scopeCounts: { mine: number; all: number; unlinked: number };
    users: { id: number; name: string; job_title?: string | null; role?: string }[];
    divisions: Division[];
    canUpdate: boolean;
}>();

const page = usePage<SharedData>();
const { t } = useI18n();
const canAssign = computed(() => can(page.props.auth.user?.permissions, 'tasks.assign_all') || can(page.props.auth.user?.permissions, 'tasks.assign_division'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('nav.tasks'), href: '/tugas' }]);

const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    priority: props.filters.priority ?? '',
    pic: props.filters.pic ?? '',
    division: props.filters.division ?? '',
    overdue: props.filters.overdue ?? '',
    owner: props.filters.owner ?? '',
});
const scope = ref(props.filters.scope === 'mine' ? 'mine' : 'all');
const scopeTabs = computed(() => [
    {
        value: 'all',
        label: t('tasks.scope.all'),
        count: props.scopeCounts.all,
        description: t('tasks.scope.allDescription'),
    },
    {
        value: 'mine',
        label: t('tasks.scope.mine'),
        count: props.scopeCounts.mine,
        description: t('tasks.scope.mineDescription'),
    },
]);
const activeScope = computed(() => scopeTabs.value.find((tab) => tab.value === scope.value) ?? scopeTabs.value[0]);
const emptyCopy = computed(() =>
    scope.value === 'mine'
        ? { title: t('tasks.scope.mineEmptyTitle'), body: t('tasks.scope.mineEmptyBody') }
        : { title: t('tasks.emptyTitle'), body: t('tasks.emptyBody') },
);

const feedbackTaskId = ref<number | null>(null);
const isLoading = ref(false);
const showFilters = ref(false);
const activeFilterCount = computed(
    () => ['status', 'priority', 'pic', 'division', 'overdue', 'owner'].filter((key) => filters[key as keyof typeof filters]).length,
);
const feedbackPendingStatus = ref<string | null>(null);
const selectedFeedbackTask = computed(
    () =>
        props.items.data.find((task) => task.id === feedbackTaskId.value) ??
        Object.values(props.board ?? {})
            .flat()
            .find((task) => task.id === feedbackTaskId.value) ??
        null,
);

function openFeedback(task: ActionItem) {
    feedbackPendingStatus.value = null;
    feedbackTaskId.value = task.id;
}

function canRespond(task: ActionItem) {
    return props.canUpdate || task.pic?.id === page.props.auth.user.id;
}

const selectedIds = ref<number[]>([]);
const bulkStatus = ref('');
const bulkProcessing = ref(false);
const toast = useToast();

const allSelected = computed(() => props.items.data.length > 0 && selectedIds.value.length === props.items.data.length);

function toggleAll(event: Event) {
    const checked = (event.target as HTMLInputElement).checked;
    selectedIds.value = checked ? props.items.data.map((task) => task.id) : [];
}

async function applyBulkStatus() {
    if (!bulkStatus.value || selectedIds.value.length === 0) {
        return;
    }

    bulkProcessing.value = true;
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const ids = [...selectedIds.value];

    try {
        for (const id of ids) {
            const response = await fetch(route('action-items.status', id), {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ status: bulkStatus.value }),
            });

            if (!response.ok) {
                throw new Error('Bulk update failed');
            }
        }

        toast.success(t('tasks.bulkSuccessTitle'), t('tasks.bulkSuccessBody', { n: ids.length }));
        selectedIds.value = [];
        bulkStatus.value = '';
        router.reload();
    } catch {
        toast.error(t('tasks.bulkErrorTitle'), t('tasks.bulkErrorBody'));
    } finally {
        bulkProcessing.value = false;
    }
}

function applyFilters() {
    showFilters.value = false;
    selectedIds.value = [];
    isLoading.value = true;
    router.get(route('action-items.index'), { ...filters, scope: scope.value, view: props.view ?? 'list' }, {
        preserveState: true,
        replace: true,
        only: ['items', 'board', 'view', 'filters', 'stats', 'scopeCounts'],
        onFinish: () => (isLoading.value = false),
    });
}

function setScope(value: string) {
    if (scope.value === value) {
        return;
    }

    scope.value = value;
    applyFilters();
}

function resetFilters() {
    selectedIds.value = [];
    Object.assign(filters, { search: '', status: '', priority: '', pic: '', division: '', overdue: '', owner: '' });
    applyFilters();
}

function switchView(view: 'list' | 'board') {
    selectedIds.value = [];
    router.get(route('action-items.index'), { ...filters, scope: scope.value, view }, {
        preserveState: true,
        replace: true,
        only: ['items', 'board', 'view', 'filters', 'stats', 'scopeCounts'],
    });
}

const boardColumns = computed(() => [
    { key: 'new', label: t('labels.actionStatuses.new') },
    { key: 'in_progress', label: t('labels.actionStatuses.in_progress') },
    { key: 'done', label: t('labels.actionStatuses.done') },
    { key: 'cancelled', label: t('labels.actionStatuses.cancelled') },
]);

function updateStatus(task: ActionItem, status: string | number) {
    if (task.status === 'new' && String(status) === 'in_progress') {
        feedbackPendingStatus.value = 'in_progress';
        feedbackTaskId.value = task.id;
        return;
    }

    router.patch(route('action-items.status', task.id), { status: String(status) }, { preserveScroll: true });
}

const linkPicOpen = ref(false);
const linkPicTask = ref<ActionItem | null>(null);
const linkPicForm = useForm({ pic_id: '' });

function openLinkPic(task: ActionItem) {
    linkPicTask.value = task;
    linkPicForm.reset();
    linkPicForm.clearErrors();
    linkPicOpen.value = true;
}

function submitLinkPic() {
    if (!linkPicTask.value) {
        return;
    }

    linkPicForm.patch(route('action-items.pic', linkPicTask.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            linkPicOpen.value = false;
            linkPicForm.reset();
        },
    });
}

function canEdit(task: ActionItem) {
    return task.can_view_content !== false && (props.canUpdate || task.pic?.id === page.props.auth.user.id);
}

function taskTitle(task: ActionItem) {
    return task.is_encrypted && task.can_view_content === false ? t('tasks.encryptedTitle') : task.title;
}

function overdueText(hours?: number | null): string {
    if (!hours) {
        return t('tasks.overdueUnknown');
    }

    const days = Math.floor(hours / 24);

    if (days >= 1) {
        return t('tasks.durationDays', { days });
    }

    return t('tasks.durationHours', { hours: Math.max(1, Math.round(hours)) });
}
</script>

<template>
    <Head :title="t('tasks.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page pb-24 lg:p-page-lg">
            <PageHeader :title="t('tasks.title')" :description="activeScope.description">
                <template #actions>
                    <div class="inline-flex rounded-lg border border-border bg-surface p-1">
                        <Button
                            :variant="(props.view ?? 'list') === 'list' ? 'secondary' : 'ghost'"
                            size="sm"
                            :aria-pressed="(props.view ?? 'list') === 'list'"
                            @click="switchView('list')"
                        >
                            {{ t('tasks.list') }}
                        </Button>
                        <Button
                            :variant="props.view === 'board' ? 'secondary' : 'ghost'"
                            size="sm"
                            :aria-pressed="props.view === 'board'"
                            @click="switchView('board')"
                        >
                            {{ t('tasks.board') }}
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-1 rounded-lg border border-border bg-card p-1" role="tablist" :aria-label="t('tasks.scope.aria')">
                <button
                    v-for="tab in scopeTabs"
                    :key="tab.value"
                    type="button"
                    role="tab"
                    :aria-selected="scope === tab.value"
                    class="inline-flex min-h-11 items-center gap-2 rounded-md px-4 text-sm font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-9 sm:px-3"
                    :class="
                        scope === tab.value
                            ? 'bg-secondary text-secondary-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="setScope(tab.value)"
                >
                    {{ tab.label }}
                    <span class="rounded-md bg-background/60 px-1.5 py-0.5 text-[11px] tabular-nums">{{ tab.count }}</span>
                </button>
            </div>

            <div
                v-if="props.scopeCounts.unlinked > 0"
                class="flex flex-col gap-2 rounded-lg border border-warning/30 bg-warning/10 p-3.5 text-sm text-warning-strong sm:flex-row sm:items-center sm:justify-between"
            >
                <p>{{ t('tasks.scope.unlinkedNotice', { n: props.scopeCounts.unlinked }) }}</p>
                <Button v-if="scope !== 'all'" size="sm" variant="outline" @click="setScope('all')">
                    {{ t('tasks.scope.viewAll') }}
                </Button>
            </div>

            <StatStrip
                :items="[
                    { label: t('tasks.stats.total'), value: props.stats.total },
                    { label: t('tasks.stats.open'), value: props.stats.open },
                    { label: t('tasks.stats.overdue'), value: props.stats.overdue, tone: props.stats.overdue > 0 ? 'danger' : 'default' },
                    { label: t('tasks.stats.done'), value: props.stats.done, tone: 'success' },
                ]"
            />

            <form class="space-y-3" @submit.prevent="applyFilters">
                <div class="flex flex-col gap-2 sm:flex-row">
                    <div class="relative min-w-0 flex-1">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input id="task-search" v-model="filters.search" :placeholder="t('tasks.searchPlaceholder')" class="h-10 pl-9" />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="flex-1 sm:flex-none"
                            :aria-expanded="showFilters"
                            @click="showFilters = !showFilters"
                        >
                            <SlidersHorizontal class="size-4" aria-hidden="true" />
                            {{ t('common.filter') }}
                            <span v-if="activeFilterCount" class="rounded-md bg-primary/10 px-1.5 text-[11px] font-semibold text-primary">{{
                                activeFilterCount
                            }}</span>
                        </Button>
                        <Button type="submit" class="flex-1 sm:flex-none">
                            <Search class="size-4" aria-hidden="true" />
                            {{ t('common.search') }}
                        </Button>
                    </div>
                </div>

                <div
                    v-if="showFilters"
                    class="fixed inset-0 z-40 bg-slate-950/55 backdrop-blur-[2px] md:hidden"
                    aria-hidden="true"
                    @click="showFilters = false"
                />
                <div
                    v-show="showFilters"
                    class="rounded-xl border border-border/80 bg-surface p-4 max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-50 max-md:max-h-[88dvh] max-md:overflow-y-auto max-md:rounded-b-none max-md:rounded-t-3xl max-md:border-x-0 max-md:border-b-0 max-md:p-5 max-md:pb-[calc(1.25rem+env(safe-area-inset-bottom))] max-md:shadow-popover md:p-5"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-border md:hidden" aria-hidden="true" />
                    <div class="mb-4 flex items-center justify-between md:hidden">
                        <h2 class="text-base font-semibold">{{ t('common.filter') }}</h2>
                        <button
                            type="button"
                            class="-mr-1 inline-flex size-10 items-center justify-center rounded-md text-muted-foreground active:bg-accent"
                            :aria-label="t('common.close')"
                            @click="showFilters = false"
                        >
                            <X class="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="space-y-1.5">
                            <Label for="task-status">{{ t('tasks.status') }}</Label>
                            <Select id="task-status" v-model="filters.status">
                                <option value="">{{ t('tasks.filters.statusAll') }}</option>
                                <option v-for="(label, value) in actionStatusLabels" :key="value" :value="value">{{ label }}</option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="task-priority">{{ t('tasks.priority') }}</Label>
                            <Select id="task-priority" v-model="filters.priority">
                                <option value="">{{ t('tasks.priorityFilterAll') }}</option>
                                <option v-for="(label, value) in actionPriorityLabels" :key="value" :value="value">{{ label }}</option>
                            </Select>
                        </div>

                        <div v-if="canAssign" class="space-y-1.5">
                            <Label for="task-pic">{{ t('tasks.pic') }}</Label>
                            <Select id="task-pic" v-model="filters.pic">
                                <option value="">{{ t('tasks.filters.picAll') }}</option>
                                <option v-for="user in props.users" :key="user.id" :value="String(user.id)">
                                    {{ user.name }}{{ user.job_title ? ` · ${user.job_title}` : '' }}
                                </option>
                            </Select>
                        </div>

                        <div v-if="canAssign" class="space-y-1.5">
                            <Label for="task-division">{{ t('tasks.filters.division') }}</Label>
                            <Select id="task-division" v-model="filters.division">
                                <option value="">{{ t('tasks.filters.divisionAll') }}</option>
                                <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                    {{ division.name }}
                                </option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="task-overdue">{{ t('tasks.filters.due') }}</Label>
                            <Select id="task-overdue" v-model="filters.overdue">
                                <option value="">{{ t('tasks.filters.dueAll') }}</option>
                                <option value="1">{{ t('tasks.filters.dueOverdue') }}</option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="task-owner">{{ t('tasks.owner') }}</Label>
                            <Select id="task-owner" v-model="filters.owner">
                                <option value="">{{ t('tasks.filters.ownerAll') }}</option>
                                <option value="1">{{ t('tasks.filters.ownerHas') }}</option>
                                <option value="0">{{ t('tasks.filters.ownerNone') }}</option>
                            </Select>
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-border/60 pt-4 max-md:sticky max-md:bottom-0 max-md:-mx-5 max-md:bg-surface max-md:px-5 max-md:pb-1"
                    >
                        <Button type="button" variant="outline" @click="resetFilters">
                            <RotateCcw class="size-4" aria-hidden="true" />
                            {{ t('tasks.filters.reset') }}
                        </Button>
                        <Button type="submit">
                            <Search class="size-4" aria-hidden="true" />
                            {{ t('tasks.filters.apply') }}
                        </Button>
                    </div>
                </div>
            </form>

            <EmptyState
                v-if="(props.view ?? 'list') !== 'board' && props.items.data.length === 0"
                :icon="ListChecks"
                :title="emptyCopy.title"
                :description="emptyCopy.body"
            >
                <div class="flex flex-wrap justify-center gap-2">
                    <Button variant="outline" @click="resetFilters">{{ t('tasks.emptyReset') }}</Button>
                    <Button v-if="scope === 'mine'" variant="outline" @click="setScope('all')">{{ t('tasks.scope.viewAll') }}</Button>
                    <Button as-child>
                        <Link :href="route('meetings.index')">{{ t('tasks.emptyOpen') }}</Link>
                    </Button>
                </div>
            </EmptyState>

            <template v-else-if="(props.view ?? 'list') !== 'board'">
                <div v-if="selectedIds.length > 0" class="flex flex-wrap items-center gap-2 rounded-md border border-border/80 bg-surface p-3">
                    <p class="mr-auto text-sm font-medium">{{ t('tasks.bulkSelected', { n: selectedIds.length }) }}</p>
                    <Select v-model="bulkStatus" class="h-9 w-40 text-xs" :aria-label="t('tasks.bulkStatus')">
                        <option value="">{{ t('tasks.bulkStatusPlaceholder') }}</option>
                        <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                        <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                        <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                        <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                    </Select>
                    <Button type="button" :disabled="!bulkStatus" :loading="bulkProcessing" @click="applyBulkStatus">{{
                        t('tasks.bulkApply')
                    }}</Button>
                    <Button type="button" variant="ghost" @click="selectedIds = []">{{ t('tasks.bulkClear') }}</Button>
                </div>

                <div class="hidden overflow-x-auto rounded-lg border border-border/80 bg-card 2xl:block">
                    <table class="w-full min-w-[1000px] text-sm">
                        <thead class="border-b border-border/60 text-left">
                            <tr class="text-xs font-medium text-subtle-foreground">
                                <th class="w-10 p-3">
                                    <input
                                        type="checkbox"
                                        class="size-4 rounded border-input accent-primary"
                                        :checked="allSelected"
                                        :aria-label="t('tasks.selectAll')"
                                        @change="toggleAll"
                                    />
                                </th>
                                <th class="p-3">{{ t('tasks.table.task') }}</th>
                                <th class="p-3">{{ t('tasks.notulen') }}</th>
                                <th class="p-3">{{ t('tasks.pic') }}</th>
                                <th class="p-3">{{ t('tasks.due') }}</th>
                                <th class="p-3">{{ t('tasks.response') }}</th>
                                <th class="p-3">{{ t('tasks.status') }}</th>
                                <th class="p-3">Tracko</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            <tr v-for="task in props.items.data" :key="task.id" class="transition-colors hover:bg-muted/20">
                                <td class="p-3">
                                    <input
                                        v-model="selectedIds"
                                        type="checkbox"
                                        :value="task.id"
                                        class="size-4 rounded border-input accent-primary"
                                        :aria-label="t('tasks.table.selectTask', { title: taskTitle(task) })"
                                    />
                                </td>
                                <td class="p-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="font-medium leading-snug">{{ taskTitle(task) }}</p>
                                        <PriorityBadge :value="task.priority" />
                                        <Lock v-if="task.is_encrypted" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                    </div>
                                    <p class="mt-0.5 text-xs text-muted-foreground">{{ task.division?.name ?? t('tasks.table.noDivision') }}</p>
                                    <Button size="sm" variant="ghost" class="mt-1 h-7 px-2 text-xs" @click="openFeedback(task)">
                                        <MessageSquare class="size-3.5" aria-hidden="true" />
                                        {{ t('tasks.table.responses', { n: task.feedback?.length ?? 0 }) }}
                                    </Button>
                                </td>
                                <td class="p-3">
                                    <Link v-if="task.meeting" :href="route('meetings.show', task.meeting.id)" class="text-primary hover:underline">
                                        {{ task.meeting.title }}
                                    </Link>
                                    <span v-else>-</span>
                                </td>
                                <td class="p-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span>{{ task.pic?.name ?? task.pic_name ?? task.division?.name ?? t('tasks.table.noOwner') }}</span>
                                        <RoleBadge v-if="task.pic" :job-title="task.pic.job_title" :role="task.pic.role" />
                                        <Badge v-if="!task.pic_id && task.pic_name" variant="warning">
                                            {{ t('tasks.table.picUnlinked') }}
                                        </Badge>
                                    </div>
                                    <Button
                                        v-if="!task.pic_id && task.pic_name && props.canUpdate"
                                        size="sm"
                                        variant="outline"
                                        class="mt-1 h-7 px-2 text-xs"
                                        @click="openLinkPic(task)"
                                    >
                                        <UserPlus class="size-3.5" aria-hidden="true" />
                                        {{ t('tasks.table.linkPic') }}
                                    </Button>
                                </td>
                                <td class="p-3">
                                    <div class="space-y-1">
                                        <span :class="task.is_overdue ? 'font-medium text-destructive-strong' : ''">{{
                                            formatDate(task.due_date)
                                        }}</span>
                                        <Badge v-if="task.is_overdue" variant="danger" class="gap-1">
                                            <AlertTriangle class="size-3" aria-hidden="true" />
                                            {{ t('tasks.overdueBadge', { value: overdueText(task.overdue_hours) }) }}
                                        </Badge>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <div class="space-y-1">
                                        <span
                                            v-if="task.response_time_hours !== null && task.response_time_hours !== undefined"
                                            class="text-xs font-medium"
                                        >
                                            {{ t('quickNotes.composer.hours', { n: task.response_time_hours }) }}
                                        </span>
                                        <span v-else class="text-xs text-muted-foreground">{{ t('tasks.table.noResponse') }}</span>
                                        <p
                                            class="text-[11px]"
                                            :class="task.is_response_overdue ? 'font-medium text-destructive-strong' : 'text-muted-foreground'"
                                        >
                                            {{ t('tasks.table.responseDue') }}:
                                            {{
                                                task.response_due_at
                                                    ? formatDateTime(task.response_due_at)
                                                    : t('quickNotes.composer.hours', { n: task.response_hours ?? 24 })
                                            }}
                                        </p>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <div class="space-y-1">
                                        <Select
                                            v-if="canEdit(task)"
                                            :model-value="task.status"
                                            class="h-8 text-xs"
                                            :aria-label="t('tasks.table.statusAria')"
                                            @update:model-value="updateStatus(task, $event)"
                                        >
                                            <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                                            <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                                            <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                                            <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                                        </Select>
                                        <StatusBadge v-else kind="action" :value="task.status" />
                                        <p v-if="task.status_changed_at" class="text-[11px] leading-4 text-muted-foreground">
                                            {{
                                                task.status_changed_by
                                                    ? t('tasks.lastChanged', {
                                                          name: task.status_changed_by.name,
                                                          when: formatDateTime(task.status_changed_at),
                                                      })
                                                    : t('tasks.lastChangedUnknown', { when: formatDateTime(task.status_changed_at) })
                                            }}
                                        </p>
                                        <p v-else class="text-[11px] leading-4 text-muted-foreground">{{ t('tasks.statusInitial') }}</p>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <TrackoAssignButton v-if="canAssign && props.canUpdate && task.meeting?.confidentiality !== 'secret' && !task.is_encrypted" :task="task" compact />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="space-y-2 2xl:hidden">
                    <div v-for="task in props.items.data" :key="task.id" class="rounded-lg border border-border/80 bg-card p-3">
                        <div class="flex items-start gap-3">
                            <input
                                v-model="selectedIds"
                                type="checkbox"
                                :value="task.id"
                                class="mt-1 size-4 shrink-0 rounded border-input accent-primary"
                                :aria-label="t('tasks.table.selectTask', { title: taskTitle(task) })"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="font-medium leading-snug">{{ taskTitle(task) }}</p>
                                    <PriorityBadge :value="task.priority" />
                                    <Lock v-if="task.is_encrypted" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                </div>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ task.division?.name ?? t('tasks.table.noDivision') }}</p>
                            </div>
                            <Badge v-if="task.is_overdue" variant="danger" class="gap-1">
                                <AlertTriangle class="size-3" aria-hidden="true" />
                                {{ t('tasks.overdueBadge', { value: overdueText(task.overdue_hours) }) }}
                            </Badge>
                        </div>

                        <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">{{ t('tasks.card.picOwner') }}</p>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="font-medium">
                                        {{ task.pic?.name ?? task.pic_name ?? task.division?.name ?? t('tasks.table.noOwner') }}
                                    </p>
                                    <RoleBadge v-if="task.pic" :job-title="task.pic.job_title" :role="task.pic.role" />
                                    <Badge v-if="!task.pic_id && task.pic_name" variant="warning">
                                        {{ t('tasks.table.picUnlinked') }}
                                    </Badge>
                                </div>
                                <Button
                                    v-if="!task.pic_id && task.pic_name && props.canUpdate"
                                    size="sm"
                                    variant="outline"
                                    class="mt-1 h-7 px-2 text-xs"
                                    @click="openLinkPic(task)"
                                >
                                    <UserPlus class="size-3.5" aria-hidden="true" />
                                    {{ t('tasks.table.linkPic') }}
                                </Button>
                            </div>
                            <div>
                                <p class="text-muted-foreground">{{ t('tasks.card.due') }}</p>
                                <p :class="task.is_overdue ? 'font-medium text-destructive-strong' : 'font-medium'">
                                    {{ formatDate(task.due_date) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">{{ t('tasks.card.responseTime') }}</p>
                                <p class="font-medium">
                                    {{
                                        task.response_time_hours !== null && task.response_time_hours !== undefined
                                            ? t('quickNotes.composer.hours', { n: task.response_time_hours })
                                            : t('tasks.card.noResponse')
                                    }}
                                </p>
                                <p class="mt-0.5" :class="task.is_response_overdue ? 'font-medium text-destructive-strong' : 'text-muted-foreground'">
                                    {{ t('tasks.card.responseDue') }}:
                                    {{
                                        task.response_due_at
                                            ? formatDateTime(task.response_due_at)
                                            : t('quickNotes.composer.hours', { n: task.response_hours ?? 24 })
                                    }}
                                </p>
                            </div>
                        </div>

                        <Link
                            v-if="task.meeting"
                            :href="route('meetings.show', task.meeting.id)"
                            class="mt-2 block truncate text-xs text-primary hover:underline"
                        >
                            {{ task.meeting.title }}
                        </Link>

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <Button size="sm" variant="outline" class="h-8 text-xs" @click="openFeedback(task)">
                                <MessageSquare class="size-3.5" aria-hidden="true" />
                                {{ t('tasks.table.responses', { n: task.feedback?.length ?? 0 }) }}
                            </Button>
                            <TrackoAssignButton v-if="canAssign && props.canUpdate && task.meeting?.confidentiality !== 'secret' && !task.is_encrypted" :task="task" compact />
                            <Select
                                v-if="canEdit(task)"
                                :model-value="task.status"
                                class="h-8 text-xs"
                                :aria-label="t('tasks.table.statusAria')"
                                @update:model-value="updateStatus(task, $event)"
                            >
                                <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                                <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                                <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                                <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                            </Select>
                            <StatusBadge v-else kind="action" :value="task.status" />
                        </div>
                        <p v-if="task.status_changed_at" class="mt-2 text-[11px] leading-4 text-muted-foreground">
                            {{
                                task.status_changed_by
                                    ? t('tasks.lastChanged', {
                                          name: task.status_changed_by.name,
                                          when: formatDateTime(task.status_changed_at),
                                      })
                                    : t('tasks.lastChangedUnknown', { when: formatDateTime(task.status_changed_at) })
                            }}
                        </p>
                        <p v-else class="mt-2 text-[11px] leading-4 text-muted-foreground">{{ t('tasks.statusInitial') }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-muted-foreground">
                        {{ t('tasks.showing', { from: props.items.from ?? 0, to: props.items.to ?? 0, total: props.items.total }) }}
                    </p>
                    <Pagination :links="props.items.links" />
                </div>
            </template>

            <div v-if="props.view === 'board'" class="grid gap-3 lg:grid-cols-4">
                <div v-for="column in boardColumns" :key="column.key" class="space-y-2">
                    <div class="flex items-center justify-between rounded-md bg-muted/50 px-3 py-2 text-sm font-medium">
                        <span>{{ column.label }}</span>
                        <span class="text-xs tabular-nums text-muted-foreground">{{ props.board?.[column.key]?.length ?? 0 }}</span>
                    </div>
                    <div class="space-y-2">
                        <div
                            v-for="task in props.board?.[column.key] ?? []"
                            :key="task.id"
                            class="rounded-md border border-border/80 bg-card p-3 text-sm"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-medium leading-snug">{{ taskTitle(task) }}</p>
                                <Badge v-if="task.is_overdue" variant="danger" class="gap-1" :aria-label="t('tasks.stats.overdue')">
                                    <AlertTriangle class="size-3" aria-hidden="true" />
                                </Badge>
                            </div>
                            <p class="mt-1 truncate text-xs text-muted-foreground">{{ task.meeting?.title }}</p>
                            <div class="mt-2 flex items-center justify-between gap-2 text-xs">
                                <span class="truncate">{{ task.pic?.name ?? task.pic_name ?? task.division?.name ?? t('tasks.table.noOwner') }}</span>
                                <span :class="task.is_overdue ? 'font-medium text-destructive-strong' : ''">{{ formatDate(task.due_date) }}</span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span>
                                    {{ t('tasks.card.responseTime') }}:
                                    {{
                                        task.response_time_hours !== null && task.response_time_hours !== undefined
                                            ? t('quickNotes.composer.hours', { n: task.response_time_hours })
                                            : t('tasks.table.noResponse')
                                    }}
                                </span>
                                <span :class="task.is_response_overdue ? 'font-medium text-destructive-strong' : ''">
                                    {{ t('tasks.card.responseDue') }}:
                                    {{
                                        task.response_due_at
                                            ? formatDateTime(task.response_due_at)
                                            : t('quickNotes.composer.hours', { n: task.response_hours ?? 24 })
                                    }}
                                </span>
                                <span v-if="task.is_overdue" class="font-medium text-destructive-strong">
                                    {{ t('tasks.overdueBadge', { value: overdueText(task.overdue_hours) }) }}
                                </span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <Button size="sm" variant="ghost" class="h-7 px-2 text-xs" @click="openFeedback(task)">
                                    <MessageSquare class="size-3.5" aria-hidden="true" />
                                    {{ t('tasks.table.responses', { n: task.feedback?.length ?? 0 }) }}
                                </Button>
                            <TrackoAssignButton v-if="canAssign && props.canUpdate && task.meeting?.confidentiality !== 'secret' && !task.is_encrypted" :task="task" compact />
                            </div>
                            <Select
                                v-if="canEdit(task)"
                                :model-value="task.status"
                                class="mt-2 h-8 text-xs"
                                :aria-label="t('tasks.table.statusAria')"
                                @update:model-value="updateStatus(task, $event)"
                            >
                                <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                                <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                                <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                                <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                            </Select>
                            <StatusBadge v-else kind="action" :value="task.status" class="mt-2" />
                        </div>
                        <p
                            v-if="(props.board?.[column.key]?.length ?? 0) === 0"
                            class="rounded-md border border-dashed border-border p-3 text-center text-xs text-muted-foreground"
                        >
                            {{ t('tasks.boardEmpty') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <ActionItemFeedbackDialog
            :open="feedbackTaskId !== null"
            :task="selectedFeedbackTask"
            :can-respond="selectedFeedbackTask ? canRespond(selectedFeedbackTask) : false"
            :pending-status="feedbackPendingStatus"
            @update:open="
                (open) => {
                    if (!open) {
                        feedbackTaskId = null;
                        feedbackPendingStatus = null;
                    }
                }
            "
        />

        <Dialog v-model:open="linkPicOpen">
            <DialogContent class="sm:max-w-md">
                <form class="space-y-4" @submit.prevent="submitLinkPic">
                    <DialogHeader>
                        <DialogTitle>{{ t('tasks.linkPic.title') }}</DialogTitle>
                        <DialogDescription>
                            {{ t('tasks.linkPic.description', { name: linkPicTask?.pic_name ?? '-' }) }}
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-1.5">
                        <Label for="link-pic-user">{{ t('tasks.linkPic.user') }}</Label>
                        <Select id="link-pic-user" v-model="linkPicForm.pic_id">
                            <option value="">{{ t('tasks.linkPic.placeholder') }}</option>
                            <option v-for="user in props.users" :key="user.id" :value="String(user.id)">
                                {{ user.name }}{{ user.job_title ? ` · ${user.job_title}` : '' }}
                            </option>
                        </Select>
                        <p v-if="linkPicForm.errors.pic_id" class="text-xs font-medium text-destructive">{{ linkPicForm.errors.pic_id }}</p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="linkPicOpen = false">{{ t('common.cancel') }}</Button>
                        <Button type="submit" :loading="linkPicForm.processing" :disabled="!linkPicForm.pic_id">
                            <UserPlus class="size-4" />
                            {{ t('tasks.linkPic.submit') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
