<script setup lang="ts">
import SignaturePad from '@/components/SignaturePad.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/labels';
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, CheckCircle2, Clock3, PenLine, Plus, RefreshCw, Search, Settings2, Upload, X, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface ApprovalRow {
    id: number;
    user_id: number | null;
    name: string;
    job_title: string | null;
    stage: number;
    status: 'pending' | 'approved' | 'rejected' | 'revision_requested';
    status_label: string;
    reason: string | null;
    responded_at: string | null;
    signed_at: string | null;
    has_signature: boolean;
    signature_url: string | null;
    is_active_stage: boolean;
    can_respond: boolean;
    can_sign: boolean;
}

interface ApprovalSummary {
    mode: 'parallel' | 'sequential' | null;
    overall_status: string;
    stage_count: number;
    configured: boolean;
    can_configure: boolean;
    approvers: ApprovalRow[];
}

const props = defineProps<{
    meetingId: number;
    approvals: ApprovalSummary;
    users: { id: number; name: string; email?: string | null; job_title?: string | null; role?: string | null; can_approve?: boolean }[];
    canConfigure: boolean;
    currentUserId: number;
}>();

const { t } = useI18n();

const stages = computed(() => {
    const grouped = new Map<number, ApprovalRow[]>();

    for (const approval of props.approvals.approvers) {
        const rows = grouped.get(approval.stage) ?? [];
        rows.push(approval);
        grouped.set(approval.stage, rows);
    }

    return [...grouped.entries()].sort(([stageA], [stageB]) => stageA - stageB).map(([stage, items]) => ({ stage, items }));
});

const canConfigureApprovers = computed(() => props.canConfigure && props.approvals.can_configure);
const configureLabel = computed(() =>
    ['rejected', 'revision_requested'].includes(props.approvals.overall_status)
        ? t('approvals.resetApprovers')
        : props.approvals.configured
          ? t('approvals.editApprovers')
          : t('approvals.configureApprovers'),
);

function overallLabel(status: string): string {
    const key = `approvals.overall.${status}`;
    const translated = t(key);

    return translated === key ? status : translated;
}

function statusClass(status: string): string {
    return (
        {
            pending: 'bg-warning-soft text-warning-strong',
            approved: 'bg-success-soft text-success-strong',
            rejected: 'bg-destructive-soft text-destructive-strong',
            revision_requested: 'bg-info-soft text-info-strong',
        }[status] ?? 'bg-muted text-muted-foreground'
    );
}

function statusIcon(status: string) {
    if (status === 'approved') {
        return CheckCircle2;
    }

    if (status === 'rejected') {
        return XCircle;
    }

    if (status === 'revision_requested') {
        return RefreshCw;
    }

    return Clock3;
}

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

// Configure approvers ------------------------------------------------
const configureOpen = ref(false);
const configureMode = ref<'parallel' | 'sequential'>('parallel');
const selectedIds = ref<number[]>([]);
const userQuery = ref('');
const configureBusy = ref(false);
const configureError = ref('');

function openConfigure() {
    configureMode.value = props.approvals.mode ?? 'parallel';
    selectedIds.value = [];
    userQuery.value = '';
    configureError.value = '';
    configureOpen.value = true;
}

const availableUsers = computed(() => {
    const query = userQuery.value.trim().toLowerCase();

    return props.users
        .filter((user) => user.can_approve === true)
        .filter((user) => user.id !== props.currentUserId && !selectedIds.value.includes(user.id))
        .filter((user) => {
            if (!query) {
                return true;
            }

            return [user.name, user.email ?? '', user.job_title ?? '', user.role ?? ''].join(' ').toLowerCase().includes(query);
        });
});

const selectedUsers = computed(() =>
    selectedIds.value.map((id) => props.users.find((user) => user.id === id) ?? { id, name: `#${id}` }).filter(Boolean),
);

function addApprover(userId: number) {
    if (!selectedIds.value.includes(userId)) {
        selectedIds.value = [...selectedIds.value, userId];
    }
}

function removeApprover(userId: number) {
    selectedIds.value = selectedIds.value.filter((id) => id !== userId);
}

function moveApprover(index: number, direction: -1 | 1) {
    const target = index + direction;

    if (target < 0 || target >= selectedIds.value.length) {
        return;
    }

    const next = [...selectedIds.value];
    [next[index], next[target]] = [next[target], next[index]];
    selectedIds.value = next;
}

function submitConfigure() {
    if (selectedIds.value.length === 0) {
        configureError.value = t('approvals.selectAtLeastOne');
        return;
    }

    configureBusy.value = true;
    configureError.value = '';

    router.put(
        route('meetings.approvers.sync', props.meetingId),
        {
            mode: configureMode.value,
            approvers: selectedIds.value.map((user_id) => ({ user_id })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                configureOpen.value = false;
            },
            onError: (errors) => {
                const first = Object.values(errors)[0];
                configureError.value = Array.isArray(first) ? first[0] : (first ?? t('approvals.configureError'));
            },
            onFinish: () => {
                configureBusy.value = false;
            },
        },
    );
}

