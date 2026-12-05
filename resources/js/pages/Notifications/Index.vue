<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface NotificationRow {
    id: string;
    data: { title?: string; message?: string; url?: string };
    read_at: string | null;
    created_at: string;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
}

const props = defineProps<{
    notifications: Paginated<NotificationRow>;
    unreadCount: number;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('nav.notifications'), href: '/notifikasi' }]);
const markingAll = ref(false);
const { t } = useI18n();

function markAllRead() {
    markingAll.value = true;
    router.post(route('notifications.read-all'), {}, { preserveScroll: true, onFinish: () => (markingAll.value = false) });
}

function openNotification(notification: NotificationRow) {
    router.post(route('notifications.read', notification.id));
}

function groupLabel(value: string): string {
    const date = new Date(value);
    const today = new Date();
    const startOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    const startOfDate = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    const diffDays = Math.round((startOfToday.getTime() - startOfDate.getTime()) / 86_400_000);

    if (diffDays <= 0) return t('notifications.groups.today');
    if (diffDays === 1) return t('notifications.groups.yesterday');
    if (diffDays < 7) return t('notifications.groups.week');

    return t('notifications.groups.older');
}

const groups = computed(() => {
    const order = ['Hari ini', 'Kemarin', 'Minggu ini', 'Lebih lama'];
    const grouped = new Map<string, NotificationRow[]>();

    for (const notification of props.notifications.data) {
        const label = groupLabel(notification.created_at);
        grouped.set(label, [...(grouped.get(label) ?? []), notification]);
    }

    return order.filter((label) => grouped.has(label)).map((label) => ({ label, items: grouped.get(label) ?? [] }));
});
</script>

<template>
    <Head :title="t('notifications.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-section p-page pb-24 lg:p-page-lg">
            <PageHeader :title="t('notifications.title')" :description="t('notifications.description', { n: props.unreadCount })">
                <template #actions>
                    <Button v-if="props.unreadCount > 0" variant="outline" :loading="markingAll" @click="markAllRead">
                        {{ t('notifications.markAll') }}
                    </Button>
                </template>
            </PageHeader>

            <EmptyState
                v-if="props.notifications.data.length === 0"
                :icon="Bell"
                :title="t('notifications.emptyTitle')"
                :description="t('notifications.emptyBody')"
            >
                <div class="flex flex-wrap justify-center gap-2">
                    <Button as-child variant="outline">
                        <Link :href="route('notification-preferences.edit')">{{ t('notifications.settingsAction') }}</Link>
                    </Button>
                    <Button as-child variant="ghost">
                        <Link :href="route('dashboard')">{{ t('notifications.dashboardAction') }}</Link>
                    </Button>
                </div>
            </EmptyState>

            <div v-else class="space-y-4">
                <section v-for="group in groups" :key="group.label" class="space-y-2">
                    <h2 class="px-1 text-xs font-semibold text-muted-foreground">{{ group.label }}</h2>
                    <Card class="border-border/80 shadow-none">
                        <CardContent class="divide-y divide-border/60 p-0">
                            <button
                                v-for="notification in group.items"
                                :key="notification.id"
                                type="button"
                                class="flex w-full items-start gap-3 p-4 text-left transition-colors duration-fast ease-out-soft hover:bg-accent/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring/40"
                                :class="{ 'bg-accent/20': !notification.read_at }"
                                @click="openNotification(notification)"
                            >
                                <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                    <Bell class="size-4" aria-hidden="true" />
                                </span>
                                <span class="min-w-0 flex-1 space-y-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ notification.data.title ?? 'Pemberitahuan' }}</span>
                                        <Badge v-if="!notification.read_at" variant="info">{{ t('notifications.new') }}</Badge>
                                    </span>
                                    <span class="block text-sm leading-relaxed text-muted-foreground">{{ notification.data.message }}</span>
                                    <span class="block text-xs text-muted-foreground">{{ formatDateTime(notification.created_at) }}</span>
                                </span>
                                <span
                                    v-if="!notification.read_at"
                                    class="mt-2 size-2 shrink-0 rounded-full bg-primary"
                                    :aria-label="t('notifications.unread')"
                                />
                            </button>
                        </CardContent>
                    </Card>
                </section>
            </div>

            <Pagination :links="props.notifications.links" />
        </div>
    </AppLayout>
</template>
