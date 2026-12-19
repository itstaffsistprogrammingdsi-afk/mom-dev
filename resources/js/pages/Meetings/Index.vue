<script setup lang="ts">
import DocumentTypeBadge from '@/components/DocumentTypeBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { documentTypeLabels, formatDateTime, meetingTypeLabels, statusLabels } from '@/lib/labels';
import { fetchPresence, type PresenceUser } from '@/lib/presence';
import { type BreadcrumbItem, type Division, type Location, type Meeting } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bookmark, FileText, Plus, RotateCcw, Search, SlidersHorizontal, Trash2, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    meetings: Paginated<Meeting>;
    filters: Record<string, string | null>;
    divisions: Division[];
    locations: Location[];
    topics: { id: number; name: string }[];
    documentTypes: { value: string; label: string }[];
    canCreate: boolean;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('nav.documents'), href: '/notulen' }]);

function dateParts(value?: string | null): { day: string; month: string } {
    if (!value) {
        return { day: '--', month: '-' };
    }

    const date = new Date(value);

    return {
        day: new Intl.DateTimeFormat(locale.value, { day: '2-digit' }).format(date),
        month: new Intl.DateTimeFormat(locale.value, { month: 'short' }).format(date),
    };
}

const filters = reactive({
    search: props.filters.search ?? '',
    scope: props.filters.scope ?? 'all',
    division: props.filters.division ?? '',
    location_id: props.filters.location_id ?? '',
    topic: props.filters.topic ?? '',
    status: props.filters.status ?? '',
    type: props.filters.type ?? '',
    document_type: props.filters.document_type ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const isLoading = ref(false);
const showFilters = ref(false);
const toast = useToast();
const { t, locale } = useI18n();

const presences = ref<Record<string, PresenceUser[]>>({});
let presenceTimer: ReturnType<typeof setInterval> | null = null;

async function refreshPresence() {
    if (document.visibilityState !== 'visible') {
        return;
    }

    presences.value = await fetchPresence(props.meetings.data.map((meeting) => meeting.id));
}

function presenceFor(meetingId: number): PresenceUser[] {
    return presences.value[String(meetingId)] ?? [];
}

function presenceSummary(meetingId: number): string {
    const list = presenceFor(meetingId);

    if (list.length === 0) {
        return '';
    }

    const names = list
        .slice(0, 3)
        .map((user) => (user.is_self ? t('presence.you') : user.name))
        .join(', ');
    const more = list.length > 3 ? ` +${list.length - 3}` : '';
    const editing = list.some((user) => user.status === 'editing');

    return t('presence.activeUsers', {
        names: `${names}${more}`,
        activity: editing ? t('presence.editing') : t('presence.viewing'),
    });
}

function handlePresenceVisibility() {
    if (document.visibilityState === 'visible') {
        void refreshPresence();
    }
}

watch(
    () => props.meetings.data.map((meeting) => meeting.id),
    () => void refreshPresence(),
);

onMounted(() => {
    void refreshPresence();
    presenceTimer = setInterval(() => void refreshPresence(), 10_000);
    document.addEventListener('visibilitychange', handlePresenceVisibility);
});

onBeforeUnmount(() => {
    if (presenceTimer) {
        clearInterval(presenceTimer);
    }

    document.removeEventListener('visibilitychange', handlePresenceVisibility);
});

const scopeTabs = computed(() => [
    {
        value: 'all',
        label: t('meetings.scope.all'),
        description: t('meetings.scope.allDescription'),
    },
    {
        value: 'involved',
        label: t('meetings.scope.involved'),
        description: t('meetings.scope.involvedDescription'),
    },
    {
        value: 'mine',
        label: t('meetings.scope.mine'),
        description: t('meetings.scope.mineDescription'),
    },
]);

const activeScope = computed(() => scopeTabs.value.find((tab) => tab.value === filters.scope) ?? scopeTabs.value[0]);

const scopeEmptyCopy = computed(() => {
    if (filters.scope === 'involved') {
        return {
            title: t('meetings.emptyScope.involved'),
            body: t('meetings.emptyScope.involvedBody'),
        };
    }

    if (filters.scope === 'mine') {
        return {
            title: t('meetings.emptyScope.mine'),
            body: t('meetings.emptyScope.mineBody'),
        };
    }

    return {
        title: t('meetings.emptyScope.all'),
        body: t('meetings.emptyScope.allBody'),
    };
});

function setScope(value: string) {
    if (filters.scope === value) {
        return;
    }

    filters.scope = value;
    applyFilters();
}

const activeFilterCount = computed(() => {
    return ['division', 'location_id', 'topic', 'status', 'type', 'document_type', 'from', 'to'].filter((key) => filters[key as keyof typeof filters]).length;
});

function toDateInputValue(date: Date): string {
    const copy = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

    return copy.toISOString().slice(0, 10);
}

function setDateRange(days: number) {
    const to = new Date();
    const from = new Date();
    from.setDate(to.getDate() - days);
    filters.from = toDateInputValue(from);
    filters.to = toDateInputValue(to);
    applyFilters();
}

function clearDateRange() {
    filters.from = '';
    filters.to = '';
    applyFilters();
}

interface FilterPreset {
    id: string;
    name: string;
    filters: Record<string, string>;
}

const presetStorageKey = 'mom.meeting-filter-presets';

function loadPresets(): FilterPreset[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.localStorage.getItem(presetStorageKey);

        return raw ? (JSON.parse(raw) as FilterPreset[]) : [];
    } catch {
        return [];
    }
}

const presets = ref<FilterPreset[]>(loadPresets());
const presetDialogOpen = ref(false);
const presetName = ref('');

function persistPresets() {
    if (typeof window === 'undefined') {
        return;
    }

    window.localStorage.setItem(presetStorageKey, JSON.stringify(presets.value));
}

function savePreset() {
    const name = presetName.value.trim();

    if (!name) {
        return;
    }

    presets.value = [...presets.value, { id: `${Date.now()}`, name, filters: { ...filters } }];
    persistPresets();
    presetName.value = '';
    toast.success(t('meetings.presets.savedTitle'), name);
}

function applyPreset(preset: FilterPreset) {
    Object.assign(filters, { search: '', division: '', location_id: '', topic: '', status: '', type: '', document_type: '', from: '', to: '' }, preset.filters);
    presetDialogOpen.value = false;
    applyFilters();
}

function deletePreset(id: string) {
    const removed = presets.value.find((preset) => preset.id === id);
    presets.value = presets.value.filter((preset) => preset.id !== id);
    persistPresets();

    if (!removed) {
        return;
    }

    toast.push({
        title: t('meetings.presets.deletedTitle'),
        description: removed.name,
        variant: 'neutral',
        actionLabel: t('common.undo'),
        onAction: () => {
            presets.value = [...presets.value, removed];
            persistPresets();
        },
    });
}

type FilterKey = keyof typeof filters;

const activeFilterChips = computed<{ key: FilterKey; label: string }[]>(() => {
    const chips: { key: FilterKey; label: string }[] = [];

    if (filters.search) {
        chips.push({ key: 'search', label: `${t('common.search')}: ${filters.search}` });
    }

    if (filters.division) {
        const division = props.divisions.find((item) => String(item.id) === filters.division);
        chips.push({ key: 'division', label: `${t('meetings.filters.division')}: ${division?.name ?? filters.division}` });
    }

    if (filters.location_id) {
        const location = props.locations.find((item) => String(item.id) === filters.location_id);
        chips.push({ key: 'location_id', label: `${t('meetings.filters.location')}: ${location?.name ?? filters.location_id}` });
    }

    if (filters.topic) {
        const topic = props.topics.find((item) => String(item.id) === filters.topic);
        chips.push({ key: 'topic', label: `${t('meetings.filters.topic')}: #${topic?.name ?? filters.topic}` });
    }

    if (filters.document_type) {
        chips.push({
            key: 'document_type',
            label: `${t('meetings.filters.documentType')}: ${documentTypeLabels[filters.document_type] ?? filters.document_type}`,
        });
    }

    if (filters.type) {
        chips.push({ key: 'type', label: `${t('meetings.filters.meetingType')}: ${meetingTypeLabels[filters.type] ?? filters.type}` });
    }

    if (filters.status) {
        chips.push({ key: 'status', label: `${t('meetings.filters.status')}: ${statusLabels[filters.status] ?? filters.status}` });
    }

    if (filters.from) {
        chips.push({ key: 'from', label: `${t('meetings.filters.from')}: ${filters.from}` });
    }

    if (filters.to) {
        chips.push({ key: 'to', label: `${t('meetings.filters.to')}: ${filters.to}` });
    }

    return chips;
});

function clearFilter(key: FilterKey) {
    filters[key] = '';
    applyFilters();
}

function applyFilters() {
    showFilters.value = false;
    isLoading.value = true;
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value !== null && value !== undefined));
    router.get(route('meetings.index'), params, {
        preserveState: true,
        replace: true,
        only: ['meetings', 'filters'],
        onFinish: () => (isLoading.value = false),
    });
}