// Respond approval --------------------------------------------------
const responseOpen = ref(false);
const responseTarget = ref<ApprovalRow | null>(null);
const responseStatus = ref<'approved' | 'rejected' | 'revision_requested'>('approved');
const responseReason = ref('');
const responseBusy = ref(false);
const responseError = ref('');

const responseTitle = computed(() => {
    if (responseStatus.value === 'approved') {
        return t('approvals.dialog.approveTitle');
    }

    if (responseStatus.value === 'rejected') {
        return t('approvals.dialog.rejectTitle');
    }

    return t('approvals.dialog.revisionTitle');
});

const reasonRequired = computed(() => responseStatus.value !== 'approved');

function openResponse(approval: ApprovalRow, status: 'approved' | 'rejected' | 'revision_requested') {
    responseTarget.value = approval;
    responseStatus.value = status;
    responseReason.value = '';
    responseError.value = '';
    responseOpen.value = true;
}

function submitResponse() {
    const target = responseTarget.value;

    if (!target) {
        return;
    }

    if (reasonRequired.value && responseReason.value.trim() === '') {
        responseError.value = t('approvals.reasonRequired');
        return;
    }

    responseBusy.value = true;
    responseError.value = '';

    router.post(
        route('meetings.approvals.respond', { meeting: props.meetingId, approval: target.id }),
        {
            status: responseStatus.value,
            reason: responseReason.value.trim() || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                responseOpen.value = false;
            },
            onError: (errors) => {
                const first = errors.reason ?? errors.status ?? Object.values(errors)[0];
                responseError.value = Array.isArray(first) ? first[0] : (first ?? t('approvals.respondError'));
            },
            onFinish: () => {
                responseBusy.value = false;
            },
        },
    );
}

// Sign approval -----------------------------------------------------
const signingOpen = ref(false);
const signingTarget = ref<ApprovalRow | null>(null);
const signingBusy = ref(false);
const signingError = ref('');
const signatureFileInput = ref<HTMLInputElement | null>(null);

function openSignature(approval: ApprovalRow) {
    signingTarget.value = approval;
    signingError.value = '';
    signingOpen.value = true;
}

function closeSignature() {
    if (signingBusy.value) {
        return;
    }

    signingOpen.value = false;
    signingTarget.value = null;
}

function uploadSignature(file: File) {
    const target = signingTarget.value;

    if (!target) {
        return;
    }

    signingBusy.value = true;
    signingError.value = '';

    router.post(
        route('meetings.approvals.signature.store', { meeting: props.meetingId, approval: target.id }),
        { signature: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                signingOpen.value = false;
                signingTarget.value = null;
            },
            onError: (errors) => {
                const first = errors.signature ?? Object.values(errors)[0];
                signingError.value = Array.isArray(first) ? first[0] : (first ?? t('approvals.signatureError'));
            },
            onFinish: () => {
                signingBusy.value = false;
            },
        },
    );
}

function onSignatureSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';

    if (file) {
        uploadSignature(file);
    }
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-sm font-semibold">{{ t('approvals.title') }}</p>
                <p class="mt-0.5 text-xs leading-5 text-muted-foreground">
                    {{ t('approvals.description') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span
                    class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                    :class="
                        statusClass(
                            props.approvals.overall_status === 'in_progress'
                                ? 'pending'
                                : props.approvals.overall_status === 'none'
                                  ? 'pending'
                                  : props.approvals.overall_status,
                        )
                    "
                >
                    {{ overallLabel(props.approvals.overall_status === 'none' ? 'none' : props.approvals.overall_status) }}
                </span>
                <Button v-if="canConfigureApprovers" type="button" size="sm" variant="outline" @click="openConfigure">
                    <Settings2 class="size-4" aria-hidden="true" />
                    {{ configureLabel }}
                </Button>
            </div>
        </div>

        <div v-if="!props.approvals.configured" class="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-sm text-muted-foreground">
            {{ t('approvals.empty') }}
        </div>

        <div v-else class="space-y-3">
            <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                <span class="rounded-full bg-muted px-2.5 py-1 font-medium">
                    {{ props.approvals.mode === 'sequential' ? t('approvals.modeSequential') : t('approvals.modeParallel') }}
                </span>
                <span>{{
                    t('approvals.progress', {
                        done: props.approvals.approvers.filter((row) => row.status === 'approved').length,
                        total: props.approvals.approvers.length,
                    })
                }}</span>
            </div>

            <section v-for="group in stages" :key="group.stage" class="space-y-2.5 rounded-lg border border-border/70 bg-muted/10 p-3">
                <p v-if="props.approvals.mode === 'sequential'" class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                    {{ t('approvals.stage', { n: group.stage }) }}
                </p>
                <div
                    v-for="approval in group.items"
                    :key="approval.id"
                    class="rounded-lg border bg-card p-3 transition-colors"
                    :class="approval.is_active_stage && approval.status === 'pending' ? 'border-primary/40 shadow-soft-xs' : 'border-border/70'"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex min-w-0 items-start gap-2.5">
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                            >
                                {{ initials(approval.name) }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-medium">{{ approval.name }}</p>
                                    <p v-if="approval.job_title" class="mt-0.5 text-xs text-muted-foreground">{{ approval.job_title }}</p>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="statusClass(approval.status)"
                                    >
                                        <component :is="statusIcon(approval.status)" class="size-3" aria-hidden="true" />
                                        {{ approval.status_label }}
                                    </span>
                                    <span
                                        v-if="approval.is_active_stage && approval.status === 'pending'"
                                        class="inline-flex items-center gap-1 text-[11px] font-medium text-primary"
                                    >
                                        <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                        {{ t('approvals.activeStage') }}
                                    </span>
                                </div>
                                <p v-if="approval.responded_at" class="mt-0.5 text-xs text-muted-foreground">
                                    {{ formatDateTime(approval.responded_at) }}
                                </p>
                            </div>
                        </div>

                        <div v-if="approval.can_respond" class="flex flex-wrap gap-1.5">
                            <Button type="button" size="sm" @click="openResponse(approval, 'approved')">
                                <CheckCircle2 class="size-3.5" aria-hidden="true" />
                                {{ t('approvals.actions.approve') }}
                            </Button>
                            <Button type="button" size="sm" variant="outline" @click="openResponse(approval, 'revision_requested')">
                                <RefreshCw class="size-3.5" aria-hidden="true" />
                                {{ t('approvals.actions.revision') }}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="text-destructive-strong"
                                @click="openResponse(approval, 'rejected')"
                            >
                                <XCircle class="size-3.5" aria-hidden="true" />
                                {{ t('approvals.actions.reject') }}
                            </Button>
                        </div>
                        <Button
                            v-else-if="approval.can_sign && !approval.has_signature"
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="openSignature(approval)"
                        >
                            <PenLine class="size-3.5" aria-hidden="true" />
                            {{ t('approvals.sign') }}
                        </Button>
                    </div>

                    <p v-if="approval.reason" class="mt-2 rounded-md border border-border/70 bg-muted/30 p-2 text-xs leading-5 text-foreground">
                        {{ approval.reason }}
                    </p>

                    <div v-if="approval.signature_url" class="mt-2 flex flex-wrap items-end gap-3">
                        <img
                            :src="approval.signature_url"
                            :alt="t('approvals.signatureAlt', { name: approval.name })"
                            class="max-h-16 w-auto rounded border border-border bg-white p-1"
                        />
                        <p v-if="approval.signed_at" class="text-xs text-muted-foreground">
                            {{ t('approvals.signedAt', { date: formatDateTime(approval.signed_at) }) }}
                        </p>
                        <Button v-if="approval.can_sign" type="button" size="sm" variant="outline" @click="openSignature(approval)">
                            <PenLine class="size-3.5" aria-hidden="true" />
                            {{ t('approvals.replaceSignature') }}
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <Dialog v-model:open="configureOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ t('approvals.configureTitle') }}</DialogTitle>
                    <DialogDescription>{{ t('approvals.configureDescription') }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="approval-mode">{{ t('approvals.mode') }}</Label>
                        <Select id="approval-mode" v-model="configureMode">
                            <option value="parallel">{{ t('approvals.modeParallel') }}</option>
                            <option value="sequential">{{ t('approvals.modeSequential') }}</option>
                        </Select>
                        <p class="text-xs text-muted-foreground">
                            {{ configureMode === 'sequential' ? t('approvals.modeSequentialHint') : t('approvals.modeParallelHint') }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label>{{ t('approvals.selectedApprovers') }} ({{ selectedUsers.length }})</Label>
                        <p v-if="selectedUsers.length === 0" class="rounded-md border border-dashed border-border p-3 text-xs text-muted-foreground">
                            {{ t('approvals.noApproversSelected') }}
                        </p>
                        <div v-else class="space-y-1.5 rounded-lg border border-border/70 bg-muted/20 p-2">
                            <div
                                v-for="(user, index) in selectedUsers"
                                :key="user.id"
                                class="flex items-center gap-2 rounded-md bg-card px-2.5 py-2 text-sm ring-1 ring-border/70"
                            >
                                <span
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-secondary-foreground"
                                >
                                    {{ index + 1 }}
                                </span>
                                <span class="min-w-0 flex-1 truncate">{{ user.name }}</span>
                                <template v-if="configureMode === 'sequential'">
                                    <button
                                        type="button"
                                        class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40"
                                        :disabled="index === 0"
                                        :aria-label="t('approvals.moveUp', { name: user.name })"
                                        @click="moveApprover(index, -1)"
                                    >
                                        <ArrowUp class="size-3.5" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40"
                                        :disabled="index === selectedUsers.length - 1"
                                        :aria-label="t('approvals.moveDown', { name: user.name })"
                                        @click="moveApprover(index, 1)"
                                    >
                                        <ArrowDown class="size-3.5" aria-hidden="true" />
                                    </button>
                                </template>
                                <button
                                    type="button"
                                    class="rounded p-1 text-muted-foreground hover:bg-destructive-soft hover:text-destructive-strong"
                                    :aria-label="t('approvals.removeApprover', { name: user.name })"
                                    @click="removeApprover(user.id)"
                                >
                                    <X class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="approver-search">{{ t('approvals.addApprover') }}</Label>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                id="approver-search"
                                v-model="userQuery"
                                class="pl-9"
                                :placeholder="t('approvals.searchPlaceholder')"
                                autocomplete="off"
                            />
                        </div>
                        <div class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-border/70 p-1.5">
                            <button
                                v-for="user in availableUsers"
                                :key="user.id"
                                type="button"
                                class="flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                @click="addApprover(user.id)"
                            >
                                <span
                                    class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                >
                                    {{ initials(user.name) }}
                                </span>
                                <span class="min-w-0 flex-1 truncate">{{ user.name }}</span>
                                <span class="truncate text-xs text-muted-foreground">{{ user.job_title ?? user.email ?? '' }}</span>
                                <Plus class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            </button>
                            <p v-if="availableUsers.length === 0" class="px-2 py-4 text-center text-xs text-muted-foreground">
                                {{ t('approvals.noUsers') }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="configureError"
                        role="alert"
                        class="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs font-medium text-destructive-strong"
                    >
                        {{ configureError }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="configureBusy" @click="configureOpen = false">{{ t('common.cancel') }}</Button>
                    <Button type="button" :loading="configureBusy" @click="submitConfigure">{{ t('common.save') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="responseOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ responseTitle }}</DialogTitle>
                    <DialogDescription> {{ responseTarget?.name }} · {{ t('approvals.reasonHint') }} </DialogDescription>
                </DialogHeader>

                <div class="space-y-2">
                    <Label for="approval-reason">
                        {{ t('approvals.reason') }}
                        <span v-if="reasonRequired" class="text-destructive-strong">*</span>
                    </Label>
                    <Textarea
                        id="approval-reason"
                        v-model="responseReason"
                        rows="4"
                        :required="reasonRequired"
                        :placeholder="reasonRequired ? t('approvals.reasonRequiredPlaceholder') : t('approvals.reasonOptionalPlaceholder')"
                    />
                    <p v-if="responseError" role="alert" class="text-xs font-medium text-destructive-strong">{{ responseError }}</p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="responseBusy" @click="responseOpen = false">{{ t('common.cancel') }}</Button>
                    <Button
                        type="button"
                        :variant="responseStatus === 'rejected' ? 'destructive' : responseStatus === 'revision_requested' ? 'outline' : 'default'"
                        :loading="responseBusy"
                        @click="submitResponse"
                    >
                        {{
                            responseStatus === 'approved'
                                ? t('approvals.actions.approve')
                                : responseStatus === 'rejected'
                                  ? t('approvals.actions.reject')
                                  : t('approvals.actions.revision')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="signingOpen" @update:open="(open) => !open && closeSignature()">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ t('approvals.signTitle', { name: signingTarget?.name ?? '' }) }}</DialogTitle>
                    <DialogDescription>{{ t('approvals.signDescription') }}</DialogDescription>
                </DialogHeader>

                <div v-if="signingTarget" class="space-y-3">
                    <SignaturePad :processing="signingBusy" @save="uploadSignature" @cancel="closeSignature" />
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            ref="signatureFileInput"
                            id="approval-signature-upload"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="sr-only"
                            :disabled="signingBusy"
                            @change="onSignatureSelected"
                        />
                        <Button type="button" variant="outline" size="sm" :disabled="signingBusy" @click="signatureFileInput?.click()">
                            <Upload class="size-3.5" aria-hidden="true" />
                            {{ t('signatures.uploadFile') }}
                        </Button>
                    </div>
                    <p v-if="signingError" role="alert" class="text-xs font-medium text-destructive-strong">{{ signingError }}</p>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
