<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuickNoteMentionChip from '@/components/QuickNoteMentionChip.vue';
import QuickNoteResponseDialog from '@/components/QuickNoteResponseDialog.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import type { BreadcrumbItem, QuickNote, QuickNoteMention, QuickNoteResponseStatus } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { CheckCircle2, Clock3, MessageSquare, Pencil, Trash2, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps<{
    note: QuickNote;
    contentHtml: string;
    can: { update: boolean; delete: boolean };
    currentUserId: number;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.quickNotes'), href: '/quick-notes' },
    { title: props.note.title, href: `/quick-notes/${props.note.id}` },
]);

const mentions = computed(() => props.note.mentions ?? []);

const respondedCount = computed(() => mentions.value.filter((mention) => mention.responded_at).length);
const pendingCount = computed(() => mentions.value.filter((mention) => !mention.responded_at).length);
const overdueCount = computed(() => mentions.value.filter((mention) => mention.is_overdue).length);
const responseProgress = computed(() => {
    if (mentions.value.length === 0) {
        return 0;
    }

    return Math.round((respondedCount.value / mentions.value.length) * 100);
});

const responseOpen = ref(false);
const activeMention = ref<QuickNoteMention | null>(null);
const deleteOpen = ref(false);

function openResponse(mention: QuickNoteMention) {
    activeMention.value = mention;
    responseOpen.value = true;
}

function isMyMention(mention: QuickNoteMention): boolean {
    return mention.user_id === props.currentUserId;
}

function statusTone(status: QuickNoteResponseStatus | null): string {
    switch (status) {
        case 'done':
            return 'border-success/25 bg-success/10 text-success-strong';
        case 'blocked':
        case 'need_help':
            return 'border-warning/30 bg-warning/10 text-warning-strong';
        case 'in_progress':
            return 'border-info/25 bg-info/10 text-info-strong';
        default:
            return 'border-border bg-muted/50 text-muted-foreground';
    }
}

function responseTimeLabel(hours: number): string {
    return hours < 1 ? t('quickNotes.show.hoursUnderOne') : t('quickNotes.show.hoursValue', { n: hours });
}

