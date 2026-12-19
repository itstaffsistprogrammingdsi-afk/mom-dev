<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/labels';
import { router } from '@inertiajs/vue3';
import {
    Building2,
    CheckCheck,
    CheckCircle2,
    Forward,
    Lock,
    MessageSquare,
    Reply,
    Search,
    Send,
    X,
} from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface MemberOption {
    id: number;
    name: string;
    email?: string | null;
    job_title?: string | null;
    role?: string | null;
}

interface DispatchApproval {
    id: number;
    status: string;
    status_label: string;
    reason: string | null;
    can_respond: boolean;
}

interface DispatchReply {
    id: number;
    kind: string;
    sender_id: number | null;
    sender_name: string;
    recipient_id: number | null;
    recipient_name: string;
    body: string;
    is_official: boolean;
    approval_id: number | null;
    created_at: string | null;
    read_at: string | null;
}

interface DispatchThread {
    id: number;
    kind: 'direct' | 'forward';
    is_official: boolean;
    sender_id: number | null;
    sender_name: string;
    recipient_id: number | null;
    recipient_name: string;
    subject: string | null;
    body: string;
    branch_name: string | null;
    approval_id: number | null;
    approval: DispatchApproval | null;
    created_at: string | null;
    read_at: string | null;
    unread: boolean;
    can_reply: boolean;
    reply_to_id: number | null;
    replies: DispatchReply[];
}

