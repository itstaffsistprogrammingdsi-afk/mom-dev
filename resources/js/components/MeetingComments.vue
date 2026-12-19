<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/labels';
import { router } from '@inertiajs/vue3';
import { AtSign, CheckCircle2, MessageSquare, Reply, RotateCcw, Send } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface CommentMention {
    id: number;
    name: string;
}

interface CommentReply {
    id: number;
    parent_id: number | null;
    body: string;
    author_id: number | null;
    author_name: string;
    author: { id: number; name: string } | null;
    mentions: CommentMention[];
    created_at: string | null;
}

interface CommentThread {
    id: number;
    parent_id: null;
    anchor_type: string;
    anchor_id: string;
    anchor_label: string | null;
    body: string;
    author_id: number | null;
    author_name: string;
    author: { id: number; name: string } | null;
    mentions: CommentMention[];
    resolved_at: string | null;
    resolved_by: { id: number; name: string } | null;
    created_at: string | null;
    replies: CommentReply[];
}

interface CommentPayload {
    threads: CommentThread[];
    counts: Record<string, { total: number; unresolved: number }>;
}

const props = defineProps<{
    meetingId: number;
    comments: CommentPayload;
    members: { id: number; name: string }[];
    currentUserId: number;
    canComment: boolean;
    activeAnchor: { type: string; id: string; label: string } | null;
}>();

const emit = defineEmits<{
    'clear-anchor': [];
    'select-anchor': [anchor: { type: string; id: string; label: string }];
}>();

const { t } = useI18n();

function initials(name: string): string {
    return (
        name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

function extractError(errors: Record<string, string | string[] | undefined>, fallback: string): string {
    const first = Object.values(errors)[0];

    if (Array.isArray(first) && first[0]) {
        return first[0];
    }

    return typeof first === 'string' && first !== '' ? first : fallback;
}

const mentionCandidates = computed(() => props.members.filter((member) => member.id !== props.currentUserId));

const sortedThreads = computed(() => [...props.comments.threads].sort((a, b) => b.id - a.id));

const visibleThreads = computed(() => {
    if (!props.activeAnchor) {
        return sortedThreads.value;
    }

    return sortedThreads.value.filter(
        (thread) => thread.anchor_type === props.activeAnchor?.type && thread.anchor_id === props.activeAnchor?.id,
    );
});

function anchorLabel(thread: CommentThread): string {
    return thread.anchor_label || t('comments.untitledPoint');
}

function selectThreadAnchor(thread: CommentThread) {
    emit('select-anchor', {
        type: thread.anchor_type,
        id: thread.anchor_id,
        label: thread.anchor_label || t('comments.untitledPoint'),
    });
}

// Root comment ------------------------------------------------------
const rootBody = ref('');
const rootBusy = ref(false);
const rootError = ref('');

function appendMention(event: Event, target: 'root' | number) {
    const select = event.target as HTMLSelectElement;
    const userId = Number(select.value);
    select.value = '';

    if (!userId) {
        return;
    }

    const member = props.members.find((item) => item.id === userId);

    if (!member) {
        return;
    }

    const token = `@${member.name} `;

    if (target === 'root') {
        rootBody.value = `${rootBody.value}${rootBody.value && !rootBody.value.endsWith(' ') ? ' ' : ''}${token}`;
        return;
    }

    const current = replyBodies[target] ?? '';
    replyBodies[target] = `${current}${current && !current.endsWith(' ') ? ' ' : ''}${token}`;
}

function submitRootComment() {
    if (!props.activeAnchor || rootBusy.value) {
        return;
    }

    if (rootBody.value.trim() === '') {
        rootError.value = t('comments.bodyRequired');
        return;
    }

    rootBusy.value = true;
    rootError.value = '';

    router.post(
        route('meetings.comments.store', props.meetingId),
        {
            anchor_type: props.activeAnchor.type,
            anchor_id: props.activeAnchor.id,
            body: rootBody.value.trim(),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                rootBody.value = '';
            },
            onError: (errors) => {
                rootError.value = extractError(errors, t('comments.createError'));
            },
            onFinish: () => {
                rootBusy.value = false;
            },
        },
    );
}

// Replies -----------------------------------------------------------
const replyBodies = reactive<Record<number, string>>({});
const replyBusy = reactive<Record<number, boolean>>({});
const replyErrors = reactive<Record<number, string>>({});
const resolveBusy = reactive<Record<number, boolean>>({});

function submitReply(thread: CommentThread) {
    if (!props.canComment || replyBusy[thread.id]) {
        return;
    }

    const body = (replyBodies[thread.id] ?? '').trim();

    if (body === '') {
        replyErrors[thread.id] = t('comments.bodyRequired');
        return;
    }

    replyBusy[thread.id] = true;
    replyErrors[thread.id] = '';

    router.post(
        route('meetings.comments.store', props.meetingId),
        {
            anchor_type: thread.anchor_type,
            anchor_id: thread.anchor_id,
            parent_id: thread.id,
            body,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                replyBodies[thread.id] = '';
            },
            onError: (errors) => {
                replyErrors[thread.id] = extractError(errors, t('comments.createError'));
            },
            onFinish: () => {
                replyBusy[thread.id] = false;
            },
        },
    );
}