function deleteNote() {
    router.delete(route('quick-notes.destroy', props.note.id), {
        onSuccess: () => {
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="props.note.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-[1800px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="props.note.title">
                <template #actions>
                    <Button v-if="props.can.update" variant="outline" as-child>
                        <Link :href="route('quick-notes.edit', props.note.id)">
                            <Pencil class="size-4" />
                            {{ t('quickNotes.show.edit') }}
                        </Link>
                    </Button>
                    <Button v-if="props.can.delete" variant="ghost" class="text-destructive-strong" @click="deleteOpen = true">
                        <Trash2 class="size-4" />
                        {{ t('quickNotes.show.delete') }}
                    </Button>
                </template>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                <span>{{ t('quickNotes.show.createdBy', { name: props.note.creator?.name ?? t('quickNotes.mention.user') }) }}</span>
                <span class="inline-flex items-center gap-1.5">
                    <Clock3 class="size-4" aria-hidden="true" />
                    {{ formatDateTime(props.note.created_at) }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <Users class="size-4" aria-hidden="true" />
                    {{ t('quickNotes.show.recipients', { n: mentions.length }) }}
                </span>
                <span v-if="overdueCount" class="font-medium text-destructive-strong">{{ t('quickNotes.show.overdue', { n: overdueCount }) }}</span>
            </div>

            <div v-if="mentions.length" class="flex flex-wrap gap-1.5">
                <QuickNoteMentionChip v-for="mention in mentions" :key="mention.id" :mention="mention" />
            </div>

            <div class="grid items-start gap-6 min-[1800px]:grid-cols-[minmax(0,1fr)_320px]">
                <div class="min-w-0 space-y-6">
                    <section class="space-y-2">
                        <h2 class="text-sm font-semibold text-foreground">{{ t('quickNotes.show.content') }}</h2>
                        <div class="meeting-editor meeting-editor--wide" data-readonly="true">
                            <div class="ProseMirror" v-html="props.contentHtml" />
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card" aria-labelledby="quick-note-recipients-heading">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border p-5">
                            <div>
                                <h2 id="quick-note-recipients-heading" class="flex items-center gap-2 text-sm font-semibold">
                                    <MessageSquare class="size-4 text-muted-foreground" />
                                    {{ t('quickNotes.show.recipientsTitle') }}
                                </h2>
                                <p class="mt-1 text-xs text-muted-foreground">{{ t('quickNotes.show.recipientsHint') }}</p>
                            </div>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                {{ t('quickNotes.show.responded', { responded: respondedCount, total: mentions.length }) }}
                            </span>
                        </div>

                        <div v-if="mentions.length === 0" class="p-5 text-sm text-muted-foreground">
                            {{ t('quickNotes.show.noRecipients') }}
                        </div>

                        <ul v-else class="divide-y divide-border">
                            <li v-for="mention in mentions" :key="mention.id" class="space-y-3 p-5">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <span
                                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                            aria-hidden="true"
                                        >
                                            {{ getInitials(mention.user?.name ?? t('quickNotes.mention.user')) }}
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <p class="truncate text-sm font-medium">
                                                    {{ mention.user?.name ?? t('quickNotes.mention.user') }}
                                                </p>
                                                <RoleBadge :job-title="mention.user?.job_title" :role="mention.user?.role" />
                                            </div>
                                            <div class="mt-1.5">
                                                <QuickNoteMentionChip :mention="mention" />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        <span
                                            v-if="mention.response_status_label"
                                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-medium"
                                            :class="statusTone(mention.response_status)"
                                        >
                                            <CheckCircle2 v-if="mention.response_status === 'done'" class="size-3.5" aria-hidden="true" />
                                            {{ mention.response_status_label }}
                                        </span>
                                        <Button
                                            v-if="isMyMention(mention)"
                                            size="sm"
                                            :variant="mention.is_overdue ? 'destructive' : 'default'"
                                            @click="openResponse(mention)"
                                        >
                                            {{ mention.responded_at ? t('quickNotes.show.updateResponse') : t('quickNotes.show.giveResponse') }}
                                        </Button>
                                    </div>
                                </div>

                                <div class="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                    <p>
                                        {{ t('quickNotes.show.responseDue') }}
                                        <span :class="mention.is_overdue ? 'font-medium text-destructive-strong' : 'text-foreground'">
                                            {{
                                                mention.due_at
                                                    ? formatDateTime(mention.due_at)
                                                    : t('quickNotes.show.hoursValue', { n: mention.response_hours })
                                            }}
                                        </span>
                                    </p>
                                    <p v-if="mention.responded_at">
                                        {{ t('quickNotes.show.respondedAt') }}
                                        <span class="text-foreground">{{ formatDateTime(mention.responded_at) }}</span>
                                        <span v-if="mention.response_time_hours !== null">
                                            ({{ responseTimeLabel(mention.response_time_hours) }})
                                        </span>
                                    </p>
                                    <p v-else>
                                        {{ t('quickNotes.show.status') }}
                                        <span :class="mention.is_overdue ? 'font-medium text-destructive-strong' : 'text-foreground'">
                                            {{ mention.is_overdue ? t('quickNotes.show.overdueStatus') : t('quickNotes.show.waitingStatus') }}
                                        </span>
                                    </p>
                                </div>

                                <p v-if="mention.response_body" class="rounded-md bg-muted/40 p-3 text-sm leading-6 text-foreground">
                                    {{ mention.response_body }}
                                </p>
                            </li>
                        </ul>
                    </section>
                </div>

                <aside class="min-w-0 space-y-4 lg:sticky lg:top-20">
                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">{{ t('quickNotes.show.summary') }}</h2>
                        <div class="mt-3 flex items-center gap-3">
                            <div
                                class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="responseProgress"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-label="t('quickNotes.show.progressAria')"
                            >
                                <div
                                    class="h-full origin-left rounded-full bg-success transition-transform duration-popover ease-ui motion-reduce:transition-none"
                                    :style="{ transform: `scaleX(${responseProgress / 100})` }"
                                ></div>
                            </div>
                            <span class="text-xs tabular-nums text-muted-foreground">{{ responseProgress }}%</span>
                        </div>
                        <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">{{ t('quickNotes.show.respondedLabel') }}</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ respondedCount }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">{{ t('quickNotes.show.waitingLabel') }}</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ pendingCount }}</dd>
                            </div>
                            <div class="rounded-md bg-muted/40 p-2.5">
                                <dt class="text-[11px] text-muted-foreground">{{ t('quickNotes.show.overdueLabel') }}</dt>
                                <dd class="mt-0.5 text-lg font-semibold tabular-nums" :class="overdueCount ? 'text-destructive-strong' : ''">
                                    {{ overdueCount }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">{{ t('quickNotes.show.info') }}</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">{{ t('quickNotes.show.created') }}</dt>
                                <dd class="mt-0.5">{{ formatDateTime(props.note.created_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">{{ t('quickNotes.show.updated') }}</dt>
                                <dd class="mt-0.5">{{ formatDateTime(props.note.updated_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">{{ t('quickNotes.show.visibility') }}</dt>
                                <dd class="mt-0.5 space-y-1">
                                    <StatusBadge kind="confidentiality" :value="props.note.confidentiality" />
                                    <p class="text-xs leading-5 text-muted-foreground">
                                        {{ t(`quickNotes.visibility.${props.note.confidentiality}`) }}
                                    </p>
                                </dd>
                            </div>
                        </dl>
                    </section>
                </aside>
            </div>
        </div>

        <QuickNoteResponseDialog v-model:open="responseOpen" :note-id="props.note.id" :mention="activeMention" />

        <ConfirmDialog
            v-model:open="deleteOpen"
            :title="t('quickNotes.show.deleteTitle')"
            :description="t('quickNotes.show.deleteBody')"
            :confirm-label="t('quickNotes.show.deleteConfirm')"
            @confirm="deleteNote"
        />
    </AppLayout>
</template>