const props = defineProps<{
    meetingId: number;
    threads: DispatchThread[];
    members: MemberOption[];
    users: MemberOption[];
    branchHead: { id: number; name: string; branch: { id: number; name: string } } | null;
    canParticipate: boolean;
    currentUserId: number;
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

function kindLabel(kind: string): string {
    if (kind === 'direct') {
        return t('communication.kindDirect');
    }

    if (kind === 'forward') {
        return t('communication.kindForward');
    }

    return t('communication.kindReply');
}

function extractError(errors: Record<string, string | string[] | undefined>, fallback: string): string {
    const first = Object.values(errors)[0];

    if (Array.isArray(first) && first[0]) {
        return first[0];
    }

    return typeof first === 'string' && first !== '' ? first : fallback;
}

// Compose direct / forward ------------------------------------------
const composeOpen = ref(false);
const composeKind = ref<'direct' | 'forward'>('direct');
const targetMode = ref<'branch_head' | 'user'>('branch_head');
const selectedRecipientIds = ref<number[]>([]);
const composeSubject = ref('');
const composeBody = ref('');
const triggerApproval = ref(true);
const memberSearch = ref('');
const composeBusy = ref(false);
const composeError = ref('');

function openCompose(kind: 'direct' | 'forward') {
    composeKind.value = kind;
    targetMode.value = kind === 'direct' ? 'branch_head' : 'user';
    selectedRecipientIds.value = [];
    composeSubject.value = '';
    composeBody.value = '';
    triggerApproval.value = true;
    memberSearch.value = '';
    composeError.value = '';
    composeOpen.value = true;
}

const candidatePool = computed(() => {
    if (composeKind.value === 'forward') {
        return props.members;
    }

    return targetMode.value === 'branch_head' ? [] : props.users;
});

const candidateUsers = computed(() => {
    const query = memberSearch.value.trim().toLowerCase();

    return candidatePool.value
        .filter((user) => user.id !== props.currentUserId && !selectedRecipientIds.value.includes(user.id))
        .filter((user) => {
            if (!query) {
                return true;
            }

            return [user.name, user.email ?? '', user.job_title ?? '', user.role ?? ''].join(' ').toLowerCase().includes(query);
        });
});

const selectedRecipients = computed(() =>
    selectedRecipientIds.value
        .map((id) => [...props.users, ...props.members].find((user) => user.id === id) ?? { id, name: `#${id}` })
        .filter(Boolean),
);

function toggleRecipient(userId: number) {
    selectedRecipientIds.value = selectedRecipientIds.value.includes(userId)
        ? selectedRecipientIds.value.filter((id) => id !== userId)
        : [...selectedRecipientIds.value, userId];
}

function submitCompose() {
    if (composeBody.value.trim() === '') {
        composeError.value = t('communication.bodyRequired');
        return;
    }

    if (composeKind.value === 'forward' && selectedRecipientIds.value.length === 0) {
        composeError.value = t('communication.recipientRequired');
        return;
    }

    if (composeKind.value === 'direct' && targetMode.value === 'user' && selectedRecipientIds.value.length === 0) {
        composeError.value = t('communication.recipientRequired');
        return;
    }

    const payload: {
        kind: 'direct' | 'forward';
        subject: string | null;
        body: string;
        trigger_approval?: boolean;
        route?: 'branch_head' | 'user';
        recipient_ids?: number[];
    } = {
        kind: composeKind.value,
        subject: composeSubject.value.trim() || null,
        body: composeBody.value.trim(),
    };

    if (composeKind.value === 'direct') {
        payload.trigger_approval = triggerApproval.value;
        payload.route = targetMode.value;

        if (targetMode.value === 'user') {
            payload.recipient_ids = selectedRecipientIds.value;
        }
    } else {
        payload.recipient_ids = selectedRecipientIds.value;
    }

    composeBusy.value = true;
    composeError.value = '';

    router.post(route('meetings.dispatches.store', props.meetingId), payload, {
        preserveScroll: true,
        onSuccess: () => {
            composeOpen.value = false;
        },
        onError: (errors) => {
            composeError.value = extractError(errors, t('communication.sendError'));
        },
        onFinish: () => {
            composeBusy.value = false;
        },
    });
}

// Replies -----------------------------------------------------------
const replyBody = reactive<Record<number, string>>({});
const replyApprovalStatus = reactive<Record<number, string>>({});
const replyReason = reactive<Record<number, string>>({});
const replyBusy = reactive<Record<number, boolean>>({});
const replyError = reactive<Record<number, string>>({});
const readBusy = reactive<Record<number, boolean>>({});

function approvalStatusFor(threadId: number): string {
    return replyApprovalStatus[threadId] ?? '';
}

function reasonRequiredFor(threadId: number): boolean {
    const status = approvalStatusFor(threadId);

    return status === 'rejected' || status === 'revision_requested';
}

function submitReply(thread: DispatchThread) {
    if (!thread.can_reply || !thread.reply_to_id) {
        return;
    }

    if ((replyBody[thread.id] ?? '').trim() === '') {
        replyError[thread.id] = t('communication.bodyRequired');
        return;
    }

    const approvalStatus = approvalStatusFor(thread.id);

    if ((approvalStatus === 'rejected' || approvalStatus === 'revision_requested') && (replyReason[thread.id] ?? '').trim() === '') {
        replyError[thread.id] = t('approvals.reasonRequired');
        return;
    }

    replyBusy[thread.id] = true;
    replyError[thread.id] = '';

    router.post(
        route('meetings.dispatches.reply', { meeting: props.meetingId, dispatch: thread.reply_to_id }),
        {
            body: (replyBody[thread.id] ?? '').trim(),
            approval_status: approvalStatus || null,
            reason: approvalStatus ? ((replyReason[thread.id] ?? '').trim() || null) : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                replyBody[thread.id] = '';
                replyApprovalStatus[thread.id] = '';
                replyReason[thread.id] = '';
            },
            onError: (errors) => {
                replyError[thread.id] = extractError(errors, t('communication.replyError'));
            },
            onFinish: () => {
                replyBusy[thread.id] = false;
            },
        },
    );
}

function markRead(thread: DispatchThread) {
    if (!thread.unread || !thread.reply_to_id) {
        return;
    }

    readBusy[thread.id] = true;
    router.post(route('meetings.dispatches.read', { meeting: props.meetingId, dispatch: thread.reply_to_id }), {}, {
        preserveScroll: true,
        onFinish: () => {
            readBusy[thread.id] = false;
        },
    });
}