function resetFilters() {
    const previous = { ...filters };

    Object.assign(filters, {
        search: '',
        division: '',
        location_id: '',
        topic: '',
        status: '',
        type: '',
        document_type: '',
        from: '',
        to: '',
    });

    toast.push({
        title: t('meetings.presets.resetTitle'),
        description: t('meetings.presets.resetBody'),
        variant: 'info',
        actionLabel: t('common.undo'),
        onAction: () => {
            Object.assign(filters, previous);
            applyFilters();
        },
    });

    applyFilters();
}
</script>

<template>
    <Head :title="t('meetings.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="t('meetings.title')" :description="t('meetings.description')">
                <template #actions>
                    <div class="hidden items-center gap-2 md:flex">
                        <Button v-if="props.canCreate" as-child>
                            <Link :href="route('meetings.create')">
                                <Plus class="size-4" aria-hidden="true" />
                                {{ t('meetings.new') }}
                            </Link>
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <section class="rounded-lg border border-border bg-card px-2 py-2">
                <div class="flex flex-wrap gap-1" role="tablist" :aria-label="t('meetings.scope.aria')">
                    <button
                        v-for="tab in scopeTabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="filters.scope === tab.value"
                        :title="tab.description"
                        class="inline-flex min-h-11 items-center rounded-md px-4 text-sm font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-9 sm:px-3"
                        :class="
                            filters.scope === tab.value
                                ? 'bg-secondary text-secondary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="setScope(tab.value)"
                    >
                        {{ tab.label }}
                    </button>
                </div>
                <p class="px-2 pt-2 text-xs leading-5 text-muted-foreground">{{ activeScope.description }}</p>
            </section>

            <form class="space-y-3" @submit.prevent="applyFilters">
                <div class="flex flex-col gap-2 sm:flex-row">
                    <div class="relative min-w-0 flex-1">
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="meeting-search"
                            v-model="filters.search"
                            type="search"
                            :placeholder="t('common.searchPlaceholder')"
                            class="h-10 pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden"
                        />
                        <button
                            v-if="filters.search"
                            type="button"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="t('common.removeKeyword')"
                            @click="filters.search = ''"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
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
                        <Button type="button" variant="outline" class="flex-1 sm:flex-none" @click="presetDialogOpen = true">
                            <Bookmark class="size-4" aria-hidden="true" />
                            {{ t('meetings.filters.preset') }}
                        </Button>
                        <Button type="submit" variant="outline" class="flex-1 sm:flex-none">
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
                            <Label for="filter-division">{{ t('meetings.filters.division') }}</Label>
                            <Select id="filter-division" v-model="filters.division">
                                <option value="">{{ t('meetings.filters.allDivisions') }}</option>
                                <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                    {{ division.name }}
                                </option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="filter-location">{{ t('meetings.filters.location') }}</Label>
                            <Select id="filter-location" v-model="filters.location_id">
                                <option value="">{{ t('meetings.filters.allLocations') }}</option>
                                <option v-for="location in props.locations" :key="location.id" :value="String(location.id)">
                                    {{ location.name }}
                                </option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="filter-topic">{{ t('meetings.filters.topic') }}</Label>
                            <Select id="filter-topic" v-model="filters.topic">
                                <option value="">{{ t('meetings.filters.allTopics') }}</option>
                                <option v-for="topic in props.topics" :key="topic.id" :value="String(topic.id)">#{{ topic.name }}</option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="filter-document-type">{{ t('meetings.filters.documentType') }}</Label>
                            <Select id="filter-document-type" v-model="filters.document_type">
                                <option value="">{{ t('meetings.filters.allTypes') }}</option>
                                <option v-for="type in props.documentTypes" :key="type.value" :value="type.value">
                                    {{ documentTypeLabels[type.value] ?? type.label }}
                                </option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="filter-meeting-type">{{ t('meetings.filters.meetingType') }}</Label>
                            <Select id="filter-meeting-type" v-model="filters.type">
                                <option value="">{{ t('meetings.filters.allMeetingTypes') }}</option>
                                <option v-for="(label, value) in meetingTypeLabels" :key="value" :value="value">{{ label }}</option>
                            </Select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="filter-status">{{ t('meetings.filters.status') }}</Label>
                            <Select id="filter-status" v-model="filters.status">
                                <option value="">{{ t('meetings.filters.allStatuses') }}</option>
                                <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
                            </Select>
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label>{{ t('meetings.filters.dateRange') }}</Label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <Input v-model="filters.from" type="date" :aria-label="t('meetings.filters.from')" />
                                <Input v-model="filters.to" type="date" :aria-label="t('meetings.filters.to')" />
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                <button
                                    type="button"
                                    class="inline-flex items-center rounded-lg bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                    @click="setDateRange(6)"
                                >
                                    {{ t('meetings.filters.last7') }}
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center rounded-lg bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                    @click="setDateRange(29)"
                                >
                                    {{ t('meetings.filters.last30') }}
                                </button>
                                <button
                                    v-if="filters.from || filters.to"
                                    type="button"
                                    class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium text-primary transition-colors duration-fast hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11"
                                    @click="clearDateRange"
                                >
                                    {{ t('meetings.filters.clearDate') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-border/60 pt-4 max-md:sticky max-md:bottom-0 max-md:-mx-5 max-md:bg-surface max-md:px-5 max-md:pb-1"
                    >
                        <Button type="button" variant="outline" @click="resetFilters">{{ t('common.reset') }}</Button>
                        <Button type="submit">
                            <Search class="size-4" aria-hidden="true" />
                            {{ t('meetings.filters.apply') }}
                        </Button>
                    </div>
                </div>
            </form>

            <div v-if="activeFilterChips.length" class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-medium text-subtle-foreground">{{ t('meetings.activeFilters') }}</span>
                <button
                    v-for="chip in activeFilterChips"
                    :key="chip.key"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-surface px-2.5 py-1 text-xs text-secondary-foreground transition-colors duration-fast ease-out-soft hover:border-primary/30 hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40"
                    :aria-label="t('common.removeFilter', { label: chip.label })"
                    @click="clearFilter(chip.key)"
                >
                    {{ chip.label }}
                    <X class="size-3" aria-hidden="true" />
                </button>
                <Button variant="ghost" size="sm" @click="resetFilters">{{ t('meetings.removeAll') }}</Button>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-foreground">{{ activeScope.label }}</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{
                            activeFilterChips.length
                                ? t('meetings.countFiltered', { n: props.meetings.total })
                                : t('meetings.count', { n: props.meetings.total })
                        }}
                    </p>
                </div>
            </div>

            <div
                v-if="isLoading"
                class="overflow-hidden rounded-lg border border-border bg-card"
                aria-busy="true"
                :aria-label="t('common.loadingDocuments')"
            >
                <div v-for="index in 3" :key="index" class="flex items-center gap-4 border-b border-border/60 p-4 last:border-b-0">
                    <Skeleton class="size-10 shrink-0 rounded-md" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <Skeleton class="h-4 w-2/3" />
                        <Skeleton class="h-3 w-1/2" />
                    </div>
                    <Skeleton class="h-5 w-16 rounded-full" />
                </div>
            </div>

            <EmptyState
                v-else-if="props.meetings.data.length === 0"
                :icon="FileText"
                :title="scopeEmptyCopy.title"
                :description="scopeEmptyCopy.body"
            >
                <div class="flex flex-wrap justify-center gap-2">
                    <Button variant="outline" @click="resetFilters">
                        <RotateCcw class="size-4" aria-hidden="true" />
                        {{ t('common.reset') }} {{ t('common.filter').toLowerCase() }}
                    </Button>
                    <Button v-if="props.canCreate" as-child>
                        <Link :href="route('meetings.create')">
                            <Plus class="size-4" aria-hidden="true" />
                            {{ t('meetings.new') }}
                        </Link>
                    </Button>
                </div>
            </EmptyState>

            <div v-else class="overflow-hidden rounded-lg border border-border bg-card" :aria-busy="isLoading">
                <Link
                    v-for="meeting in props.meetings.data"
                    :key="meeting.id"
                    :href="route('meetings.show', meeting.id)"
                    prefetch
                    class="group flex flex-col gap-3 border-b border-border p-4 transition-colors duration-fast ease-ui last:border-b-0 hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring sm:flex-row sm:items-center sm:gap-4 md:p-5"
                >
                    <div class="hidden w-12 shrink-0 flex-col items-center justify-center rounded-md border border-border bg-muted/40 py-2 sm:flex">
                        <span class="text-[11px] font-medium text-muted-foreground">{{ dateParts(meeting.scheduled_at).month }}</span>
                        <span class="text-lg font-semibold leading-6 text-foreground">{{ dateParts(meeting.scheduled_at).day }}</span>
                    </div>

                    <div class="min-w-0 flex-1 space-y-1.5">
                        <p class="truncate font-medium leading-snug text-foreground transition-colors group-hover:text-primary">
                            {{ meeting.title }}
                        </p>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-relaxed text-muted-foreground">
                            <DocumentTypeBadge :type="meeting.document_type" />
                            <span>{{ meetingTypeLabels[meeting.meeting_type] }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ formatDateTime(meeting.scheduled_at) }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ meeting.division?.name ?? 'Tanpa divisi' }}</span>
                            <template v-if="meeting.business_location">
                                <span aria-hidden="true">·</span>
                                <span>{{ meeting.business_location.name }}</span>
                            </template>
                            <span aria-hidden="true">·</span>
                            <span>Notulis: {{ meeting.notetaker_name || meeting.creator?.name || '-' }}</span>
                        </div>
                        <div v-if="presenceFor(meeting.id).length" class="flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                            <span class="inline-flex -space-x-1.5">
                                <span
                                    v-for="active in presenceFor(meeting.id).slice(0, 3)"
                                    :key="active.user_id"
                                    class="relative inline-flex size-5 items-center justify-center rounded-full bg-secondary text-[9px] font-semibold text-secondary-foreground ring-2 ring-card"
                                    :title="active.name"
                                >
                                    {{ active.initials }}
                                    <span
                                        class="absolute -bottom-0.5 -right-0.5 size-2 rounded-full border border-card"
                                        :class="active.status === 'editing' ? 'bg-success' : 'bg-info'"
                                        aria-hidden="true"
                                    ></span>
                                </span>
                            </span>
                            <span class="truncate">{{ presenceSummary(meeting.id) }}</span>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                        <PriorityBadge :value="meeting.priority" />
                        <StatusBadge kind="confidentiality" :value="meeting.confidentiality" />
                        <StatusBadge kind="meeting" :value="meeting.status" />
                    </div>
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    {{ t('common.showing', { from: props.meetings.from ?? 0, to: props.meetings.to ?? 0, total: props.meetings.total }) }}
                </p>
                <Pagination :links="props.meetings.links" />
            </div>
        </div>

        <Dialog v-model:open="presetDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ t('meetings.presets.title') }}</DialogTitle>
                    <DialogDescription>{{ t('meetings.presets.description') }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="preset-name">{{ t('meetings.presets.name') }}</Label>
                        <div class="flex gap-2">
                            <Input
                                id="preset-name"
                                v-model="presetName"
                                :placeholder="t('meetings.presets.placeholder')"
                                @keydown.enter.prevent="savePreset"
                            />
                            <Button type="button" :disabled="!presetName.trim()" @click="savePreset">{{ t('meetings.presets.save') }}</Button>
                        </div>
                    </div>

                    <div v-if="presets.length" class="space-y-2">
                        <p class="text-xs font-medium text-subtle-foreground">{{ t('meetings.presets.saved') }}</p>
                        <div
                            v-for="preset in presets"
                            :key="preset.id"
                            class="flex items-center justify-between gap-2 rounded-md border border-border/70 p-2"
                        >
                            <button
                                type="button"
                                class="min-w-0 flex-1 truncate text-left text-sm font-medium hover:text-primary"
                                @click="applyPreset(preset)"
                            >
                                {{ preset.name }}
                            </button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                :aria-label="t('meetings.presets.delete', { name: preset.name })"
                                @click="deletePreset(preset.id)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>

                    <p v-else class="text-sm text-muted-foreground">{{ t('meetings.presets.empty') }}</p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="presetDialogOpen = false">{{ t('meetings.presets.close') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
