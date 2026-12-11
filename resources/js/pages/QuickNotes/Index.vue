<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import QuickNoteMentionChip from '@/components/QuickNoteMentionChip.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import { can } from '@/lib/permissions';
import type { BreadcrumbItem, Division, QuickNote, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Clock3, MessageSquare, Plus, Search, StickyNote, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const { t } = useI18n();
const page = usePage<SharedData>();
const canCreate = computed(() => can(page.props.auth.user?.permissions, 'quick_notes.create'));

const props = defineProps<{
    notes: Paginated<QuickNote>;
    filters: { scope: string; search: string; division: string };
    divisions: Division[];
    stats: { visible: number; mine: number; pending: number; overdue: number };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('nav.quickNotes'), href: '/quick-notes' }]);

const scope = ref(props.filters.scope ?? 'all');
const search = ref(props.filters.search ?? '');
const division = ref(props.filters.division ?? '');
const isLoading = ref(false);

const tabs = computed(() => [
    {
        value: 'all',
        label: t('quickNotes.index.tabs.all'),
        description: t('quickNotes.index.tabs.allDescription'),
    },
    {
        value: 'mentions',
        label: t('quickNotes.index.tabs.mentions'),
        description: t('quickNotes.index.tabs.mentionsDescription'),
    },
    {
        value: 'mine',
        label: t('quickNotes.index.tabs.mine'),
        description: t('quickNotes.index.tabs.mineDescription'),
    },
]);

const activeTab = computed(() => tabs.value.find((tab) => tab.value === scope.value) ?? tabs.value[0]);

const emptyCopy = computed(() => {
    if (scope.value === 'mentions') {
        return {
            title: t('quickNotes.index.empty.mentionsTitle'),
            body: t('quickNotes.index.empty.mentionsBody'),
        };
    }

    if (scope.value === 'mine') {
        return {
            title: t('quickNotes.index.empty.mineTitle'),
            body: t('quickNotes.index.empty.mineBody'),
        };
    }

    return {
        title: t('quickNotes.index.empty.allTitle'),
        body: t('quickNotes.index.empty.allBody'),
    };
});

function applyFilters() {
    isLoading.value = true;
    router.get(
        route('quick-notes.index'),
        { scope: scope.value, search: search.value || undefined, division: division.value || undefined },
        { preserveState: true, replace: true, onFinish: () => (isLoading.value = false) },
    );
}

function setScope(value: string) {
    scope.value = value;
    applyFilters();
}

function resetSearch() {
    search.value = '';
    applyFilters();
}

function applyDivisionFilter() {
    applyFilters();
}

function pendingMentions(note: QuickNote) {
    return (note.mentions ?? []).filter((mention) => !mention.responded_at).length;
}

function overdueMentions(note: QuickNote) {
    return (note.mentions ?? []).filter((mention) => mention.is_overdue).length;
}
</script>