function toggleResolved(thread: CommentThread) {
    if (!props.canComment || resolveBusy[thread.id]) {
        return;
    }

    resolveBusy[thread.id] = true;

    if (thread.resolved_at) {
        router.delete(route('comments.reopen', thread.id), {
            preserveScroll: true,
            onFinish: () => {
                resolveBusy[thread.id] = false;
            },
        });
    } else {
        router.post(
            route('comments.resolve', thread.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    resolveBusy[thread.id] = false;
                },
            },
        );
    }
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex gap-2.5">
                <MessageSquare class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <div>
                    <p class="text-sm font-semibold">{{ t('comments.title') }}</p>
                    <p class="mt-0.5 text-xs leading-5 text-muted-foreground">{{ t('comments.description') }}</p>
                </div>
            </div>
            <Button v-if="props.activeAnchor" type="button" size="sm" variant="ghost" @click="emit('clear-anchor')">
                {{ t('comments.showAll') }}
            </Button>
        </div>

        <div v-if="props.activeAnchor" class="rounded-lg border border-primary/30 bg-accent/40 p-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-primary">{{ t('comments.selectedPoint') }}</p>
                    <p class="mt-1 break-words text-sm font-medium">{{ props.activeAnchor.label }}</p>
                </div>
            </div>

            <form v-if="props.canComment" class="mt-3 space-y-2" @submit.prevent="submitRootComment">
                <label for="comment-root-body" class="sr-only">{{ t('comments.addComment') }}</label>
                <textarea
                    id="comment-root-body"
                    v-model="rootBody"
                    rows="3"
                    class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm leading-6 text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    :placeholder="t('comments.placeholder')"
                    required
                />
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <AtSign class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        <select
                            class="h-8 max-w-[220px] rounded-md border border-input bg-card px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="t('comments.mentionAria')"
                            @change="appendMention($event, 'root')"
                        >
                            <option value="">{{ t('comments.mentionSelect') }}</option>
                            <option v-for="member in mentionCandidates" :key="member.id" :value="member.id">@{{ member.name }}</option>
                        </select>
                    </div>
                    <Button type="submit" size="sm" :loading="rootBusy">
                        <Send class="size-3.5" aria-hidden="true" />
                        {{ t('comments.send') }}
                    </Button>
                </div>
                <p v-if="rootError" role="alert" class="text-xs font-medium text-destructive-strong">{{ rootError }}</p>
                <p class="text-[11px] text-muted-foreground">{{ t('comments.mentionHint') }}</p>
            </form>
            <p v-else class="mt-2 text-xs text-muted-foreground">{{ t('comments.readOnly') }}</p>
        </div>
        <p v-else class="rounded-lg border border-dashed border-border bg-muted/20 p-3 text-xs leading-5 text-muted-foreground">
            {{ props.canComment ? t('comments.pickPointHint') : t('comments.threadsHint') }}
        </p>

        <p v-if="visibleThreads.length === 0" class="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">
            {{ t('comments.empty') }}
        </p>

        <div v-else class="space-y-3">
            <article
                v-for="thread in visibleThreads"
                :key="thread.id"
                class="rounded-xl border p-3.5"
                :class="thread.resolved_at ? 'border-success/30 bg-success-soft/20' : 'border-border/80 bg-card'"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <button
                        type="button"
                        class="min-w-0 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :title="t('comments.filterByPoint')"
                        @click="selectThreadAnchor(thread)"
                    >
                        <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                            <MessageSquare class="size-3 shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ anchorLabel(thread) }}</span>
                        </span>
                    </button>
                    <span
                        v-if="thread.resolved_at"
                        class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-semibold text-success-strong"
                    >
                        <CheckCircle2 class="size-3" aria-hidden="true" />
                        {{ t('comments.resolved') }}
                    </span>
                </div>

                <div class="mt-2.5 flex items-start gap-2.5">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-secondary-foreground">
                        {{ initials(thread.author_name) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                            <span class="font-medium text-foreground">{{ thread.author_name }}</span>
                            <span class="text-muted-foreground">{{ formatDateTime(thread.created_at) }}</span>
                        </div>
                        <p class="mt-1 whitespace-pre-wrap break-words text-sm leading-6">{{ thread.body }}</p>
                        <p v-if="thread.resolved_at && thread.resolved_by" class="mt-1 text-[11px] text-muted-foreground">
                            {{ t('comments.resolvedBy', { name: thread.resolved_by.name, date: formatDateTime(thread.resolved_at) }) }}
                        </p>
                    </div>
                </div>

                <div v-if="thread.replies.length" class="mt-3 space-y-2 border-l-2 border-border/70 pl-3">
                    <div v-for="reply in thread.replies" :key="reply.id" class="rounded-lg bg-muted/25 p-2.5">
                        <div class="flex flex-wrap items-center gap-x-2 text-[11px]">
                            <span class="font-medium text-foreground">{{ reply.author_name }}</span>
                            <span class="text-muted-foreground">{{ formatDateTime(reply.created_at) }}</span>
                        </div>
                        <p class="mt-1 whitespace-pre-wrap break-words text-sm leading-6">{{ reply.body }}</p>
                    </div>
                </div>

                <div v-if="props.canComment" class="mt-3 flex flex-wrap items-center gap-1.5">
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        :loading="Boolean(resolveBusy[thread.id])"
                        @click="toggleResolved(thread)"
                    >
                        <RotateCcw v-if="thread.resolved_at" class="size-3.5" aria-hidden="true" />
                        <CheckCircle2 v-else class="size-3.5" aria-hidden="true" />
                        {{ thread.resolved_at ? t('comments.reopen') : t('comments.resolve') }}
                    </Button>
                </div>

                <form
                    v-if="props.canComment"
                    class="mt-3 space-y-2 rounded-lg border border-border/70 bg-muted/10 p-2.5"
                    @submit.prevent="submitReply(thread)"
                >
                    <label :for="`comment-reply-${thread.id}`" class="sr-only">{{ t('comments.reply') }}</label>
                    <textarea
                        :id="`comment-reply-${thread.id}`"
                        v-model="replyBodies[thread.id]"
                        rows="2"
                        class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm leading-6 text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        :placeholder="t('comments.replyPlaceholder')"
                        required
                    />
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <select
                            class="h-8 max-w-[200px] rounded-md border border-input bg-card px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="t('comments.mentionAria')"
                            @change="appendMention($event, thread.id)"
                        >
                            <option value="">{{ t('comments.mentionSelect') }}</option>
                            <option v-for="member in mentionCandidates" :key="member.id" :value="member.id">@{{ member.name }}</option>
                        </select>
                        <Button type="submit" size="sm" variant="outline" :loading="Boolean(replyBusy[thread.id])">
                            <Reply class="size-3.5" aria-hidden="true" />
                            {{ t('comments.reply') }}
                        </Button>
                    </div>
                    <p v-if="replyErrors[thread.id]" role="alert" class="text-xs font-medium text-destructive-strong">{{ replyErrors[thread.id] }}</p>
                </form>
            </article>
        </div>
    </div>
</template>