const sortedThreads = computed(() => [...props.threads].sort((a, b) => b.id - a.id));
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex gap-2.5">
                <MessageSquare class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <div>
                    <p class="text-sm font-semibold">{{ t('communication.title') }}</p>
                    <p class="mt-0.5 text-xs leading-5 text-muted-foreground">{{ t('communication.description') }}</p>
                </div>
            </div>
            <div v-if="props.canParticipate" class="flex flex-wrap gap-1.5">
                <Button type="button" size="sm" variant="outline" @click="openCompose('direct')">
                    <Send class="size-3.5" aria-hidden="true" />
                    {{ t('communication.directAction') }}
                </Button>
                <Button type="button" size="sm" variant="ghost" @click="openCompose('forward')">
                    <Forward class="size-3.5" aria-hidden="true" />
                    {{ t('communication.forwardAction') }}
                </Button>
            </div>
        </div>

        <p v-if="sortedThreads.length === 0" class="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-sm text-muted-foreground">
            {{ t('communication.empty') }}
        </p>

        <div v-else class="space-y-3">
            <article
                v-for="thread in sortedThreads"
                :key="thread.id"
                class="rounded-xl border p-3.5"
                :class="[
                    thread.is_official ? 'border-primary/25 bg-primary/[0.03]' : 'border-border/80 bg-card',
                    thread.unread ? 'shadow-soft-xs ring-1 ring-primary/20' : '',
                ]"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="thread.is_official ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'"
                            >
                                <component :is="thread.is_official ? Building2 : Lock" class="size-3" aria-hidden="true" />
                                {{ kindLabel(thread.kind) }}
                            </span>
                            <span v-if="thread.is_official" class="text-[10px] font-medium text-muted-foreground">{{ t('communication.official') }}</span>
                            <span v-else class="text-[10px] font-medium text-muted-foreground">{{ t('communication.personal') }}</span>
                            <span v-if="thread.unread" class="inline-flex items-center gap-1 rounded-full bg-warning-soft px-2 py-0.5 text-[10px] font-semibold text-warning-strong">
                                <span class="size-1.5 rounded-full bg-warning" aria-hidden="true"></span>
                                {{ t('communication.unread') }}
                            </span>
                        </div>
                        <p v-if="thread.subject" class="mt-1.5 break-words text-sm font-semibold">{{ thread.subject }}</p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ thread.sender_name }} <span aria-hidden="true">→</span> {{ thread.recipient_name }}
                            <template v-if="thread.branch_name"> · {{ thread.branch_name }}</template>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <span class="text-[11px] text-muted-foreground">{{ formatDateTime(thread.created_at) }}</span>
                        <Button
                            v-if="thread.unread && thread.reply_to_id"
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="h-7 px-2 text-[11px]"
                            :loading="Boolean(readBusy[thread.id])"
                            @click="markRead(thread)"
                        >
                            <CheckCheck class="size-3.5" aria-hidden="true" />
                            {{ t('communication.markRead') }}
                        </Button>
                    </div>
                </div>

                <p class="mt-2 whitespace-pre-wrap break-words rounded-lg bg-muted/30 p-2.5 text-sm leading-6">{{ thread.body }}</p>

                <div v-if="thread.approval" class="mt-2 flex flex-wrap items-center gap-2 rounded-md border border-border/70 bg-card px-2.5 py-2 text-xs">
                    <CheckCircle2 class="size-3.5 text-primary" aria-hidden="true" />
                    <span class="font-medium">{{ t('communication.approvalLinked') }}:</span>
                    <span class="rounded-full bg-muted px-2 py-0.5 font-medium text-muted-foreground">{{ thread.approval.status_label }}</span>
                    <span v-if="thread.approval.reason" class="text-muted-foreground">· {{ thread.approval.reason }}</span>
                </div>

                <div v-if="thread.replies.length" class="mt-3 space-y-2 border-l-2 border-border/70 pl-3">
                    <div v-for="reply in thread.replies" :key="reply.id" class="rounded-lg bg-muted/25 p-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground">
                            <span class="inline-flex items-center gap-1 font-medium text-foreground">
                                <Reply class="size-3" aria-hidden="true" />
                                {{ reply.sender_name }} <span aria-hidden="true">→</span> {{ reply.recipient_name }}
                            </span>
                            <span>{{ formatDateTime(reply.created_at) }}</span>
                        </div>
                        <p class="mt-1.5 whitespace-pre-wrap break-words text-sm leading-6">{{ reply.body }}</p>
                    </div>
                </div>

                <form v-if="thread.can_reply" class="mt-3 space-y-2 rounded-lg border border-border/70 bg-card p-3" @submit.prevent="submitReply(thread)">
                    <Label :for="`reply-body-${thread.id}`" class="text-xs">{{ t('communication.replyLabel') }}</Label>
                    <Textarea
                        :id="`reply-body-${thread.id}`"
                        v-model="replyBody[thread.id]"
                        rows="2"
                        :placeholder="t('communication.replyPlaceholder')"
                        required
                    />

                    <div v-if="thread.approval?.can_respond" class="grid gap-2 sm:grid-cols-2">
                        <div class="space-y-1">
                            <Label :for="`reply-approval-${thread.id}`" class="text-xs">{{ t('communication.approvalReplyLabel') }}</Label>
                            <Select :id="`reply-approval-${thread.id}`" v-model="replyApprovalStatus[thread.id]">
                                <option value="">{{ t('communication.plainReply') }}</option>
                                <option value="approved">{{ t('approvals.actions.approve') }}</option>
                                <option value="rejected">{{ t('approvals.actions.reject') }}</option>
                                <option value="revision_requested">{{ t('approvals.actions.revision') }}</option>
                            </Select>
                        </div>
                        <div v-if="approvalStatusFor(thread.id)" class="space-y-1">
                            <Label :for="`reply-reason-${thread.id}`" class="text-xs">
                                {{ t('approvals.reason') }}
                                <span v-if="reasonRequiredFor(thread.id)" class="text-destructive-strong">*</span>
                            </Label>
                            <Input
                                :id="`reply-reason-${thread.id}`"
                                v-model="replyReason[thread.id]"
                                :required="reasonRequiredFor(thread.id)"
                                :placeholder="reasonRequiredFor(thread.id) ? t('approvals.reasonRequiredPlaceholder') : t('approvals.reasonOptionalPlaceholder')"
                            />
                        </div>
                    </div>

                    <p v-if="replyError[thread.id]" role="alert" class="text-xs font-medium text-destructive-strong">{{ replyError[thread.id] }}</p>

                    <div class="flex justify-end">
                        <Button type="submit" size="sm" :loading="Boolean(replyBusy[thread.id])">
                            <Reply class="size-3.5" aria-hidden="true" />
                            {{ t('communication.sendReply') }}
                        </Button>
                    </div>
                </form>
            </article>
        </div>

        <Dialog v-model:open="composeOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ composeKind === 'direct' ? t('communication.directTitle') : t('communication.forwardTitle') }}</DialogTitle>
                    <DialogDescription>
                        {{ composeKind === 'direct' ? t('communication.directDescription') : t('communication.forwardDescription') }}
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div v-if="composeKind === 'direct'" class="space-y-2">
                        <Label>{{ t('communication.recipientLabel') }}</Label>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <button
                                type="button"
                                class="flex items-start gap-2 rounded-lg border p-3 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :class="targetMode === 'branch_head' ? 'border-primary/50 bg-accent/50' : 'border-border hover:bg-muted/40'"
                                @click="targetMode = 'branch_head'"
                            >
                                <Building2 class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span>
                                    <span class="block font-medium">{{ t('communication.branchHeadOption') }}</span>
                                    <span class="mt-0.5 block text-xs text-muted-foreground">
                                        {{ props.branchHead ? `${props.branchHead.name} · ${props.branchHead.branch.name}` : t('communication.branchHeadUnavailable') }}
                                    </span>
                                </span>
                            </button>
                            <button
                                type="button"
                                class="flex items-start gap-2 rounded-lg border p-3 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :class="targetMode === 'user' ? 'border-primary/50 bg-accent/50' : 'border-border hover:bg-muted/40'"
                                @click="targetMode = 'user'"
                            >
                                <Send class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span>
                                    <span class="block font-medium">{{ t('communication.specificMemberOption') }}</span>
                                    <span class="mt-0.5 block text-xs text-muted-foreground">{{ t('communication.specificMemberHint') }}</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <div v-if="composeKind === 'forward' || targetMode === 'user'" class="space-y-2">
                        <Label>{{ t('communication.recipientsLabel') }} ({{ selectedRecipientIds.length }})</Label>
                        <div v-if="selectedRecipients.length" class="flex flex-wrap gap-1.5">
                            <button
                                v-for="user in selectedRecipients"
                                :key="user.id"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-full border border-border bg-muted/40 px-2.5 py-1 text-xs"
                                @click="toggleRecipient(user.id)"
                            >
                                {{ user.name }}
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </div>
                        <div class="relative">
                            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <Input
                                v-model="memberSearch"
                                class="pl-9"
                                :placeholder="composeKind === 'forward' ? t('communication.searchMemberPlaceholder') : t('communication.searchUserPlaceholder')"
                                autocomplete="off"
                            />
                        </div>
                        <div class="max-h-44 space-y-1 overflow-y-auto rounded-lg border border-border/70 p-1.5">
                            <button
                                v-for="user in candidateUsers"
                                :key="user.id"
                                type="button"
                                class="flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                @click="toggleRecipient(user.id)"
                            >
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground">
                                    {{ initials(user.name) }}
                                </span>
                                <span class="min-w-0 flex-1 truncate">{{ user.name }}</span>
                                <span class="truncate text-xs text-muted-foreground">{{ user.job_title ?? user.email ?? '' }}</span>
                            </button>
                            <p v-if="candidateUsers.length === 0" class="px-2 py-4 text-center text-xs text-muted-foreground">{{ t('communication.noRecipients') }}</p>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="dispatch-subject">{{ t('communication.subjectLabel') }}</Label>
                        <Input id="dispatch-subject" v-model="composeSubject" :placeholder="t('communication.subjectPlaceholder')" maxlength="255" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="dispatch-body">{{ t('communication.bodyLabel') }} <span class="text-destructive-strong">*</span></Label>
                        <Textarea id="dispatch-body" v-model="composeBody" rows="4" :placeholder="t('communication.bodyPlaceholder')" required />
                    </div>

                    <label v-if="composeKind === 'direct'" class="flex cursor-pointer items-start gap-2 rounded-lg border border-border/70 bg-muted/20 p-3 text-sm">
                        <input v-model="triggerApproval" type="checkbox" class="mt-0.5 size-4 rounded border-input accent-primary" />
                        <span>
                            <span class="block font-medium">{{ t('communication.triggerApproval') }}</span>
                            <span class="mt-0.5 block text-xs text-muted-foreground">{{ t('communication.triggerApprovalHint') }}</span>
                        </span>
                    </label>

                    <p v-if="composeError" role="alert" class="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs font-medium text-destructive-strong">
                        {{ composeError }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="composeBusy" @click="composeOpen = false">{{ t('common.cancel') }}</Button>
                    <Button type="button" :loading="composeBusy" @click="submitCompose">
                        <component :is="composeKind === 'direct' ? Send : Forward" class="size-4" aria-hidden="true" />
                        {{ composeKind === 'direct' ? t('communication.sendDirect') : t('communication.sendForward') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