<template>
    <Head :title="t('quickNotes.index.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="t('quickNotes.index.title')" :description="t('quickNotes.index.description')">
                <template #actions>
                    <div class="hidden items-center gap-2 md:flex">
                        <Button v-if="canCreate" as-child>
                            <Link :href="route('quick-notes.create')">
                                <Plus class="size-4" />
                                {{ t('quickNotes.index.new') }}
                            </Link>
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <section class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4" :aria-label="t('quickNotes.index.statsAria')">
                <div class="rounded-lg border border-border bg-card p-3 sm:p-4">
                    <p class="text-xs text-muted-foreground">{{ t('quickNotes.index.stats.accessible') }}</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.visible }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-3 sm:p-4">
                    <p class="text-xs text-muted-foreground">{{ t('quickNotes.index.stats.mine') }}</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.mine }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-3 sm:p-4">
                    <p class="text-xs text-muted-foreground">{{ t('quickNotes.index.stats.pending') }}</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums">{{ props.stats.pending }}</p>
                </div>
                <div class="rounded-lg border border-border bg-card p-3 sm:p-4">
                    <p class="text-xs text-muted-foreground">{{ t('quickNotes.index.stats.overdue') }}</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums" :class="props.stats.overdue > 0 ? 'text-destructive-strong' : ''">
                        {{ props.stats.overdue }}
                    </p>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 md:flex-row md:items-center md:justify-between">
                <div class="flex flex-wrap gap-1" role="tablist" :aria-label="t('quickNotes.index.tabs.aria')">
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="scope === tab.value"
                        :title="tab.description"
                        class="inline-flex min-h-11 items-center rounded-md px-4 text-sm font-medium transition-colors duration-fast focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-9 sm:px-3"
                        :class="
                            scope === tab.value
                                ? 'bg-secondary text-secondary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="setScope(tab.value)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div class="flex w-full flex-col gap-2 sm:flex-row md:w-auto">
                    <div class="w-full sm:w-48">
                        <label for="quick-note-division" class="sr-only">{{ t('quickNotes.index.filters.division') }}</label>
                        <Select
                            id="quick-note-division"
                            v-model="division"
                            wrapper-class="w-full"
                            :aria-label="t('quickNotes.index.filters.division')"
                            @update:model-value="applyDivisionFilter"
                        >
                            <option value="">{{ t('quickNotes.index.filters.allDivisions') }}</option>
                            <option v-for="item in props.divisions" :key="item.id" :value="String(item.id)">{{ item.name }}</option>
                        </Select>
                    </div>

                    <div class="relative w-full sm:w-64">
                        <label for="quick-note-search" class="sr-only">{{ t('quickNotes.index.filters.search') }}</label>
                        <Search
                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="quick-note-search"
                            v-model="search"
                            type="search"
                            :placeholder="t('quickNotes.index.filters.search')"
                            class="pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden"
                            @keydown.enter.prevent="applyFilters"
                        />
                        <button
                            v-if="search"
                            type="button"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded-sm p-1 text-muted-foreground transition-colors duration-fast hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="t('quickNotes.index.filters.clearSearch')"
                            @click="resetSearch"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-foreground">{{ activeTab.label }}</h2>
                    <p class="mt-0.5 text-xs leading-5 text-muted-foreground">{{ activeTab.description }}</p>
                </div>
                <span class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                    {{ t('quickNotes.index.list.count', { n: props.notes.total }) }}
                </span>
            </div>

            <div
                v-if="isLoading"
                class="overflow-hidden rounded-lg border border-border bg-card"
                aria-busy="true"
                :aria-label="t('common.loadingNotes')"
            >
                <div v-for="index in 3" :key="index" class="flex items-start gap-4 border-b border-border/60 p-4 last:border-b-0">
                    <Skeleton class="hidden size-16 shrink-0 rounded-md sm:block" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <Skeleton class="h-4 w-2/3" />
                        <Skeleton class="h-3 w-full" />
                        <Skeleton class="h-3 w-1/3" />
                    </div>
                    <Skeleton class="h-5 w-16 shrink-0 rounded-full" />
                </div>
            </div>

            <EmptyState v-else-if="props.notes.data.length === 0" :icon="StickyNote" :title="emptyCopy.title" :description="emptyCopy.body">
                <Button v-if="canCreate" as-child class="mt-3">
                    <Link :href="route('quick-notes.create')">
                        <Plus class="size-4" />
                        {{ t('quickNotes.index.empty.create') }}
                    </Link>
                </Button>
            </EmptyState>

            <div v-else class="space-y-3">
                <Link
                    v-for="note in props.notes.data"
                    :key="note.id"
                    :href="route('quick-notes.show', note.id)"
                    class="group block rounded-lg border border-border bg-card p-4 transition-colors duration-fast ease-ui hover:border-primary/30 hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring md:p-5"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 gap-3">
                            <img
                                v-if="note.photo_url"
                                :src="note.photo_url"
                                alt=""
                                loading="lazy"
                                class="hidden size-16 shrink-0 rounded-md border border-border object-cover sm:block"
                            />
                            <div class="min-w-0 space-y-1.5">
                                <h3 class="line-clamp-2 text-base font-semibold leading-6 text-foreground transition-colors group-hover:text-primary">
                                    {{ note.title }}
                                </h3>
                                <p class="line-clamp-2 text-sm leading-6 text-muted-foreground">
                                    {{ note.content_text || t('quickNotes.index.list.emptyContent') }}
                                </p>
                            </div>
                        </div>
                        <span
                            v-if="overdueMentions(note)"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full border border-destructive/30 bg-destructive/10 px-2.5 py-1 text-xs font-medium text-destructive-strong"
                        >
                            {{ t('quickNotes.index.list.overdue', { n: overdueMentions(note) }) }}
                        </span>
                    </div>

                    <div v-if="note.mentions?.length" class="mt-3 flex flex-wrap gap-1.5">
                        <QuickNoteMentionChip v-for="mention in note.mentions" :key="mention.id" :mention="mention" />
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-3 text-xs text-muted-foreground">
                        <span class="inline-flex items-center gap-1.5">
                            <Clock3 class="size-3.5" aria-hidden="true" />
                            {{ formatDateTime(note.created_at) }}
                        </span>
                        <span>{{ t('quickNotes.index.list.createdBy', { name: note.creator?.name ?? t('quickNotes.mention.user') }) }}</span>
                        <span>{{ note.division?.name ?? t('quickNotes.index.list.noDivision') }}</span>
                        <StatusBadge kind="confidentiality" :value="note.confidentiality" />
                        <span v-if="pendingMentions(note)" class="inline-flex items-center gap-1.5">
                            <MessageSquare class="size-3.5" aria-hidden="true" />
                            {{ t('quickNotes.index.list.pending', { n: pendingMentions(note) }) }}
                        </span>
                    </div>
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    {{ t('quickNotes.index.list.showing', { from: props.notes.from ?? 0, to: props.notes.to ?? 0, total: props.notes.total }) }}
                </p>
                <Pagination :links="props.notes.links" />
            </div>
        </div>
    </AppLayout>
</template>
