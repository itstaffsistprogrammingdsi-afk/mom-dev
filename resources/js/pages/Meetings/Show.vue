<script setup lang="ts">
import ActionItemFeedbackDialog from '@/components/ActionItemFeedbackDialog.vue';
import AttachmentManager from '@/components/AttachmentManager.vue';
import AttendanceBadge from '@/components/AttendanceBadge.vue';
import AvatarGroup from '@/components/AvatarGroup.vue';
import E2eSecureContent from '@/components/E2eSecureContent.vue';
import E2eUnlockDialog from '@/components/E2eUnlockDialog.vue';
import MeetingApprovalPanel from '@/components/MeetingApprovalPanel.vue';
import MeetingComments from '@/components/MeetingComments.vue';
import MeetingCommunicationPanel from '@/components/MeetingCommunicationPanel.vue';
import MeetingSignaturePanel from '@/components/MeetingSignaturePanel.vue';
import MeetingTimeline from '@/components/MeetingTimeline.vue';
import SignatureBlock from '@/components/minutes/SignatureBlock.vue';
import PageHeader from '@/components/PageHeader.vue';
import PriorityBadge from '@/components/PriorityBadge.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TagChip from '@/components/TagChip.vue';
import TrackoAssignButton from '@/components/TrackoAssignButton.vue';
import TrackoMeetingDialog from '@/components/TrackoMeetingDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { decryptContent, isCryptoAvailable, isE2eWrapper, notifyEncryptionUnlocked } from '@/lib/e2e';
import { clearDek, getDek, setDek, takePendingDek } from '@/lib/e2e-key-store';
import {
    attendanceLabels,
    confidentialityLabels,
    documentTypeClasses,
    documentTypeLabels,
    formatDate,
    formatDateTime,
    meetingTypeLabels,
} from '@/lib/labels';
import { createClientId, heartbeatPresence, leavePresence, type PresenceUser } from '@/lib/presence';
import { sanitizeE2eContent } from '@/lib/tiptap';
import { isNativePlatform, shareDocument } from '@/mobile/native';
import {
    type ActionItem,
    type BreadcrumbItem,
    type Decision,
    type Division,
    type E2eKeyMaterial,
    type E2eWrapper,
    type Meeting,
    type MeetingEditRequest,
    type MeetingSignatures,
    type Participant,
    type SharedData,
    type Tag,
} from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import {
    AlertCircle,
    AlertTriangle,
    CalendarClock,
    Check,
    CheckCircle2,
    Clock3,
    Copy,
    Download,
    ExternalLink,
    FileText,
    History,
    Info,
    ListChecks,
    Loader2,
    Lock,
    MapPin,
    Maximize2,
    MessageSquare,
    Minimize2,
    Monitor,
    MoreHorizontal,
    Paperclip,
    PenLine,
    Pencil,
    Plus,
    Printer,
    RotateCcw,
    ScanText,
    Search,
    Send,
    Share2,
    ShieldCheck,
    Tags,
    Trash2,
    Unlock,
    UserPlus,
    UserRound,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface Summary {
    id: number;
    content: {
        ringkasan?: string;
        poin?: string[];
        keputusan?: string[];
        action_items?: {
            title: string;
            description?: string | null;
            pic_name?: string | null;
            division_name?: string | null;
            due_date?: string | null;
            priority?: string | null;
        }[];
        saran_tag?: Record<string, string[]>;
    } & Record<string, unknown>;
    version: number;
    status: string;
    generation_status: string;
    error_message: string | null;
    model: string | null;
    approved_at: string | null;
    is_manually_edited?: boolean;
    edited_at?: string | null;
    editor?: { id: number; name: string } | null;
    sources?: { meeting_id: number; title: string; url?: string }[];
    usage?: Record<string, unknown>;
}

interface SummaryRevision {
    id: number;
    version: number;
    source: 'ai' | 'manual' | 'revert';
    content: {
        ringkasan?: string;
        poin?: string[];
        keputusan?: string[];
    };
    editor?: { id: number; name: string } | null;
    created_at: string | null;
}

type AiTier = 'auto' | 'expert';
type ConfirmTone = 'default' | 'danger';

const summaryModelLabels: Record<string, string> = {
    'ocg/deepseek-v4.1-flash': 'DeepSeek 4.1 Flash · Auto',
    'cx/gpt-6.1-sol': 'GPT-6.1 Sol · Expert',
};

interface Attachment {
    id: number;
    original_name: string;
    url: string | null;
    kind: string;
    category?: string | null;
    mime_type: string | null;
    size: number | null;
}

interface Version {
    id: number;
    version: number;
    reason: string;
    created_at: string;
}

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

interface TimelineEvent {
    id: number;
    type: string;
    actor: { id: number; name: string } | null;
    summary: string | null;
    payload: Record<string, unknown>;
    created_at: string | null;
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

interface CommentReply {
    id: number;
    parent_id: number | null;
    body: string;
    author_id: number | null;
    author_name: string;
    author: { id: number; name: string } | null;
    mentions: { id: number; name: string }[];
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
    mentions: { id: number; name: string }[];
    resolved_at: string | null;
    resolved_by: { id: number; name: string } | null;
    created_at: string | null;
    replies: CommentReply[];
}

interface CommentPayload {
    threads: CommentThread[];
    counts: Record<string, { total: number; unresolved: number }>;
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

interface FullMeeting extends Meeting {
    participants: Participant[];
    tags: Tag[];
    decisions: Decision[];
    action_items: ActionItem[];
    summaries: Summary[];
    attachments: Attachment[];
    versions: Version[];
    approved_by?: { id: number; name: string; job_title?: string | null } | null;
    approver?: { id: number; name: string; job_title?: string | null } | null;
    admins?: { id: number; name: string }[];
    template?: { id: number; name: string } | null;
    finalized_at: string | null;
}

const props = defineProps<{
    meeting: FullMeeting;
    contentHtml: string;
    encryption?: E2eKeyMaterial | null;
    signatures: MeetingSignatures;
    approvals: ApprovalSummary;
    timeline: TimelineEvent[];
    communications: DispatchThread[];
    communicationMembers: { id: number; name: string; email?: string | null; job_title?: string | null; role?: string | null }[];
    branchHead: { id: number; name: string; branch: { id: number; name: string } } | null;
    comments: CommentPayload;
    can: {
        update: boolean;
        finalize: boolean;
        generateAi?: boolean;
        pushTracko?: boolean;
        delete?: boolean;
        manage?: boolean;
        manageAttendance?: boolean;
        share?: boolean;
        signCreator?: boolean;
        signApprover?: boolean;
        changeConfidentiality?: boolean;
        lock?: boolean;
        unlock?: boolean;
        requestEdit?: boolean;
        reviewEditRequests?: boolean;
        manageApprovers?: boolean;
        participateCommunication?: boolean;
        participateComment?: boolean;
    };
    editRequest?: MeetingEditRequest | null;
    editRequests?: MeetingEditRequest[];
    users?: { id: number; name: string; email?: string | null; job_title?: string | null; role?: string; can_approve?: boolean }[];
    divisions?: Division[];
    topics?: { id: number; name: string }[];
    approverName?: string;
}>();

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const { t } = useI18n();
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
const isEncrypted = computed(() => Boolean(props.meeting.is_e2e_encrypted));
const locationLabel = computed(() => [props.meeting.business_location?.name, props.meeting.location].filter(Boolean).join(' · '));
const contentHtmlRef = ref<HTMLElement | null>(null);
const activeCommentAnchor = ref<{ type: string; id: string; label: string } | null>(null);
const showClientId = createClientId();
const showPresences = ref<PresenceUser[]>([]);
let showPresenceTimer: ReturnType<typeof setInterval> | null = null;

async function sendShowPresence() {
    if (document.visibilityState !== 'visible') {
        return;
    }

    showPresences.value = await heartbeatPresence(props.meeting.id, showClientId, { status: 'viewing', section: null });
}

function handleShowPresenceVisibility() {
    if (document.visibilityState === 'visible') {
        void sendShowPresence();
    } else {
        leavePresence(props.meeting.id, showClientId);
    }
}

function handleShowPresencePageHide() {
    leavePresence(props.meeting.id, showClientId);
}

const otherShowPresences = computed(() => showPresences.value.filter((presence) => !presence.is_self));
const decryptedContent = ref<JSONContent | null>(null);
const unlockOpen = ref(false);
const unlockError = ref('');
const cryptoAvailable = isCryptoAvailable();
const wrapper = computed<E2eWrapper | null>(() => (isE2eWrapper(props.meeting.content) ? props.meeting.content : null));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.documents'), href: '/notulen' },
    { title: props.meeting.title, href: `/notulen/${props.meeting.id}` },
]);

type MeetingTab = 'summary' | 'content' | 'ai' | 'tasks' | 'attachments' | 'participants';

const activeTab = ref<MeetingTab>('summary');
const meetingTabs = computed(() =>
    [
        { key: 'summary' as const, label: t('meetings.detail.summary'), icon: Info },
        { key: 'content' as const, label: t('meetings.detail.content'), icon: FileText },
        { key: 'ai' as const, label: t('ai.title'), icon: ScanText },
        { key: 'tasks' as const, label: t('meetings.detail.followUps'), icon: ListChecks },
        { key: 'attachments' as const, label: t('meetings.detail.attachments'), icon: Paperclip },
        { key: 'participants' as const, label: t('meetings.detail.attendance'), icon: Users },
    ].filter((tab) => !isEncrypted.value || tab.key !== 'ai'),
);

function tabClass(tab: MeetingTab): string {
    return activeTab.value === tab ? '' : 'max-xl:hidden';
}

function selectTab(tab: MeetingTab) {
    activeTab.value = tab;
    nextTick(() => {
        document.getElementById('meeting-tab-content')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
}

const aiConsent = ref(false);
const editingTaskId = ref<number | null>(null);
const feedbackTaskId = ref<number | null>(null);
const feedbackPendingStatus = ref<string | null>(null);
const shareOpen = ref(false);
const documentWide = ref(false);
const copiedSummaryId = ref<number | null>(null);
let copyTimer: ReturnType<typeof setTimeout> | null = null;

function toggleDocumentWide() {
    documentWide.value = !documentWide.value;
}

function openUnlock() {
    if (!cryptoAvailable) {
        unlockError.value = t('encryption.browserUnsupported');

        return;
    }

    if (!props.encryption || !wrapper.value) {
        unlockError.value = t('encryption.invalidData');

        return;
    }

    unlockError.value = '';
    unlockOpen.value = true;
}

let hydrateRequestId = 0;

async function hydrateEncryptedContent() {
    const requestId = ++hydrateRequestId;

    if (!cryptoAvailable) {
        unlockError.value = t('encryption.browserUnsupported');

        return;
    }

    if (!props.encryption || !wrapper.value) {
        unlockError.value = t('encryption.invalidData');

        return;
    }

    let dek = getDek(user.value.id, props.meeting.id);

    if (!dek) {
        dek = takePendingDek(user.value.id, wrapper.value.ciphertext);

        if (dek) {
            setDek(user.value.id, props.meeting.id, dek);
        }
    }

    if (!dek) {
        return;
    }

    try {
        const content = sanitizeE2eContent(await decryptContent(dek, wrapper.value));

        if (requestId !== hydrateRequestId) {
            return;
        }

        decryptedContent.value = content;
        void notifyEncryptionUnlocked(props.meeting.id);
    } catch {
        if (requestId !== hydrateRequestId) {
            return;
        }

        clearDek(user.value.id, props.meeting.id);
        unlockError.value = t('encryption.invalidData');
    }
}

function handleUnlocked(content: JSONContent) {
    decryptedContent.value = content;
    unlockOpen.value = false;
    unlockError.value = '';
}

watch(wrapper, () => {
    if (!isEncrypted.value) {
        return;
    }

    decryptedContent.value = null;
    unlockError.value = '';
    void hydrateEncryptedContent();
});

function handleDocumentWideEscape(event: KeyboardEvent) {
    if (event.key === 'Escape' && documentWide.value) {
        documentWide.value = false;
    }
}

watch(documentWide, (open) => {
    document.body.classList.toggle('overflow-hidden', open);
});

const decisionForm = useForm({
    content: '',
    topic_id: '',
    decided_at: '',
});
const editingDecisionId = ref<number | null>(null);

function resetDecisionForm() {
    editingDecisionId.value = null;
    decisionForm.reset();
    decisionForm.clearErrors();
}

function editDecision(decision: Decision) {
    editingDecisionId.value = decision.id;
    decisionForm.content = decision.content;
    decisionForm.topic_id = decision.topic?.id ? String(decision.topic.id) : '';
    decisionForm.decided_at = decision.decided_at ?? '';
}

function submitDecision() {
    const options = {
        preserveScroll: true,
        onSuccess: () => resetDecisionForm(),
    };

    if (editingDecisionId.value) {
        decisionForm.patch(route('decisions.update', editingDecisionId.value), options);
    } else {
        decisionForm.post(route('decisions.store', props.meeting.id), options);
    }
}

function deleteDecision(decision: Decision) {
    askConfirm(
        {
            title: t('meetings.show.deleteDecisionTitle'),
            description: t('meetings.show.deleteDecisionBody'),
            label: t('meetings.show.deleteDecisionLabel'),
            tone: 'danger',
        },
        () => router.delete(route('decisions.destroy', decision.id), { preserveScroll: true }),
    );
}

const shareForm = useForm({
    recipients: '',
    message: '',
    include_pdf: true,
    confirm_share: false,
    password: '',
    password_confirmation: '',
});
const shareSearch = ref('');
const shareManualEmail = ref('');
const shareManualError = ref('');
const shareRecipientEmails = computed(() =>
    shareForm.recipients
        .split(',')
        .map((email) => email.trim().toLowerCase())
        .filter(Boolean),
);
const shareRecipients = computed(() =>
    shareRecipientEmails.value.map((email) => {
        const candidate = (props.users ?? []).find((user) => user.email?.toLowerCase() === email);

        return { email, name: candidate?.name ?? null };
    }),
);
const shareUserResults = computed(() => {
    const query = shareSearch.value.trim().toLowerCase();

    if (query === '') {
        return [];
    }

    const selected = new Set(shareRecipientEmails.value);

    return (props.users ?? [])
        .filter((candidate) => candidate.email && !selected.has(candidate.email.toLowerCase()))
        .filter((candidate) => candidate.name.toLowerCase().includes(query) || (candidate.email ?? '').toLowerCase().includes(query))
        .slice(0, 6);
});

function addShareEmail(email: string): boolean {
    const normalized = email.trim().toLowerCase();

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalized)) {
        shareManualError.value = t('meetings.show.shareRecipientInvalid');

        return false;
    }

    if (!shareRecipientEmails.value.includes(normalized)) {
        shareForm.recipients = [...shareRecipientEmails.value, normalized].join(', ');
    }

    shareManualError.value = '';

    return true;
}

function addShareUser(candidate: { email?: string | null }) {
    if (candidate.email && addShareEmail(candidate.email)) {
        shareSearch.value = '';
    }
}

function handleShareSearchEnter() {
    const query = shareSearch.value.trim();

    if (query.includes('@')) {
        if (addShareEmail(query)) {
            shareSearch.value = '';
        }

        return;
    }

    const first = shareUserResults.value[0];

    if (first) {
        addShareUser(first);
    }
}

function addManualShareEmail() {
    const emails = shareManualEmail.value
        .split(',')
        .map((email) => email.trim())
        .filter(Boolean);

    if (emails.length === 0) {
        return;
    }

    const allValid = emails.every((email) => addShareEmail(email));

    if (allValid) {
        shareManualEmail.value = '';
    }
}

function removeShareRecipient(email: string) {
    shareForm.recipients = shareRecipientEmails.value.filter((candidate) => candidate !== email).join(', ');
}

function resetShareRecipients() {
    shareForm.recipients = '';
    shareSearch.value = '';
    shareManualEmail.value = '';
    shareManualError.value = '';
}

const editRequestOpen = ref(false);
const editRequestForm = useForm({ message: '' });
const editRequestState = computed(() => props.editRequest?.status ?? null);
const pendingEditRequests = computed(() => (props.editRequests ?? []).filter((request) => request.status === 'pending'));
const processedEditRequests = computed(() => (props.editRequests ?? []).filter((request) => request.status !== 'pending'));
const orderedEditRequests = computed(() => [...pendingEditRequests.value, ...processedEditRequests.value]);
const requestEditLabel = computed(() =>
    editRequestState.value === 'rejected' || editRequestState.value === 'revoked'
        ? t('meetings.editRequest.actionAgain')
        : t('meetings.editRequest.action'),
);
const editRequestStatusClasses: Record<string, string> = {
    pending: 'border-warning/30 bg-warning/10 text-warning-strong',
    approved: 'border-success/30 bg-success/10 text-success-strong',
    rejected: 'border-destructive/30 bg-destructive/10 text-destructive-strong',
    revoked: 'border-border bg-muted text-muted-foreground',
};

function openEditRequest() {
    editRequestForm.clearErrors();
    editRequestForm.reset();
    editRequestOpen.value = true;
}

function submitEditRequest() {
    editRequestForm.post(route('meetings.edit-requests.store', props.meeting.id), {
        preserveScroll: true,
        onSuccess: () => {
            editRequestOpen.value = false;
            editRequestForm.reset();
        },
    });
}

function reviewEditRequest(editRequest: MeetingEditRequest, status: 'approved' | 'rejected' | 'revoked') {
    router.patch(
        route('meetings.edit-requests.update', { meeting: props.meeting.id, editRequest: editRequest.id }),
        { status },
        { preserveScroll: true },
    );
}

function editRequestStatusLabel(status: string): string {
    return t(`meetings.editRequest.status.${status}`);
}

const taskForm = reactive({
    title: '',
    description: '',
    pic_id: '',
    division_id: '',
    due_date: '',
    response_hours: '24',
    priority: 'medium',
    status: 'new',
    encrypt: false,
});

const editTaskForm = reactive({
    title: '',
    description: '',
    pic_id: '',
    division_id: '',
    due_date: '',
    response_hours: '24',
    priority: 'medium',
    status: 'new',
    encrypt: false,
});

const confirmState = reactive<{
    open: boolean;
    title: string;
    description: string;
    label: string;
    tone: ConfirmTone;
    kind: 'default' | 'finalize';
    action: (() => void) | null;
}>({
    open: false,
    title: '',
    description: '',
    label: t('meetings.show.continue'),
    tone: 'default',
    kind: 'default',
    action: null,
});
const finalizeApproverId = ref('');

const canManage = computed(() => props.can.manage ?? props.can.update);
const canManageAttendance = computed(() => props.can.manageAttendance ?? props.can.manage ?? props.can.update);
const notetakerName = computed(() => props.meeting.notetaker_name?.trim() || props.meeting.notetaker?.name || props.meeting.creator?.name || '-');
const notetakerJobTitle = computed(() => props.meeting.notetaker?.job_title || props.meeting.creator?.job_title || null);
const approverDisplayName = computed(
    () =>
        props.meeting.approver_name?.trim() ||
        props.meeting.approver?.name ||
        props.signatures.approver?.name ||
        props.approverName ||
        t('minutes.chair'),
);
const approverJobTitle = computed(() => props.meeting.approver?.job_title || props.meeting.approved_by?.job_title || null);
const selectedFeedbackTask = computed(() => props.meeting.action_items.find((task) => task.id === feedbackTaskId.value) ?? null);
const requiresShareConfirmation = computed(() => ['restricted', 'secret'].includes(props.meeting.confidentiality));
const isSecretDocument = computed(() => props.meeting.confidentiality === 'secret');
const requiresSharePassword = computed(() => isSecretDocument.value && !isEncrypted.value);
const shareConfirmText = computed(() =>
    requiresSharePassword.value
        ? t('meetings.show.shareConfirmSecret', { label: confidentialityLabels[props.meeting.confidentiality] })
        : t('meetings.show.shareConfirm', { label: confidentialityLabels[props.meeting.confidentiality] }),
);
const taskUsers = computed(() => props.users ?? []);
const taskDivisions = computed(() => props.divisions ?? []);
const finalizeApproverOptions = computed(() =>
    (props.users ?? []).filter((candidate) => candidate.id !== user.value?.id && candidate.can_approve === true),
);
const canGenerate = computed(() => Boolean(props.can.generateAi) && !isEncrypted.value && props.meeting.status !== 'locked');

type TrackoSyncStatus = 'idle' | 'queued' | 'processing' | 'completed' | 'partial' | 'failed';

interface TrackoStatusPayload {
    tracko_card_id: string | null;
    tracko_card_url: string | null;
    tracko_board_name: string | null;
    status: TrackoSyncStatus;
    is_stale: boolean;
    error: string | null;
    attachments: { total: number; synced: number; failed: number; skipped: number; pending: number };
    tasks: { total: number; created: number; failed: number; pending: number };
    errors: { type: string; name: string; status: string; message: string | null }[];
}

const toast = useToast();
const trackoDialogOpen = ref(false);
const trackoStatus = ref<TrackoSyncStatus>((props.meeting.tracko_sync_status as TrackoSyncStatus) ?? 'idle');
const trackoStatusDetails = ref<TrackoStatusPayload | null>(null);
let trackoPollTimer: ReturnType<typeof setInterval> | null = null;
let trackoReloaded = false;

const canPushTracko = computed(
    () =>
        Boolean(props.can.pushTracko) &&
        !isEncrypted.value &&
        props.meeting.status !== 'locked' &&
        props.meeting.confidentiality !== 'secret' &&
        !props.meeting.tracko_card_id,
);

const trackoHasRetryableItems = computed(() => {
    const details = trackoStatusDetails.value;

    if (!details) {
        return true;
    }

    return details.attachments.failed > 0 || details.attachments.pending > 0 || details.tasks.failed > 0 || details.tasks.pending > 0;
});

const canRetryTracko = computed(
    () =>
        Boolean(props.meeting.tracko_card_id) &&
        !isEncrypted.value &&
        ['partial', 'failed'].includes(trackoStatus.value) &&
        trackoHasRetryableItems.value &&
        Boolean(props.can.finalize) &&
        props.meeting.status !== 'locked',
);

const trackoProcessing = computed(() => ['queued', 'processing'].includes(trackoStatus.value));

const trackoBannerVisible = computed(
    () => !isEncrypted.value && Boolean(props.meeting.tracko_card_id) && ['queued', 'processing', 'partial', 'failed'].includes(trackoStatus.value),
);

const trackoStatusLabel = computed(() => {
    if (trackoStatusDetails.value?.is_stale) {
        return t('meetings.show.trackoStale');
    }

    const labels: Record<TrackoSyncStatus, string> = {
        idle: t('meetings.show.trackoIdle'),
        queued: t('meetings.show.trackoQueued'),
        processing: t('meetings.show.trackoProcessing'),
        completed: t('meetings.show.trackoCompleted'),
        partial: t('meetings.show.trackoPartial'),
        failed: t('meetings.show.trackoFailed'),
    };

    return labels[trackoStatus.value];
});

const trackoStatusDescription = computed(() => {
    if (trackoStatusDetails.value?.is_stale) {
        return t('meetings.show.trackoStaleBody');
    }

    const details = trackoStatusDetails.value;

    if (trackoStatus.value === 'processing') {
        if (!details) {
            return t('meetings.show.trackoSending');
        }

        return t('meetings.show.trackoProgress', {
            synced: details.attachments.synced,
            attachments: details.attachments.total,
            created: details.tasks.created,
            tasks: details.tasks.total,
        });
    }

    if (trackoStatus.value === 'partial') {
        const problems = details ? details.attachments.failed + details.attachments.skipped + details.tasks.failed : 0;

        return problems > 0 ? t('meetings.show.trackoPartialBody', { n: problems }) : t('meetings.show.trackoPartialBodyPlain');
    }

    if (trackoStatus.value === 'failed') {
        return details?.error ?? t('meetings.show.trackoFailedBody');
    }

    return t('meetings.show.trackoWaiting');
});

function stopTrackoPolling() {
    if (trackoPollTimer !== null) {
        clearInterval(trackoPollTimer);
        trackoPollTimer = null;
    }
}

async function fetchTrackoStatus(reloadOnFinal = true) {
    try {
        const response = await fetch(route('meetings.tracko.status', props.meeting.id), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as { data?: TrackoStatusPayload };

        if (!payload.data) {
            return;
        }

        trackoStatusDetails.value = payload.data;
        trackoStatus.value = payload.data.status;

        if (!['queued', 'processing'].includes(payload.data.status)) {
            stopTrackoPolling();

            if (reloadOnFinal && !trackoReloaded) {
                trackoReloaded = true;
                router.reload();
            }
        }
    } catch {
        // Biarkan polling berikutnya mencoba lagi.
    }
}

function startTrackoPolling() {
    if (trackoPollTimer !== null) {
        return;
    }

    trackoReloaded = false;
    void fetchTrackoStatus();
    trackoPollTimer = setInterval(() => void fetchTrackoStatus(), 3000);
}

async function retryTracko() {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    try {
        const response = await fetch(route('meetings.tracko.retry', props.meeting.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const payload = (await response.json().catch(() => ({}))) as { message?: string };

        if (!response.ok) {
            toast.error(t('meetings.show.resendFailed'), payload.message ?? t('meetings.show.resendFailedBody'));
            return;
        }

        toast.success(t('meetings.show.resendSuccess'), t('meetings.show.resendSuccessBody'));
        trackoStatus.value = 'queued';
        trackoStatusDetails.value = null;
        startTrackoPolling();
    } catch {
        toast.error(t('meetings.show.resendFailed'), t('meetings.show.resendFailedBody'));
    }
}

onMounted(() => {
    if (trackoProcessing.value) {
        startTrackoPolling();
        return;
    }

    if (['partial', 'failed'].includes(trackoStatus.value)) {
        void fetchTrackoStatus(false);
    }
});

onBeforeUnmount(stopTrackoPolling);

onMounted(() => {
    if (isEncrypted.value) {
        void hydrateEncryptedContent();
    }
});

onMounted(() => document.addEventListener('keydown', handleDocumentWideEscape));
onBeforeUnmount(() => document.removeEventListener('keydown', handleDocumentWideEscape));

const responseHourOptions = ['1', '4', '24', '48'];

const summaryStatusLabels = computed<Record<string, string>>(() => ({
    draft: t('meetings.show.summaryDraft'),
    approved: t('meetings.show.summaryApproved'),
    rejected: t('meetings.show.summaryRejected'),
}));

const summaryGenerationLabels = computed<Record<string, string>>(() => ({
    queued: t('meetings.show.genQueued'),
    processing: t('meetings.show.genProcessing'),
    completed: t('meetings.show.genCompleted'),
    failed: t('meetings.show.genFailed'),
}));

const aiSummaries = ref<Summary[]>([...props.meeting.summaries]);
const aiPollAttempts = ref(0);
let aiPollTimer: ReturnType<typeof setInterval> | null = null;
let aiReloaded = false;

const hasPendingAiSummary = computed(() => aiSummaries.value.some((summary) => ['queued', 'processing'].includes(summary.generation_status)));
const doneTaskCount = computed(() => props.meeting.action_items.filter((task) => task.status === 'done').length);
const openTaskCount = computed(() => props.meeting.action_items.filter((task) => !['done', 'cancelled'].includes(task.status)).length);
const previewTasks = computed(() => props.meeting.action_items.slice(0, 3));
const taskProgress = computed(() => {
    if (props.meeting.action_items.length === 0) {
        return 0;
    }

    return Math.round((doneTaskCount.value / props.meeting.action_items.length) * 100);
});
const participants = computed(() =>
    props.meeting.participants.map((participant) => ({
        id: participant.id,
        userId: participant.user?.id ?? null,
        name: participant.user?.name ?? participant.name ?? participant.email ?? t('meetings.show.untitled'),
        attendance: participant.attendance,
    })),
);
const attendanceCounts = computed(() => {
    const counts = { invited: 0, present: 0, absent: 0, excused: 0 };

    for (const participant of participants.value) {
        counts[participant.attendance] += 1;
    }

    return counts;
});
const attendanceBusy = ref(false);

function updateAttendance(participantId: number, attendance: string) {
    router.patch(
        route('meeting-participants.attendance', { meeting: props.meeting.id, participant: participantId }),
        { attendance },
        { preserveScroll: true },
    );
}

function markAllPresent() {
    if (attendanceBusy.value || participants.value.length === 0) {
        return;
    }

    attendanceBusy.value = true;

    router.patch(
        route('meetings.attendance.mark-present', props.meeting.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                attendanceBusy.value = false;
            },
        },
    );
}

watch(
    () => props.meeting.summaries,
    (summaries) => {
        aiSummaries.value = summaries;
    },
);

async function fetchAiSummaries() {
    const wasPending = hasPendingAiSummary.value;

    try {
        const response = await fetch(route('meetings.ai.status', props.meeting.id), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as { summaries: Summary[] };
        aiSummaries.value = payload.summaries;

        if (wasPending && !hasPendingAiSummary.value && !aiReloaded) {
            aiReloaded = true;
            router.reload({ only: ['meeting'] });
        }
    } catch {
        return;
    }
}

function stopAiPolling() {
    if (aiPollTimer) {
        clearInterval(aiPollTimer);
        aiPollTimer = null;
    }
}

function startAiPolling() {
    if (aiPollTimer) {
        return;
    }

    aiPollAttempts.value = 0;
    aiReloaded = false;

    aiPollTimer = setInterval(async () => {
        aiPollAttempts.value += 1;

        await fetchAiSummaries();

        if (!hasPendingAiSummary.value || aiPollAttempts.value >= 120) {
            stopAiPolling();
        }
    }, 2500);
}

watch(
    hasPendingAiSummary,
    (pending) => {
        if (pending) {
            startAiPolling();
        } else {
            stopAiPolling();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    stopAiPolling();
    document.body.classList.remove('overflow-hidden');

    if (copyTimer) {
        clearTimeout(copyTimer);
    }
});

function initials(name?: string | null): string {
    if (!name) {
        return '-';
    }

    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function tagHref(tag: Tag): string | undefined {
    if (!tag.target_id) {
        return undefined;
    }

    if (tag.type === 'division') {
        return route('divisions.show-id', tag.target_id);
    }

    if (tag.type === 'person') {
        return route('people.show', tag.target_id);
    }

    return route('topics.show-id', tag.target_id);
}

function askConfirm(
    options: { title: string; description: string; label: string; tone?: ConfirmTone; kind?: 'default' | 'finalize' },
    action: () => void,
) {
    Object.assign(confirmState, {
        open: true,
        title: options.title,
        description: options.description,
        label: options.label,
        tone: options.tone ?? 'default',
        kind: options.kind ?? 'default',
        action,
    });
}

function runConfirm() {
    const action = confirmState.action;
    confirmState.open = false;
    confirmState.action = null;
    action?.();
}

function finalize() {
    const isMeeting = props.meeting.document_type === 'meeting';
    finalizeApproverId.value = props.meeting.approver?.id ? String(props.meeting.approver.id) : '';

    askConfirm(
        {
            title: isMeeting ? t('meetings.show.finalizeTitleMeeting') : t('meetings.show.finalizeTitleDocument'),
            description: t('meetings.show.finalizeDescription'),
            label: isMeeting ? t('meetings.show.finalizeLabelMeeting') : t('meetings.show.finalizeLabelDocument'),
            kind: 'finalize',
        },
        () => router.post(route('meetings.finalize', props.meeting.id), { approver_id: finalizeApproverId.value || null }, { preserveScroll: true }),
    );
}

function lockMeeting() {
    router.post(
        route('meetings.lock', props.meeting.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => clearDek(user.value.id, props.meeting.id),
        },
    );
}

function unlockMeeting() {
    router.post(route('meetings.unlock', props.meeting.id), {}, { preserveScroll: true });
}

function generateAi(tier: AiTier = 'auto') {
    if (props.meeting.confidentiality === 'secret' && !aiConsent.value) {
        if (!window.confirm(t('meetings.show.aiConfirm'))) {
            return;
        }

        aiConsent.value = true;
    }

    router.post(route('meetings.ai.generate', props.meeting.id), { ai_consent: aiConsent.value, model_tier: tier }, { preserveScroll: true });
}

function summaryToText(summary: Summary): string {
    const lines: string[] = [];

    if (summary.content.ringkasan) {
        lines.push(summary.content.ringkasan);
    }

    if (summary.content.poin?.length) {
        lines.push('', t('meetings.show.aiPoints'));

        for (const point of summary.content.poin) {
            lines.push(`- ${point}`);
        }
    }

    if (summary.content.keputusan?.length) {
        lines.push('', t('meetings.show.aiDecisions'));

        for (const decision of summary.content.keputusan) {
            lines.push(`- ${decision}`);
        }
    }

    if (summary.content.action_items?.length) {
        lines.push('', t('meetings.show.aiActions'));

        for (const item of summary.content.action_items) {
            const owner = item.pic_name ?? item.division_name;
            const due = item.due_date ? `, tenggat ${formatDate(item.due_date)}` : '';
            lines.push(`- ${item.title}${owner ? ` (${owner})` : ''}${due}`);
        }
    }

    return lines.join('\n');
}

async function copySummary(summary: Summary) {
    try {
        await navigator.clipboard.writeText(summaryToText(summary));
        copiedSummaryId.value = summary.id;

        if (copyTimer) {
            clearTimeout(copyTimer);
        }

        copyTimer = setTimeout(() => {
            copiedSummaryId.value = null;
        }, 2000);
    } catch {
        copiedSummaryId.value = null;
    }
}

function openShare() {
    if (isNativePlatform() && !requiresSharePassword.value) {
        void shareDocument(props.meeting.title, route('meetings.show', props.meeting.id));

        return;
    }

    if (isEncrypted.value) {
        shareForm.include_pdf = false;
    }

    shareForm.clearErrors();
    shareManualError.value = '';
    shareOpen.value = true;
}

function submitShare() {
    if (shareManualEmail.value.trim() !== '') {
        addManualShareEmail();

        if (shareManualError.value) {
            return;
        }
    }

    shareForm.recipients = shareRecipientEmails.value.join(', ');

    shareForm.post(route('meetings.share', props.meeting.id), {
        preserveScroll: true,
        onSuccess: () => {
            shareOpen.value = false;
            shareForm.reset();
            resetShareRecipients();
        },
    });
}

function approveSummary(summary: Summary) {
    router.post(route('ai-summaries.approve', summary.id), {}, { preserveScroll: true });
}

function rejectSummary(summary: Summary) {
    router.post(route('ai-summaries.reject', summary.id), {}, { preserveScroll: true });
}

function applySummary(summary: Summary) {
    router.post(route('ai-summaries.apply', summary.id), {}, { preserveScroll: true });
}

const editingSummary = ref<Summary | null>(null);
const editSummaryForm = reactive({ ringkasan: '', poin: '', keputusan: '' });
const editSummaryBusy = ref(false);
const editSummaryError = ref('');

const historySummary = ref<Summary | null>(null);
const historyRevisions = ref<SummaryRevision[]>([]);
const historyLoading = ref(false);
const historyError = ref('');

function openSummaryEdit(summary: Summary) {
    editingSummary.value = summary;
    editSummaryForm.ringkasan = summary.content.ringkasan ?? '';
    editSummaryForm.poin = (summary.content.poin ?? []).join('\n');
    editSummaryForm.keputusan = (summary.content.keputusan ?? []).join('\n');
    editSummaryError.value = '';
}

function splitSummaryLines(value: string): string[] {
    return value
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter((line) => line !== '');
}

function submitSummaryEdit() {
    const summary = editingSummary.value;

    if (!summary || editSummaryBusy.value) {
        return;
    }

    editSummaryBusy.value = true;
    editSummaryError.value = '';

    router.patch(
        route('ai-summaries.update', summary.id),
        {
            content: {
                ringkasan: editSummaryForm.ringkasan.trim(),
                poin: splitSummaryLines(editSummaryForm.poin),
                keputusan: splitSummaryLines(editSummaryForm.keputusan),
            },
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingSummary.value = null;
            },
            onError: (errors) => {
                const first = Object.values(errors)[0];
                editSummaryError.value = Array.isArray(first) ? first[0] : (first ?? t('ai.editError'));
            },
            onFinish: () => {
                editSummaryBusy.value = false;
            },
        },
    );
}

function revertSummary(summary: Summary) {
    askConfirm(
        {
            title: t('ai.revertTitle'),
            description: t('ai.revertDescription', { n: summary.version }),
            label: t('ai.revertLabel'),
            tone: 'default',
        },
        () => router.post(route('ai-summaries.revert', summary.id), {}, { preserveScroll: true }),
    );
}

async function openSummaryHistory(summary: Summary) {
    historySummary.value = summary;
    historyRevisions.value = [];
    historyError.value = '';
    historyLoading.value = true;

    try {
        const response = await fetch(route('ai-summaries.revisions', summary.id), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('request failed');
        }

        const payload = (await response.json()) as { revisions?: SummaryRevision[] };
        historyRevisions.value = payload.revisions ?? [];
    } catch {
        historyError.value = t('ai.historyError');
    } finally {
        historyLoading.value = false;
    }
}

function revisionSourceLabel(source: string): string {
    if (source === 'manual') {
        return t('ai.sourceManual');
    }

    if (source === 'revert') {
        return t('ai.sourceRevert');
    }

    return t('ai.sourceAi');
}

function decorateCommentAnchors() {
    const container = contentHtmlRef.value;

    if (!container || isEncrypted.value) {
        return;
    }

    container.querySelectorAll('.comment-anchor-btn').forEach((element) => element.remove());

    container.querySelectorAll<HTMLElement>('[data-block-id]').forEach((element) => {
        const id = element.dataset.blockId;

        if (!id) {
            return;
        }

        const type = element.tagName.toLowerCase() === 'tr' ? 'sheet_row' : 'doc_block';

        if (type === 'sheet_row' && !element.querySelector('td')) {
            return;
        }

        const count = props.comments.counts[`${type}:${id}`] ?? { total: 0, unresolved: 0 };
        const active = activeCommentAnchor.value?.type === type && activeCommentAnchor.value?.id === id;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'comment-anchor-btn';
        button.dataset.commentAnchorId = id;
        button.dataset.commentAnchorType = type;
        button.dataset.unresolved = count.unresolved > 0 ? 'true' : 'false';
        button.dataset.active = active ? 'true' : 'false';
        button.setAttribute('aria-label', t('comments.anchorAria'));
        button.textContent = count.total > 0 ? t('comments.anchorButtonCount', { n: count.total }) : t('comments.anchorButton');

        if (type === 'sheet_row') {
            const target = element.querySelector('td:last-child') ?? element;
            target.appendChild(button);
        } else {
            element.appendChild(button);
        }
    });
}

function handleContentClick(event: MouseEvent) {
    const button = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-comment-anchor-id]');

    if (!button) {
        return;
    }

    const id = button.dataset.commentAnchorId;
    const type = button.dataset.commentAnchorType;

    if (!id || !type) {
        return;
    }

    const existing = props.comments.threads.find((thread) => thread.anchor_type === type && thread.anchor_id === id);
    const block = button.closest<HTMLElement>('[data-block-id]');
    let label = existing?.anchor_label ?? '';

    if (!label && block) {
        const clone = block.cloneNode(true) as HTMLElement;
        clone.querySelectorAll('.comment-anchor-btn').forEach((element) => element.remove());
        label = (clone.textContent ?? '').replace(/\s+/g, ' ').trim().slice(0, 180);
    }

    activeCommentAnchor.value = { type, id, label: label || t('comments.untitledPoint') };
    decorateCommentAnchors();
    activeTab.value = 'summary';
    nextTick(() => document.getElementById('komentar')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
}

function selectCommentAnchor(anchor: { type: string; id: string; label: string }) {
    activeCommentAnchor.value = anchor;
    decorateCommentAnchors();
}

function clearCommentAnchor() {
    activeCommentAnchor.value = null;
    decorateCommentAnchors();
}

watch(
    () => [props.contentHtml, props.comments, isEncrypted.value],
    () => {
        nextTick(decorateCommentAnchors);
    },
    { deep: true },
);

onMounted(() => {
    nextTick(decorateCommentAnchors);
    void sendShowPresence();
    showPresenceTimer = setInterval(() => void sendShowPresence(), 10_000);
    document.addEventListener('visibilitychange', handleShowPresenceVisibility);
    window.addEventListener('pagehide', handleShowPresencePageHide);
});

onBeforeUnmount(() => {
    if (showPresenceTimer) {
        clearInterval(showPresenceTimer);
    }

    document.removeEventListener('visibilitychange', handleShowPresenceVisibility);
    window.removeEventListener('pagehide', handleShowPresencePageHide);
    leavePresence(props.meeting.id, showClientId);
});

function autoAppliedLabel(summary: Summary): string | null {
    const applied = summary.usage?.auto_applied as { decisions?: number; action_items?: number } | undefined;

    if (!applied) {
        return null;
    }

    const decisions = applied.decisions ?? 0;
    const actionItems = applied.action_items ?? 0;

    if (decisions === 0 && actionItems === 0) {
        return null;
    }

    return `${decisions} keputusan dan ${actionItems} tindak lanjut diisi otomatis ke notulen.`;
}

function updateTaskStatus(task: ActionItem, status: string) {
    if (task.status === 'new' && status === 'in_progress') {
        feedbackPendingStatus.value = 'in_progress';
        feedbackTaskId.value = task.id;
        return;
    }

    router.patch(route('action-items.status', task.id), { status }, { preserveScroll: true });
}

function canEditTask(task: ActionItem) {
    return task.can_view_content !== false && (canManage.value || task.pic?.id === user.value.id);
}

function taskTitle(task: ActionItem) {
    return task.is_encrypted && task.can_view_content === false ? t('tasks.encryptedTitle') : task.title;
}

function openFeedback(task: ActionItem) {
    feedbackPendingStatus.value = null;
    feedbackTaskId.value = task.id;
}

function addTask() {
    router.post(
        route('action-items.store', props.meeting.id),
        { ...taskForm },
        {
            preserveScroll: true,
            onSuccess: () => {
                Object.assign(taskForm, {
                    title: '',
                    description: '',
                    pic_id: '',
                    division_id: '',
                    due_date: '',
                    response_hours: '24',
                    priority: 'medium',
                    status: 'new',
                    encrypt: false,
                });
            },
        },
    );
}

function startEditTask(task: ActionItem) {
    editingTaskId.value = task.id;
    Object.assign(editTaskForm, {
        title: task.title,
        description: task.description ?? '',
        pic_id: task.pic?.id ? String(task.pic.id) : '',
        division_id: task.division?.id ? String(task.division.id) : '',
        due_date: task.due_date ? String(task.due_date).slice(0, 10) : '',
        response_hours: String(task.response_hours ?? 24),
        priority: task.priority ?? 'medium',
        status: task.status,
        encrypt: Boolean(task.is_encrypted),
    });
}

function saveEditTask(task: ActionItem) {
    router.patch(
        route('action-items.update', task.id),
        { ...editTaskForm },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingTaskId.value = null;
            },
        },
    );
}

function deleteTask(task: ActionItem) {
    askConfirm(
        {
            title: t('meetings.show.deleteTaskTitle'),
            description: t('meetings.show.deleteTaskBody', { title: taskTitle(task) }),
            label: t('meetings.show.deleteTaskLabel'),
            tone: 'danger',
        },
        () => router.delete(route('action-items.destroy', task.id), { preserveScroll: true }),
    );
}

function deleteMeeting() {
    askConfirm(
        {
            title: t('meetings.show.deleteDocumentTitle'),
            description: t('meetings.show.deleteDocumentBody', { title: props.meeting.title }),
            label: t('meetings.show.deleteDocumentLabel'),
            tone: 'danger',
        },
        () => router.delete(route('meetings.destroy', props.meeting.id)),
    );
}

function restoreVersion(version: Version) {
    askConfirm(
        {
            title: t('meetings.show.restoreTitle', { n: version.version }),
            description: t('meetings.show.restoreBody'),
            label: t('meetings.show.restoreLabel'),
            tone: 'danger',
        },
        () => router.post(route('meetings.versions.restore', { meeting: props.meeting.id, version: version.id }), {}, { preserveScroll: true }),
    );
}
</script>

<template>
    <Head :title="props.meeting.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-[2200px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8">
            <PageHeader :title="props.meeting.title">
                <template #actions>
                    <div class="flex w-full items-center gap-2 xl:hidden">
                        <Button v-if="props.can.finalize && props.meeting.status === 'draft'" class="flex-1" @click="finalize">
                            <CheckCircle2 class="size-4" />
                            {{ t('meetings.detail.finalize') }}
                        </Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button variant="outline" class="flex-1">
                                    <MoreHorizontal class="size-4" />
                                    {{ t('common.actions') }}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-56">
                                <DropdownMenuItem v-if="canPushTracko" @click="trackoDialogOpen = true">
                                    <Send class="size-4" />
                                    {{ t('meetings.show.pushTracko') }}
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="props.meeting.tracko_card_url && !isEncrypted" as-child>
                                    <a
                                        :href="props.meeting.tracko_card_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="flex w-full items-center gap-2"
                                    >
                                        <ExternalLink class="size-4" />
                                        Di Tracko
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="props.can.share" @click="openShare">
                                    <Share2 class="size-4" />
                                    {{ t('meetings.detail.share') }}
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="props.can.requestEdit && editRequestState !== 'pending'" @click="openEditRequest">
                                    <UserPlus class="size-4" />
                                    {{ requestEditLabel }}
                                </DropdownMenuItem>
                                <DropdownMenuItem v-else-if="editRequestState === 'pending'" disabled>
                                    <Clock3 class="size-4" />
                                    {{ t('meetings.editRequest.pending') }}
                                </DropdownMenuItem>
                                <template v-if="!isEncrypted">
                                    <DropdownMenuItem as-child>
                                        <a
                                            :href="route('meetings.export.pdf', { meeting: props.meeting.id, inline: 1 })"
                                            target="_blank"
                                            rel="noopener"
                                            class="flex w-full items-center gap-2"
                                        >
                                            <Printer class="size-4" />
                                            Cetak
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <a :href="route('meetings.export.pdf', props.meeting.id)" class="flex w-full items-center gap-2">
                                            <Download class="size-4" />
                                            PDF
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <a :href="route('meetings.export.word', props.meeting.id)" class="flex w-full items-center gap-2">
                                            <Download class="size-4" />
                                            Word (.docx)
                                        </a>
                                    </DropdownMenuItem>
                                </template>
                                <DropdownMenuItem as-child>
                                    <a
                                        :href="route('meetings.present', props.meeting.id)"
                                        target="_blank"
                                        rel="noopener"
                                        class="flex w-full items-center gap-2"
                                    >
                                        <Monitor class="size-4" />
                                        {{ t('present.open') }}
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="props.can.update" as-child>
                                    <Link :href="route('meetings.edit', props.meeting.id)" class="flex w-full items-center gap-2">
                                        <Pencil class="size-4" />
                                        {{ t('meetings.detail.edit') }}
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="
                                        (props.meeting.status === 'final' && props.can.lock) ||
                                        (props.meeting.status === 'locked' && props.can.unlock)
                                    "
                                    @click="props.meeting.status === 'final' ? lockMeeting() : unlockMeeting()"
                                >
                                    <Lock class="size-4" />
                                    {{ props.meeting.status === 'final' ? t('meetings.show.lock') : t('meetings.show.unlock') }}
                                </DropdownMenuItem>
                                <template v-if="props.can.delete">
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem class="text-destructive focus:text-destructive" @click="deleteMeeting">
                                        <Trash2 class="size-4" />
                                        {{ t('meetings.show.deleteDocumentLabel') }}
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>

                    <div class="hidden flex-wrap items-center justify-end gap-2 xl:flex">
                        <Button v-if="canPushTracko" variant="outline" @click="trackoDialogOpen = true">
                            <Send class="size-4" />
                            {{ t('meetings.show.pushTracko') }}
                        </Button>
                        <Button v-if="props.meeting.tracko_card_url && !isEncrypted" as-child variant="outline">
                            <a :href="props.meeting.tracko_card_url" target="_blank" rel="noopener noreferrer">
                                <ExternalLink class="size-4" />
                                {{ t('meetings.show.inTracko') }}
                            </a>
                        </Button>
                        <Button variant="outline" as-child>
                            <a :href="route('meetings.present', props.meeting.id)" target="_blank" rel="noopener">
                                <Monitor class="size-4" />
                                {{ t('present.open') }}
                            </a>
                        </Button>
                        <Button v-if="props.can.share" data-testid="meeting-share" variant="outline" @click="openShare">
                            <Share2 class="size-4" />
                            {{ t('meetings.detail.share') }}
                        </Button>
                        <Button v-if="props.can.requestEdit && editRequestState !== 'pending'" variant="outline" @click="openEditRequest">
                            <UserPlus class="size-4" />
                            {{ requestEditLabel }}
                        </Button>
                        <span
                            v-else-if="editRequestState === 'pending'"
                            class="inline-flex items-center gap-1.5 rounded-md border border-warning/30 bg-warning/10 px-3 py-2 text-xs font-medium text-warning-strong"
                        >
                            <Clock3 class="size-3.5" />
                            {{ t('meetings.editRequest.pending') }}
                        </span>
                        <DropdownMenu v-if="!isEncrypted">
                            <DropdownMenuTrigger as-child>
                                <Button variant="outline">
                                    <Download class="size-4" />
                                    {{ t('meetings.detail.export') }}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-52">
                                <template v-if="!isEncrypted">
                                    <DropdownMenuItem as-child>
                                        <a
                                            :href="route('meetings.export.pdf', { meeting: props.meeting.id, inline: 1 })"
                                            target="_blank"
                                            rel="noopener"
                                            class="flex w-full items-center gap-2"
                                        >
                                            <Printer class="size-4" />
                                            Cetak
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <a :href="route('meetings.export.pdf', props.meeting.id)" class="flex w-full items-center gap-2">
                                            <Download class="size-4" />
                                            PDF
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <a :href="route('meetings.export.word', props.meeting.id)" class="flex w-full items-center gap-2">
                                            <Download class="size-4" />
                                            Word (.docx)
                                        </a>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button v-if="props.can.update" as-child variant="outline">
                            <Link :href="route('meetings.edit', props.meeting.id)">
                                <Pencil class="size-4" />
                                {{ t('meetings.detail.edit') }}
                            </Link>
                        </Button>
                        <Button v-if="props.can.finalize && props.meeting.status === 'draft'" @click="finalize">
                            <CheckCircle2 class="size-4" />
                            {{ t('meetings.detail.finalize') }}
                        </Button>
                        <DropdownMenu
                            v-if="
                                props.can.delete ||
                                (props.meeting.status === 'final' && props.can.lock) ||
                                (props.meeting.status === 'locked' && props.can.unlock)
                            "
                        >
                            <DropdownMenuTrigger as-child>
                                <Button variant="ghost" size="icon" :aria-label="t('meetings.show.moreActions')">
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-48">
                                <DropdownMenuItem v-if="props.meeting.status === 'final' && props.can.lock" @click="lockMeeting">
                                    <Lock class="size-4" />
                                    {{ t('meetings.show.lock') }}
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="props.meeting.status === 'locked' && props.can.unlock" @click="unlockMeeting">
                                    <Unlock class="size-4" />
                                    {{ t('meetings.show.unlock') }}
                                </DropdownMenuItem>
                                <DropdownMenuSeparator
                                    v-if="
                                        props.can.delete &&
                                        ((props.meeting.status === 'final' && props.can.lock) ||
                                            (props.meeting.status === 'locked' && props.can.unlock))
                                    "
                                />
                                <DropdownMenuItem v-if="props.can.delete" class="text-destructive focus:text-destructive" @click="deleteMeeting">
                                    <Trash2 class="size-4" />
                                    {{ t('meetings.show.deleteDocumentLabel') }}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </template>
            </PageHeader>

            <div v-if="errors.meeting" class="rounded-lg border border-destructive/30 bg-destructive/10 p-3.5 text-sm text-destructive">
                {{ errors.meeting }}
            </div>

            <div
                v-if="props.can.reviewEditRequests && pendingEditRequests.length > 0"
                class="rounded-lg border border-warning/30 bg-warning/10 p-3.5 text-sm text-warning-strong"
            >
                {{ t('meetings.editRequest.pendingBanner', { n: pendingEditRequests.length }) }}
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold" :class="documentTypeClasses[props.meeting.document_type]">
                    {{ documentTypeLabels[props.meeting.document_type] ?? props.meeting.document_type }}
                </span>
                <StatusBadge kind="meeting" :value="props.meeting.status" />
                <StatusBadge kind="confidentiality" :value="props.meeting.confidentiality" />
                <PriorityBadge :value="props.meeting.priority" />
                <span
                    v-if="isEncrypted"
                    data-testid="e2e-badge"
                    class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-[11px] font-semibold text-muted-foreground"
                >
                    <Lock class="size-3" aria-hidden="true" />
                    {{ t('encryption.badge') }}
                </span>
                <span class="rounded-full bg-muted px-2.5 py-1 text-[11px] font-semibold text-muted-foreground">
                    {{ meetingTypeLabels[props.meeting.meeting_type] }}
                </span>
                <span v-if="props.meeting.nomor_notulensi" class="text-xs text-muted-foreground">
                    {{ t('meetings.show.numberLabel') }}
                    <span class="font-medium text-foreground">{{ props.meeting.nomor_notulensi }}</span>
                </span>
                <span v-if="props.meeting.approved_by" class="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <CheckCircle2 class="size-3.5 text-success" />
                    {{ t('meetings.show.finalizedBy', { name: props.meeting.approved_by.name, date: formatDateTime(props.meeting.finalized_at) }) }}
                </span>
            </div>

            <div
                v-if="trackoBannerVisible"
                class="flex flex-col gap-3 rounded-lg border px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                :class="
                    trackoStatus === 'failed' || trackoStatusDetails?.is_stale
                        ? 'border-destructive/30 bg-destructive/10'
                        : trackoStatus === 'partial'
                          ? 'border-warning/30 bg-warning-soft'
                          : 'border-border bg-muted/30'
                "
            >
                <div class="flex items-start gap-2">
                    <Loader2 v-if="trackoProcessing" class="mt-0.5 size-4 animate-spin text-muted-foreground" aria-hidden="true" />
                    <AlertTriangle v-else class="mt-0.5 size-4 text-warning-strong" aria-hidden="true" />
                    <div>
                        <p class="font-medium">{{ trackoStatusLabel }}</p>
                        <p class="text-xs text-muted-foreground">{{ trackoStatusDescription }}</p>
                        <p v-if="trackoStatusDetails?.errors.length" class="mt-1 text-xs text-muted-foreground">
                            {{
                                trackoStatusDetails.errors
                                    .map((item) => item.name)
                                    .slice(0, 3)
                                    .join(', ')
                            }}
                            <span v-if="trackoStatusDetails.errors.length > 3">{{
                                t('meetings.show.moreItems', { n: trackoStatusDetails.errors.length - 3 })
                            }}</span>
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <Button v-if="trackoStatusDetails?.tracko_card_url" as-child variant="outline" size="sm">
                        <a :href="trackoStatusDetails.tracko_card_url" target="_blank" rel="noopener noreferrer">
                            <ExternalLink class="size-3.5" />
                            {{ t('meetings.show.inTracko') }}
                        </a>
                    </Button>
                    <Button v-if="canRetryTracko" variant="outline" size="sm" @click="retryTracko">{{ t('meetings.show.retry') }}</Button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                <span class="inline-flex items-center gap-1.5">
                    <CalendarClock class="size-4" aria-hidden="true" />
                    {{ formatDateTime(props.meeting.scheduled_at) }}
                </span>
                <span v-if="props.meeting.division" class="inline-flex items-center gap-1.5">
                    <Users class="size-4" aria-hidden="true" />
                    {{ props.meeting.division.name }}
                </span>
                <span v-if="locationLabel" class="inline-flex items-center gap-1.5">
                    <MapPin class="size-4" aria-hidden="true" />
                    {{ locationLabel }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <AvatarGroup :people="participants" :max="5" size="xs" />
                    <span>{{ t('meetings.show.participantsCount', { n: participants.length }) }}</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <UserRound class="size-4" aria-hidden="true" />
                    {{ props.meeting.document_type === 'meeting' ? t('meetings.show.notetaker') : t('meetings.show.creator') }}
                    {{ notetakerName }}
                </span>
                <span v-if="otherShowPresences.length" class="inline-flex items-center gap-1.5">
                    <span class="inline-flex -space-x-1.5">
                        <span
                            v-for="presence in otherShowPresences.slice(0, 3)"
                            :key="presence.user_id"
                            class="relative inline-flex size-5 items-center justify-center rounded-full bg-secondary text-[9px] font-semibold text-secondary-foreground ring-2 ring-card"
                        >
                            {{ presence.initials }}
                            <span class="absolute -bottom-0.5 -right-0.5 size-2 rounded-full border border-card bg-info" aria-hidden="true"></span>
                        </span>
                    </span>
                    <span class="text-xs">{{
                        t('presence.activeUsers', {
                            names: otherShowPresences
                                .slice(0, 2)
                                .map((presence) => presence.name)
                                .join(', '),
                            activity: otherShowPresences.some((presence) => presence.status === 'editing')
                                ? t('presence.editing')
                                : t('presence.viewing'),
                        })
                    }}</span>
                </span>
            </div>

            <div
                id="meeting-tabs"
                class="sticky top-14 z-20 -mx-4 border-b border-border/70 bg-background/95 px-4 backdrop-blur-md md:top-16 xl:hidden"
            >
                <div class="flex flex-wrap gap-1.5 py-2" role="tablist" :aria-label="t('meetings.detail.summary')">
                    <button
                        v-for="tab in meetingTabs"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-medium transition-colors duration-fast active:bg-accent"
                        :class="activeTab === tab.key ? 'bg-primary text-primary-foreground' : 'bg-muted/70 text-muted-foreground'"
                        :aria-selected="activeTab === tab.key"
                        @click="selectTab(tab.key)"
                    >
                        <component :is="tab.icon" class="size-4" aria-hidden="true" />
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <div id="meeting-tab-content" class="grid scroll-mt-28 items-start gap-6 min-[1800px]:grid-cols-[minmax(0,1fr)_340px]">
                <div class="flex min-w-0 flex-col gap-6">
                    <section
                        class="order-1 min-w-0 space-y-2 xl:order-2"
                        :class="[tabClass('content'), documentWide ? 'fixed inset-0 z-[70] overflow-y-auto bg-background p-4 md:p-8' : '']"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-semibold">
                                <FileText class="size-4 text-muted-foreground" />
                                {{ t('meetings.detail.content') }}
                            </h2>
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-muted-foreground">{{ t('meetings.detail.readMode') }}</span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-pressed="documentWide"
                                    :aria-label="documentWide ? 'Tutup tampilan lebar' : 'Tampilkan lebih lebar'"
                                    @click="toggleDocumentWide"
                                >
                                    <Minimize2 v-if="documentWide" class="size-4" aria-hidden="true" />
                                    <Maximize2 v-else class="size-4" aria-hidden="true" />
                                    <span class="hidden sm:inline">{{ documentWide ? 'Tutup' : 'Lebar penuh' }}</span>
                                </Button>
                            </div>
                        </div>
                        <div
                            v-if="isEncrypted && !decryptedContent"
                            data-testid="e2e-lock-panel"
                            class="rounded-lg border border-border bg-card p-6 text-center"
                        >
                            <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <Lock class="size-5" aria-hidden="true" />
                            </span>
                            <p class="mt-3 text-sm font-semibold">{{ t('encryption.lockedTitle') }}</p>
                            <p class="mx-auto mt-1 max-w-md text-sm leading-6 text-muted-foreground">{{ t('encryption.lockedBody') }}</p>
                            <p v-if="unlockError" role="alert" class="mt-2 text-xs font-medium text-destructive">{{ unlockError }}</p>
                            <Button type="button" data-testid="e2e-unlock-open" class="mt-4" @click="openUnlock">{{ t('encryption.unlock') }}</Button>
                        </div>

                        <div
                            v-else
                            ref="contentHtmlRef"
                            class="meeting-editor overflow-x-auto"
                            :class="documentWide ? 'rounded-lg border border-border bg-card p-2 md:p-4' : ''"
                            data-readonly="true"
                            @click="handleContentClick"
                        >
                            <E2eSecureContent v-if="isEncrypted && decryptedContent" :content="decryptedContent" />
                            <div v-else-if="!isEncrypted" class="ProseMirror" v-html="props.contentHtml" />
                        </div>
                        <div v-if="props.meeting.document_type === 'meeting'" class="mt-4">
                            <SignatureBlock
                                :creator-name="notetakerName"
                                :creator-job-title="notetakerJobTitle"
                                :approver-name="approverDisplayName"
                                :approver-job-title="approverJobTitle"
                                :creator-signature="props.signatures.creator ?? null"
                                :approver-signature="props.signatures.approver ?? null"
                            />
                        </div>
                    </section>

                    <Card v-if="props.can.reviewEditRequests && orderedEditRequests.length > 0">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-base">
                                <ShieldCheck class="size-4 text-muted-foreground" />
                                {{ t('meetings.editRequest.reviewTitle') }}
                            </CardTitle>
                            <p class="text-sm text-muted-foreground">{{ t('meetings.editRequest.reviewDescription') }}</p>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <div v-for="request in orderedEditRequests" :key="request.id" class="rounded-lg border border-border/80 p-3">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-sm font-medium">{{ request.user?.name ?? t('meetings.editRequest.unknownUser') }}</p>
                                            <RoleBadge :job-title="request.user?.job_title" :role="request.user?.role" />
                                            <span
                                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-medium"
                                                :class="editRequestStatusClasses[request.status]"
                                            >
                                                {{ editRequestStatusLabel(request.status) }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-muted-foreground">
                                            {{ t('meetings.editRequest.requestedAt', { date: formatDateTime(request.created_at) }) }}
                                        </p>
                                        <p v-if="request.message" class="mt-2 rounded-md bg-muted/40 p-2 text-xs leading-5 text-foreground">
                                            {{ request.message }}
                                        </p>
                                        <p v-if="request.reviewer" class="mt-1 text-xs text-muted-foreground">
                                            {{ t('meetings.editRequest.reviewedBy', { name: request.reviewer.name }) }}
                                        </p>
                                    </div>
                                    <div v-if="request.status === 'pending'" class="flex shrink-0 flex-wrap gap-2">
                                        <Button size="sm" @click="reviewEditRequest(request, 'approved')">
                                            <Check class="size-4" />
                                            {{ t('meetings.editRequest.approve') }}
                                        </Button>
                                        <Button size="sm" variant="outline" @click="reviewEditRequest(request, 'rejected')">
                                            <X class="size-4" />
                                            {{ t('meetings.editRequest.reject') }}
                                        </Button>
                                    </div>
                                    <div v-else-if="request.status === 'approved'" class="flex shrink-0">
                                        <Button size="sm" variant="outline" @click="reviewEditRequest(request, 'revoked')">
                                            <X class="size-4" />
                                            {{ t('meetings.editRequest.revoke') }}
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <section
                        v-if="!isEncrypted"
                        class="order-2 overflow-hidden rounded-xl border border-ai-border/80 bg-ai-soft/60 xl:order-1"
                        :class="tabClass('ai')"
                        aria-labelledby="ai-summary-heading"
                    >
                        <div class="flex flex-col gap-4 border-b border-ai-border/70 p-4 md:flex-row md:items-start md:justify-between md:p-5">
                            <div class="flex gap-3">
                                <ScanText class="mt-0.5 size-4 shrink-0 text-ai" aria-hidden="true" />
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 id="ai-summary-heading" class="text-base font-semibold">{{ t('ai.title') }}</h2>
                                        <span
                                            class="rounded-md bg-card/80 px-2 py-0.5 text-[11px] font-medium text-muted-foreground ring-1 ring-border/70"
                                            >{{ t('ai.draft') }}</span
                                        >
                                    </div>
                                    <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                        {{ t('ai.description') }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <Button v-if="hasPendingAiSummary" variant="outline" size="sm" disabled>
                                    <Loader2 class="size-4 animate-spin motion-reduce:animate-none" />
                                    {{ t('meetings.show.processing') }}
                                </Button>
                                <DropdownMenu v-else-if="canGenerate">
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="outline" size="sm">
                                            <ScanText class="size-4" />
                                            {{ aiSummaries.length ? t('ai.regenerate') : t('ai.generate') }}
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-64">
                                        <DropdownMenuItem class="flex-col items-start gap-0.5" @click="generateAi('auto')">
                                            <span class="font-medium">{{ t('meetings.show.aiAuto') }}</span>
                                            <span class="text-xs text-muted-foreground">{{ t('meetings.show.aiAutoDesc') }}</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem class="flex-col items-start gap-0.5" @click="generateAi('expert')">
                                            <span class="font-medium">{{ t('meetings.show.aiExpert') }}</span>
                                            <span class="text-xs text-muted-foreground">{{ t('meetings.show.aiExpertDesc') }}</span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>

                        <div class="space-y-4 p-4 md:p-5">
                            <div v-if="aiSummaries.length === 0" class="rounded-lg bg-card/70 p-4">
                                <p class="text-sm font-medium">{{ t('ai.emptyTitle') }}</p>
                                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                    {{
                                        props.meeting.confidentiality === 'secret' && !canGenerate
                                            ? t('meetings.detail.secretOff')
                                            : canGenerate
                                              ? t('ai.emptyBody')
                                              : t('meetings.show.aiUnavailable')
                                    }}
                                </p>
                            </div>

                            <article v-for="summary in aiSummaries" :key="summary.id" class="rounded-lg bg-card p-4 ring-1 ring-border/60">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                    <span class="font-medium text-ai">{{ t('meetings.show.aiVersion', { n: summary.version }) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ summaryStatusLabels[summary.status] ?? summary.status }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ summaryGenerationLabels[summary.generation_status] ?? summary.generation_status }}</span>
                                    <span v-if="summary.model" aria-hidden="true">·</span>
                                    <span v-if="summary.model">{{ summaryModelLabels[summary.model] ?? summary.model }}</span>
                                    <span
                                        v-if="summary.is_manually_edited"
                                        class="rounded-full bg-warning-soft px-2 py-0.5 text-[10px] font-semibold text-warning-strong"
                                    >
                                        {{ t('ai.manualEdit') }}
                                    </span>
                                </div>

                                <p v-if="summary.is_manually_edited && summary.edited_at" class="mt-1 text-[11px] text-muted-foreground">
                                    {{ t('ai.editedBy', { name: summary.editor?.name ?? '-', date: formatDateTime(summary.edited_at) }) }}
                                </p>

                                <p v-if="autoAppliedLabel(summary)" class="mt-2 text-xs font-medium text-ai">
                                    {{ autoAppliedLabel(summary) }}
                                </p>

                                <div v-if="['queued', 'processing'].includes(summary.generation_status)" class="mt-3 space-y-2" aria-live="polite">
                                    <p class="flex items-center gap-2 text-xs text-muted-foreground">
                                        <Loader2 class="size-3.5 animate-spin motion-reduce:animate-none" />
                                        {{ t('meetings.show.aiGenerating') }}
                                    </p>
                                    <Skeleton class="h-3 w-full" />
                                    <Skeleton class="h-3 w-5/6" />
                                    <Skeleton class="h-3 w-2/3" />
                                </div>

                                <p
                                    v-if="summary.generation_status === 'failed'"
                                    class="mt-3 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
                                >
                                    {{ t('meetings.show.aiFailed', { error: summary.error_message ?? t('meetings.show.aiErrorFallback') }) }}
                                </p>

                                <p v-if="summary.content.ringkasan" class="mt-3 text-sm leading-7 text-foreground">{{ summary.content.ringkasan }}</p>

                                <div v-if="summary.content.poin?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">{{ t('meetings.show.aiPoints') }}</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(point, index) in summary.content.poin" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ point }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="summary.content.keputusan?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">{{ t('meetings.show.aiDecisions') }}</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(decision, index) in summary.content.keputusan" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ decision }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="summary.content.action_items?.length" class="mt-4">
                                    <p class="text-xs font-semibold text-foreground">{{ t('meetings.show.aiActions') }}</p>
                                    <ul class="mt-2 space-y-1.5">
                                        <li v-for="(item, index) in summary.content.action_items" :key="index" class="flex gap-2 text-sm leading-6">
                                            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-ai" aria-hidden="true"></span>
                                            <span>{{ item.title }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <p v-if="summary.sources?.length" class="mt-4 flex flex-wrap gap-x-1 text-xs text-muted-foreground">
                                    <span>{{ t('meetings.show.aiSources') }}</span>
                                    <template v-for="(source, index) in summary.sources" :key="source.meeting_id">
                                        <a v-if="source.url" :href="source.url" class="font-medium text-primary underline underline-offset-2">{{
                                            source.title
                                        }}</a>
                                        <span v-else>{{ source.title }}</span>
                                        <span v-if="index < summary.sources.length - 1" aria-hidden="true">,</span>
                                    </template>
                                </p>

                                <div
                                    v-if="summary.status === 'draft' && summary.generation_status === 'completed' && canManage"
                                    class="mt-4 flex flex-wrap gap-2"
                                >
                                    <Button size="sm" @click="approveSummary(summary)">{{ t('meetings.show.approve') }}</Button>
                                    <Button size="sm" variant="outline" @click="rejectSummary(summary)">{{ t('meetings.show.reject') }}</Button>
                                </div>

                                <div
                                    v-if="
                                        summary.status === 'approved' &&
                                        summary.generation_status === 'completed' &&
                                        canManage &&
                                        (summary.content.keputusan?.length || summary.content.action_items?.length)
                                    "
                                    class="mt-4"
                                >
                                    <Button size="sm" variant="outline" @click="applySummary(summary)">Terapkan ke notulen</Button>
                                </div>

                                <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                                    <div v-if="canGenerate && summary.generation_status === 'completed'" class="flex flex-wrap gap-1.5">
                                        <Button size="sm" variant="outline" @click="openSummaryEdit(summary)">
                                            <Pencil class="size-3.5" aria-hidden="true" />
                                            {{ t('ai.edit') }}
                                        </Button>
                                        <Button size="sm" variant="ghost" @click="openSummaryHistory(summary)">
                                            <History class="size-3.5" aria-hidden="true" />
                                            {{ t('ai.history') }}
                                        </Button>
                                        <Button v-if="summary.is_manually_edited" size="sm" variant="ghost" @click="revertSummary(summary)">
                                            <RotateCcw class="size-3.5" aria-hidden="true" />
                                            {{ t('ai.revert') }}
                                        </Button>
                                    </div>
                                    <div v-if="summary.generation_status === 'completed' && summary.content.ringkasan" class="ml-auto">
                                        <Button size="sm" variant="ghost" @click="copySummary(summary)">
                                            <Check v-if="copiedSummaryId === summary.id" class="size-4" />
                                            <Copy v-else class="size-4" />
                                            {{ copiedSummaryId === summary.id ? t('meetings.show.copied') : t('meetings.show.copy') }}
                                        </Button>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </section>

                    <Card class="order-3 border-border/80 shadow-none" :class="tabClass('summary')">
                        <CardHeader class="flex-row items-start justify-between gap-3">
                            <div>
                                <CardTitle class="text-base">{{ t('meetings.detail.decisions') }}</CardTitle>
                                <p class="text-sm text-muted-foreground">{{ t('meetings.show.decisionsHint') }}</p>
                            </div>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">{{
                                props.meeting.decisions.length
                            }}</span>
                        </CardHeader>
                        <CardContent>
                            <form
                                v-if="canManage"
                                class="mb-5 space-y-3 rounded-lg border border-border/80 bg-muted/20 p-3"
                                @submit.prevent="submitDecision"
                            >
                                <div class="space-y-1.5">
                                    <label for="decision-content" class="text-sm font-medium">
                                        {{ editingDecisionId ? t('meetings.show.editDecision') : t('meetings.show.addDecision') }}
                                    </label>
                                    <textarea
                                        id="decision-content"
                                        v-model="decisionForm.content"
                                        rows="2"
                                        required
                                        :placeholder="t('meetings.show.decisionPlaceholder')"
                                        class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm leading-6 shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    />
                                    <p v-if="decisionForm.errors.content" class="text-xs font-medium text-destructive">
                                        {{ decisionForm.errors.content }}
                                    </p>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_160px_auto]">
                                    <Select id="decision-topic" v-model="decisionForm.topic_id" :aria-label="t('meetings.show.decisionTopicAria')">
                                        <option value="">{{ t('meetings.show.noTopic') }}</option>
                                        <option v-for="topic in props.topics ?? []" :key="topic.id" :value="String(topic.id)">
                                            #{{ topic.name }}
                                        </option>
                                    </Select>
                                    <Input v-model="decisionForm.decided_at" type="date" :aria-label="t('meetings.show.decisionDateAria')" />
                                    <div class="flex gap-2">
                                        <Button type="submit" size="sm" :loading="decisionForm.processing">
                                            {{ editingDecisionId ? t('meetings.show.save') : t('meetings.show.add') }}
                                        </Button>
                                        <Button v-if="editingDecisionId" type="button" size="sm" variant="outline" @click="resetDecisionForm">
                                            {{ t('meetings.show.cancel') }}
                                        </Button>
                                    </div>
                                </div>
                            </form>

                            <p v-if="props.meeting.decisions.length === 0" class="text-sm text-muted-foreground">
                                {{ t('meetings.show.noDecisions') }}
                            </p>
                            <ol v-else class="relative space-y-4 border-l border-border pl-5">
                                <li v-for="decision in props.meeting.decisions" :key="decision.id" class="relative">
                                    <span
                                        class="absolute -left-[27px] top-1.5 size-3 rounded-full border-2 border-card bg-primary"
                                        aria-hidden="true"
                                    ></span>
                                    <p class="text-sm leading-6">{{ decision.content }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <span v-if="decision.topic" class="text-topic">#{{ decision.topic.name }}</span>
                                        <span v-if="decision.decided_at">{{ formatDate(decision.decided_at) }}</span>
                                    </div>
                                    <div v-if="canManage" class="mt-2 flex gap-1">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            class="h-7 px-2 text-xs"
                                            :aria-label="t('meetings.show.editDecisionAria', { title: decision.content })"
                                            @click="editDecision(decision)"
                                        >
                                            <Pencil class="size-3.5" />
                                            {{ t('meetings.show.editDecision') }}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            class="h-7 px-2 text-xs text-destructive"
                                            :aria-label="t('meetings.show.deleteDecisionAria', { title: decision.content })"
                                            @click="deleteDecision(decision)"
                                        >
                                            <Trash2 class="size-3.5" />
                                            {{ t('meetings.show.deleteDecisionLabel') }}
                                        </Button>
                                    </div>
                                </li>
                            </ol>
                        </CardContent>
                    </Card>

                    <Card id="action-items" class="order-4 scroll-mt-24 border-border/80 shadow-none" :class="tabClass('tasks')">
                        <CardHeader class="gap-3">
                            <div class="flex flex-row items-start justify-between gap-3">
                                <div>
                                    <CardTitle class="text-base">{{ t('meetings.detail.followUps') }}</CardTitle>
                                    <p class="text-sm text-muted-foreground">{{ t('meetings.show.followUpsHint') }}</p>
                                </div>
                                <span class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">
                                    {{ doneTaskCount }}/{{ props.meeting.action_items.length }}
                                </span>
                            </div>
                            <div v-if="props.meeting.action_items.length" class="flex items-center gap-3">
                                <div
                                    class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    :aria-valuenow="taskProgress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="t('meetings.show.followUpsProgressAria')"
                                >
                                    <div
                                        class="h-full origin-left rounded-full bg-success transition-transform duration-popover ease-ui motion-reduce:transition-none"
                                        :style="{ transform: `scaleX(${taskProgress / 100})` }"
                                    ></div>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ taskProgress }}%</span>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <form
                                v-if="canManage && props.meeting.status === 'draft'"
                                class="grid gap-3 rounded-lg border border-border bg-muted/20 p-4 sm:grid-cols-2 xl:grid-cols-4"
                                @submit.prevent="addTask"
                            >
                                <div class="xl:col-span-2">
                                    <label for="task-title" class="sr-only">{{ t('meetings.show.taskTitle') }}</label>
                                    <Input id="task-title" v-model="taskForm.title" required :placeholder="t('meetings.show.add')" />
                                </div>
                                <div class="xl:col-span-2">
                                    <label for="task-description" class="sr-only">{{ t('meetings.show.taskDescription') }}</label>
                                    <Input
                                        id="task-description"
                                        v-model="taskForm.description"
                                        :placeholder="t('meetings.show.taskDescriptionPlaceholder')"
                                    />
                                </div>
                                <div>
                                    <label for="task-pic" class="sr-only">{{ t('meetings.show.pic') }}</label>
                                    <Select id="task-pic" v-model="taskForm.pic_id">
                                        <option value="">{{ t('meetings.show.pic') }}</option>
                                        <option v-for="person in taskUsers" :key="person.id" :value="String(person.id)">
                                            {{ person.name }}{{ person.job_title ? ` · ${person.job_title}` : '' }}
                                        </option>
                                    </Select>
                                </div>
                                <div>
                                    <label for="task-division" class="sr-only">{{ t('meetings.show.division') }}</label>
                                    <Select id="task-division" v-model="taskForm.division_id">
                                        <option value="">{{ t('meetings.show.division') }}</option>
                                        <option v-for="division in taskDivisions" :key="division.id" :value="String(division.id)">
                                            {{ division.name }}
                                        </option>
                                    </Select>
                                </div>
                                <div>
                                    <label for="task-priority" class="sr-only">{{ t('meetings.show.priority') }}</label>
                                    <Select id="task-priority" v-model="taskForm.priority" :aria-label="t('meetings.show.priority')">
                                        <option value="low">{{ t('labels.actionPriorities.low') }}</option>
                                        <option value="medium">{{ t('labels.actionPriorities.medium') }}</option>
                                        <option value="urgent">{{ t('labels.actionPriorities.urgent') }}</option>
                                    </Select>
                                </div>
                                <div>
                                    <label for="task-due-date" class="sr-only">{{ t('meetings.show.due') }}</label>
                                    <Input id="task-due-date" v-model="taskForm.due_date" type="date" :aria-label="t('meetings.show.due')" />
                                </div>
                                <div>
                                    <label for="task-response-hours" class="sr-only">{{ t('meetings.show.responseLimit') }}</label>
                                    <Select id="task-response-hours" v-model="taskForm.response_hours" :aria-label="t('meetings.show.responseLimit')">
                                        <option v-for="option in responseHourOptions" :key="option" :value="option">
                                            {{
                                                t('meetings.show.responseLimitOption', {
                                                    value: t('quickNotes.composer.hours', { n: option }),
                                                })
                                            }}
                                        </option>
                                    </Select>
                                </div>
                                <label class="flex items-center gap-2 text-xs text-muted-foreground sm:col-span-2 xl:col-span-3">
                                    <input v-model="taskForm.encrypt" type="checkbox" class="size-4 rounded border-input accent-primary" />
                                    <Lock class="size-3.5" aria-hidden="true" />
                                    <span>
                                        {{ t('tasks.encryptLabel') }}
                                        <span class="block text-[11px] text-subtle-foreground">{{ t('tasks.encryptHint') }}</span>
                                    </span>
                                </label>
                                <Button type="submit">
                                    <Plus class="size-4" />
                                    {{ t('meetings.show.add') }}
                                </Button>
                            </form>

                            <div
                                v-if="props.meeting.action_items.length === 0"
                                class="rounded-lg border border-dashed border-border px-4 py-8 text-center"
                            >
                                <ListChecks class="mx-auto size-6 text-muted-foreground" aria-hidden="true" />
                                <p class="mt-2 text-sm font-medium">{{ t('meetings.show.noFollowUps') }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">{{ t('meetings.show.noFollowUpsBody') }}</p>
                            </div>

                            <div v-else class="space-y-2">
                                <div v-for="task in props.meeting.action_items" :key="task.id" class="rounded-lg border border-border bg-card p-3.5">
                                    <div v-if="editingTaskId === task.id" class="space-y-3">
                                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                            <div class="xl:col-span-2">
                                                <label for="edit-task-title" class="sr-only">{{ t('meetings.show.taskTitle') }}</label>
                                                <Input id="edit-task-title" v-model="editTaskForm.title" />
                                            </div>
                                            <div>
                                                <label for="edit-task-pic" class="sr-only">{{ t('meetings.show.pic') }}</label>
                                                <Select id="edit-task-pic" v-model="editTaskForm.pic_id">
                                                    <option value="">{{ t('meetings.show.pic') }}</option>
                                                    <option v-for="person in taskUsers" :key="person.id" :value="String(person.id)">
                                                        {{ person.name }}{{ person.job_title ? ` · ${person.job_title}` : '' }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-division" class="sr-only">{{ t('meetings.show.division') }}</label>
                                                <Select id="edit-task-division" v-model="editTaskForm.division_id">
                                                    <option value="">{{ t('meetings.show.division') }}</option>
                                                    <option v-for="division in taskDivisions" :key="division.id" :value="String(division.id)">
                                                        {{ division.name }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-priority" class="sr-only">{{ t('meetings.show.priority') }}</label>
                                                <Select
                                                    id="edit-task-priority"
                                                    v-model="editTaskForm.priority"
                                                    :aria-label="t('meetings.show.priority')"
                                                >
                                                    <option value="low">{{ t('labels.actionPriorities.low') }}</option>
                                                    <option value="medium">{{ t('labels.actionPriorities.medium') }}</option>
                                                    <option value="urgent">{{ t('labels.actionPriorities.urgent') }}</option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-due-date" class="sr-only">{{ t('meetings.show.due') }}</label>
                                                <Input id="edit-task-due-date" v-model="editTaskForm.due_date" type="date" />
                                            </div>
                                            <div>
                                                <label for="edit-task-response-hours" class="sr-only">{{ t('meetings.show.responseLimit') }}</label>
                                                <Select
                                                    id="edit-task-response-hours"
                                                    v-model="editTaskForm.response_hours"
                                                    :aria-label="t('meetings.show.responseLimit')"
                                                >
                                                    <option v-for="option in responseHourOptions" :key="option" :value="option">
                                                        {{
                                                            t('meetings.show.responseLimitOption', {
                                                                value: t('quickNotes.composer.hours', { n: option }),
                                                            })
                                                        }}
                                                    </option>
                                                </Select>
                                            </div>
                                            <div>
                                                <label for="edit-task-status" class="sr-only">{{ t('tasks.status') }}</label>
                                                <Select id="edit-task-status" v-model="editTaskForm.status">
                                                    <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                                                    <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                                                    <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                                                    <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                                                </Select>
                                            </div>
                                            <label class="flex items-center gap-2 text-xs text-muted-foreground sm:col-span-2 xl:col-span-4">
                                                <input
                                                    v-model="editTaskForm.encrypt"
                                                    type="checkbox"
                                                    class="size-4 rounded border-input accent-primary"
                                                />
                                                <Lock class="size-3.5" aria-hidden="true" />
                                                <span>
                                                    {{ t('tasks.encryptLabel') }}
                                                    <span class="block text-[11px] text-subtle-foreground">{{ t('tasks.encryptHint') }}</span>
                                                </span>
                                            </label>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <Button size="sm" @click="saveEditTask(task)">{{ t('meetings.show.save') }}</Button>
                                            <Button size="sm" variant="ghost" @click="editingTaskId = null">
                                                <X class="size-4" />
                                                {{ t('meetings.show.cancel') }}
                                            </Button>
                                        </div>
                                    </div>

                                    <div v-else class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                                        <div class="flex min-w-0 gap-3">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                <ListChecks class="size-4" aria-hidden="true" />
                                            </span>
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <p class="text-sm font-semibold leading-6">{{ taskTitle(task) }}</p>
                                                    <PriorityBadge :value="task.priority" />
                                                    <span
                                                        v-if="task.is_encrypted"
                                                        class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground"
                                                    >
                                                        <Lock class="size-3" aria-hidden="true" />
                                                        {{ t('tasks.encryptedBadge') }}
                                                    </span>
                                                </div>
                                                <p
                                                    v-if="task.description && task.can_view_content !== false"
                                                    class="mt-0.5 text-xs leading-5 text-muted-foreground"
                                                >
                                                    {{ task.description }}
                                                </p>
                                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                    <span class="inline-flex items-center gap-1.5">
                                                        <span
                                                            class="flex size-5 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                                        >
                                                            {{ initials(task.pic?.name ?? task.pic_name ?? task.division?.name) }}
                                                        </span>
                                                        <span>{{
                                                            task.pic?.name ?? task.pic_name ?? task.division?.name ?? t('meetings.show.noPic')
                                                        }}</span>
                                                        <RoleBadge v-if="task.pic" :job-title="task.pic.job_title" :role="task.pic.role" />
                                                    </span>
                                                    <span v-if="task.division?.name && (task.pic?.name || task.pic_name)">{{
                                                        task.division.name
                                                    }}</span>
                                                    <span
                                                        class="inline-flex items-center gap-1"
                                                        :class="task.is_overdue ? 'font-medium text-destructive' : ''"
                                                    >
                                                        <AlertCircle v-if="task.is_overdue" class="size-3.5" aria-hidden="true" />
                                                        {{ task.is_overdue ? t('meetings.show.overdueDue') : t('meetings.show.dueLabel') }}
                                                        {{ formatDate(task.due_date) }}
                                                    </span>
                                                    <span
                                                        class="inline-flex items-center gap-1"
                                                        :class="task.is_response_overdue ? 'font-medium text-destructive' : ''"
                                                    >
                                                        <Clock3 class="size-3.5" aria-hidden="true" />
                                                        <template v-if="task.response_due_at">
                                                            {{
                                                                task.is_response_overdue
                                                                    ? t('meetings.show.responseOverdue')
                                                                    : t('meetings.show.responseDueLabel')
                                                            }}
                                                            {{ formatDateTime(task.response_due_at) }}
                                                        </template>
                                                        <template v-else>
                                                            {{ t('meetings.show.responseDueLabel') }}
                                                            {{ t('quickNotes.composer.hours', { n: task.response_hours ?? 24 }) }}
                                                        </template>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                                            <Button
                                                v-if="task.can_view_content !== false"
                                                size="sm"
                                                variant="outline"
                                                class="h-8"
                                                @click="openFeedback(task)"
                                            >
                                                <MessageSquare class="size-3.5" aria-hidden="true" />
                                                {{ t('meetings.show.responses', { n: task.feedback?.length ?? 0 }) }}
                                            </Button>
                                            <TrackoAssignButton
                                                v-if="canManage && !isEncrypted && props.meeting.confidentiality !== 'secret' && !task.is_encrypted"
                                                :task="task"
                                            />
                                            <template v-if="canEditTask(task)">
                                                <label :for="`task-status-${task.id}`" class="sr-only"
                                                    >{{ t('tasks.status') }} {{ taskTitle(task) }}</label
                                                >
                                                <Select
                                                    :id="`task-status-${task.id}`"
                                                    :model-value="task.status"
                                                    class="h-8 w-32 text-xs"
                                                    @update:model-value="updateTaskStatus(task, String($event))"
                                                >
                                                    <option value="new">{{ t('labels.actionStatuses.new') }}</option>
                                                    <option value="in_progress">{{ t('labels.actionStatuses.in_progress') }}</option>
                                                    <option value="done">{{ t('labels.actionStatuses.done') }}</option>
                                                    <option value="cancelled">{{ t('labels.actionStatuses.cancelled') }}</option>
                                                </Select>
                                            </template>
                                            <StatusBadge v-else kind="action" :value="task.status" />

                                            <div v-if="canManage && task.can_view_content !== false" class="flex items-center">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    class="size-8"
                                                    :aria-label="t('meetings.show.editTaskAria', { title: taskTitle(task) })"
                                                    @click="startEditTask(task)"
                                                >
                                                    <Pencil class="size-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    class="size-8"
                                                    :aria-label="t('meetings.show.deleteTaskAria', { title: taskTitle(task) })"
                                                    @click="deleteTask(task)"
                                                >
                                                    <Trash2 class="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card class="order-5 border-border/80 shadow-none" :class="tabClass('attachments')">
                        <CardHeader>
                            <CardTitle class="text-base">{{ t('meetings.detail.attachments') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <AttachmentManager :meeting-id="props.meeting.id" :attachments="props.meeting.attachments" :can-manage="canManage" />
                        </CardContent>
                    </Card>
                </div>

                <aside class="min-w-0 space-y-4">
                    <Card class="border-border/80 shadow-none max-xl:hidden">
                        <CardHeader class="flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <ListChecks class="size-4 text-muted-foreground" aria-hidden="true" />
                                {{ t('meetings.detail.followUps') }}
                            </CardTitle>
                            <a href="#action-items" class="text-xs font-medium text-primary hover:underline">{{ t('meetings.show.seeAll') }}</a>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <div v-if="props.meeting.action_items.length === 0" class="text-sm text-muted-foreground">
                                {{ t('meetings.show.noFollowUps') }}
                            </div>
                            <template v-else>
                                <div class="flex items-center justify-between text-xs text-muted-foreground">
                                    <span
                                        >{{ t('meetings.detail.open', { n: openTaskCount }) }} ·
                                        {{ t('meetings.detail.done', { n: doneTaskCount }) }}</span
                                    >
                                    <span class="tabular-nums">{{ taskProgress }}%</span>
                                </div>
                                <div
                                    class="h-1.5 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    :aria-valuenow="taskProgress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="t('meetings.show.followUpsProgressAria')"
                                >
                                    <div
                                        class="h-full origin-left rounded-full bg-primary transition-transform duration-base"
                                        :style="{ transform: `scaleX(${taskProgress / 100})` }"
                                    ></div>
                                </div>
                                <ul class="space-y-2">
                                    <li v-for="task in previewTasks" :key="task.id" class="flex items-start justify-between gap-2 text-sm">
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium">{{ taskTitle(task) }}</span>
                                            <span class="block text-xs text-muted-foreground">{{
                                                task.pic?.name ?? task.pic_name ?? t('meetings.show.noPic')
                                            }}</span>
                                        </span>
                                        <span
                                            class="shrink-0 text-xs"
                                            :class="task.is_overdue ? 'font-medium text-destructive-strong' : 'text-muted-foreground'"
                                        >
                                            {{ formatDate(task.due_date) }}
                                        </span>
                                    </li>
                                </ul>
                            </template>
                        </CardContent>
                    </Card>

                    <Card :class="tabClass('summary')">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <Info class="size-4 text-muted-foreground" />
                                {{ t('meetings.detail.information') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="space-y-3 text-sm">
                                <div class="flex gap-3">
                                    <CalendarClock class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="text-xs text-muted-foreground">
                                            {{
                                                props.meeting.document_type === 'meeting'
                                                    ? t('meetings.show.scheduleMeeting')
                                                    : t('meetings.show.scheduleDocument')
                                            }}
                                        </p>
                                        <p class="mt-0.5">{{ formatDateTime(props.meeting.scheduled_at) }}</p>
                                    </div>
                                </div>
                                <div v-if="locationLabel" class="flex gap-3">
                                    <MapPin class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="text-xs text-muted-foreground">{{ t('meetings.show.location') }}</p>
                                        <p class="mt-0.5">{{ locationLabel }}</p>
                                    </div>
                                </div>
                                <div v-if="props.meeting.meeting_link" class="flex gap-3">
                                    <ExternalLink class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="text-xs text-muted-foreground">{{ t('meetings.show.meetingLink') }}</p>
                                        <p class="mt-0.5">
                                            <a
                                                :href="props.meeting.meeting_link"
                                                target="_blank"
                                                rel="noopener"
                                                class="break-all text-primary underline underline-offset-2"
                                            >
                                                {{ t('meetings.show.openLink') }}
                                            </a>
                                        </p>
                                    </div>
                                </div>
                                <div class="flex gap-3">
                                    <UserRound class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="text-xs text-muted-foreground">
                                            {{
                                                props.meeting.document_type === 'meeting' ? t('meetings.show.notetaker') : t('meetings.show.creator')
                                            }}
                                        </p>
                                        <p class="mt-0.5">{{ notetakerName }}</p>
                                    </div>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">{{ t('meetings.show.division') }}</p>
                                    <p class="mt-0.5">{{ props.meeting.division?.name ?? t('meetings.show.noDivision') }}</p>
                                </div>
                                <div v-if="props.meeting.template">
                                    <p class="text-xs text-muted-foreground">{{ t('meetings.show.template') }}</p>
                                    <p class="mt-0.5">{{ props.meeting.template.name }}</p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">{{ t('meetings.show.confidentiality') }}</p>
                                    <p class="mt-0.5">{{ confidentialityLabels[props.meeting.confidentiality] }}</p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="props.meeting.document_type === 'meeting'" :class="tabClass('summary')">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <PenLine class="size-4 text-muted-foreground" />
                                {{ t('meetings.detail.signatures') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <MeetingSignaturePanel
                                :meeting-id="props.meeting.id"
                                :signatures="props.signatures"
                                :creator-name="notetakerName"
                                :creator-job-title="notetakerJobTitle"
                                :approver-name="approverDisplayName"
                                :approver-job-title="approverJobTitle"
                                :can-sign-creator="props.can.signCreator ?? false"
                                :can-sign-approver="props.can.signApprover ?? false"
                                :show-approver-slot="!props.approvals.configured"
                            />
                        </CardContent>
                    </Card>

                    <Card id="approval" :class="tabClass('summary')">
                        <CardContent class="pt-4">
                            <MeetingApprovalPanel
                                :meeting-id="props.meeting.id"
                                :approvals="props.approvals"
                                :users="props.users ?? []"
                                :can-configure="props.can.manageApprovers ?? false"
                                :current-user-id="user?.id ?? 0"
                            />
                        </CardContent>
                    </Card>

                    <Card id="timeline" :class="tabClass('summary')">
                        <CardContent class="pt-4">
                            <MeetingTimeline :events="props.timeline" />
                        </CardContent>
                    </Card>

                    <Card id="komunikasi" :class="tabClass('summary')">
                        <CardContent class="pt-4">
                            <MeetingCommunicationPanel
                                :meeting-id="props.meeting.id"
                                :threads="props.communications"
                                :members="props.communicationMembers"
                                :users="props.users ?? []"
                                :branch-head="props.branchHead"
                                :can-participate="props.can.participateCommunication ?? false"
                                :current-user-id="user?.id ?? 0"
                            />
                        </CardContent>
                    </Card>

                    <Card v-if="!isEncrypted" id="komentar" :class="tabClass('summary')">
                        <CardContent class="pt-4">
                            <MeetingComments
                                :meeting-id="props.meeting.id"
                                :comments="props.comments"
                                :members="props.communicationMembers"
                                :current-user-id="user?.id ?? 0"
                                :can-comment="props.can.participateComment ?? false"
                                :active-anchor="activeCommentAnchor"
                                @clear-anchor="clearCommentAnchor"
                                @select-anchor="selectCommentAnchor"
                            />
                        </CardContent>
                    </Card>

                    <Card :class="tabClass('participants')">
                        <CardHeader class="gap-3 pb-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <CardTitle class="flex items-center gap-2 text-sm">
                                        <Users class="size-4 text-muted-foreground" />
                                        {{ t('meetings.show.attendanceTitle') }}
                                    </CardTitle>
                                    <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('meetings.show.attendanceHint') }}</p>
                                </div>
                                <Button
                                    v-if="canManageAttendance && participants.length > 0"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :loading="attendanceBusy"
                                    @click="markAllPresent"
                                >
                                    <Check class="size-3.5" aria-hidden="true" />
                                    {{ t('meetings.show.markAllPresent') }}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div v-if="participants.length" class="flex flex-wrap gap-1.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-2.5 py-1 text-xs font-medium text-success-strong"
                                >
                                    <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                    {{ attendanceLabels.present }}: {{ attendanceCounts.present }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-1 text-xs font-medium text-warning-strong"
                                >
                                    <span class="size-1.5 rounded-full bg-warning" aria-hidden="true"></span>
                                    {{ attendanceLabels.excused }}: {{ attendanceCounts.excused }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-destructive-soft px-2.5 py-1 text-xs font-medium text-destructive-strong"
                                >
                                    <span class="size-1.5 rounded-full bg-destructive" aria-hidden="true"></span>
                                    {{ attendanceLabels.absent }}: {{ attendanceCounts.absent }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground"
                                >
                                    <span class="size-1.5 rounded-full bg-muted-foreground" aria-hidden="true"></span>
                                    {{ attendanceLabels.invited }}: {{ attendanceCounts.invited }}
                                </span>
                            </div>
                            <div v-if="participants.length" class="space-y-3">
                                <AvatarGroup :people="participants" :max="6" />
                                <ul class="space-y-2">
                                    <li v-for="participant in participants" :key="participant.id" class="flex items-center gap-2 text-sm">
                                        <span
                                            class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                        >
                                            {{ initials(participant.name) }}
                                        </span>
                                        <div class="flex min-w-0 flex-1 items-center gap-1.5">
                                            <Link
                                                v-if="participant.userId"
                                                :href="route('people.show', participant.userId)"
                                                class="min-w-0 truncate hover:text-primary hover:underline"
                                            >
                                                {{ participant.name }}
                                            </Link>
                                            <span v-else class="min-w-0 truncate">{{ participant.name }}</span>
                                        </div>
                                        <Select
                                            v-if="canManageAttendance"
                                            :model-value="participant.attendance"
                                            class="h-8 w-36 shrink-0 text-xs"
                                            :aria-label="t('meetings.show.attendanceAria', { name: participant.name })"
                                            @update:model-value="updateAttendance(participant.id, String($event))"
                                        >
                                            <option v-for="(label, value) in attendanceLabels" :key="value" :value="value">{{ label }}</option>
                                        </Select>
                                        <AttendanceBadge v-else :value="participant.attendance" />
                                    </li>
                                </ul>
                            </div>
                            <p v-else class="text-sm text-muted-foreground">{{ t('meetings.show.noParticipants') }}</p>
                        </CardContent>
                    </Card>

                    <Card :class="tabClass('summary')">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <Tags class="size-4 text-muted-foreground" />
                                {{ t('meetings.detail.tags') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div v-if="props.meeting.tags.length" class="flex flex-wrap gap-1.5">
                                <TagChip
                                    v-for="tag in props.meeting.tags"
                                    :key="tag.id"
                                    :kind="tag.type"
                                    :label="tag.target_name ?? t('meetings.show.untitled')"
                                    :href="tagHref(tag)"
                                />
                            </div>
                            <p v-else class="text-sm text-muted-foreground">{{ t('meetings.show.noTags') }}</p>
                        </CardContent>
                    </Card>

                    <Card :class="tabClass('content')">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-sm">
                                <History class="size-4 text-muted-foreground" />
                                {{ t('meetings.detail.versions') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p v-if="props.meeting.versions.length === 0" class="text-sm text-muted-foreground">
                                {{ t('meetings.show.noVersions') }}
                            </p>
                            <div v-else class="space-y-3">
                                <div v-for="version in props.meeting.versions" :key="version.id" class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium">{{ t('meetings.show.versionLabel', { n: version.version }) }}</p>
                                        <p class="truncate text-xs text-muted-foreground">{{ version.reason }}</p>
                                        <p class="mt-0.5 text-xs text-muted-foreground">{{ formatDateTime(version.created_at) }}</p>
                                    </div>
                                    <Button v-if="canManage" size="sm" variant="outline" @click="restoreVersion(version)">{{
                                        t('meetings.show.restore')
                                    }}</Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </div>

        <Dialog v-model:open="shareOpen">
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-4" @submit.prevent="submitShare">
                    <DialogHeader>
                        <DialogTitle>{{ t('meetings.show.shareTitle') }}</DialogTitle>
                        <DialogDescription v-if="isEncrypted">{{ t('encryption.shareHint') }}</DialogDescription>
                        <DialogDescription v-else>{{ t('meetings.show.shareDescription') }}</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-2">
                        <label for="share-recipient-search" class="text-sm font-medium">{{ t('meetings.show.recipients') }}</label>

                        <div v-if="shareRecipients.length > 0" class="flex flex-wrap gap-1.5">
                            <span
                                v-for="recipient in shareRecipients"
                                :key="recipient.email"
                                class="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted/40 px-2.5 py-1 text-xs"
                            >
                                <span class="max-w-[220px] truncate">{{ recipient.name ?? recipient.email }}</span>
                                <span v-if="recipient.name" class="max-w-[180px] truncate text-muted-foreground">{{ recipient.email }}</span>
                                <button
                                    type="button"
                                    class="rounded-full p-0.5 text-muted-foreground hover:bg-background hover:text-foreground"
                                    :aria-label="t('meetings.show.shareRecipientRemove', { email: recipient.email })"
                                    @click="removeShareRecipient(recipient.email)"
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </div>
                        <p v-else class="text-xs text-muted-foreground">{{ t('meetings.show.shareRecipientEmpty') }}</p>

                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                id="share-recipient-search"
                                v-model="shareSearch"
                                type="search"
                                class="pl-9"
                                :placeholder="t('meetings.show.shareRecipientSearch')"
                                autocomplete="off"
                                aria-describedby="share-recipients-hint share-recipients-error"
                                @keydown.enter.prevent="handleShareSearchEnter"
                            />
                            <div
                                v-if="shareSearch.trim() !== ''"
                                class="mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-border bg-card shadow-lg"
                            >
                                <button
                                    v-for="candidate in shareUserResults"
                                    :key="candidate.id"
                                    type="button"
                                    class="flex w-full items-start justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-muted"
                                    @click="addShareUser(candidate)"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium">{{ candidate.name }}</span>
                                        <span class="block truncate text-xs text-muted-foreground">{{ candidate.email }}</span>
                                    </span>
                                    <RoleBadge :job-title="candidate.job_title" :role="candidate.role" />
                                </button>
                                <p v-if="shareUserResults.length === 0" class="px-3 py-2 text-xs text-muted-foreground">
                                    {{ t('meetings.show.shareRecipientNoMatch') }}
                                </p>
                            </div>
                        </div>

                        <p id="share-recipients-hint" class="text-xs text-muted-foreground">
                            {{ requiresSharePassword ? t('meetings.show.recipientsHintSecret') : t('meetings.show.recipientsHint') }}
                        </p>

                        <div v-if="!requiresSharePassword" class="flex flex-col gap-2 sm:flex-row">
                            <Input
                                v-model="shareManualEmail"
                                type="email"
                                class="sm:flex-1"
                                :placeholder="t('meetings.show.shareRecipientManualPlaceholder')"
                                @keydown.enter.prevent="addManualShareEmail"
                            />
                            <Button type="button" variant="outline" @click="addManualShareEmail">
                                {{ t('meetings.show.shareRecipientAdd') }}
                            </Button>
                        </div>
                        <p v-if="shareManualError" class="text-xs font-medium text-destructive">{{ shareManualError }}</p>
                        <p v-if="shareForm.errors.recipients" id="share-recipients-error" class="text-xs font-medium text-destructive">
                            {{ shareForm.errors.recipients }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="share-message" class="text-sm font-medium">{{ t('meetings.show.message') }}</label>
                        <textarea
                            id="share-message"
                            v-model="shareForm.message"
                            rows="3"
                            class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            :placeholder="t('meetings.show.messagePlaceholder')"
                        />
                        <p v-if="shareForm.errors.message" class="text-xs font-medium text-destructive">{{ shareForm.errors.message }}</p>
                    </div>

                    <div v-if="requiresSharePassword" class="space-y-3 rounded-md border border-border/70 p-3">
                        <div class="space-y-1.5">
                            <label for="share-password" class="text-sm font-medium">{{ t('meetings.show.sharePassword') }}</label>
                            <Input
                                id="share-password"
                                v-model="shareForm.password"
                                type="password"
                                autocomplete="new-password"
                                :placeholder="t('meetings.show.sharePasswordPlaceholder')"
                                :aria-invalid="!!shareForm.errors.password"
                                aria-describedby="share-password-hint share-password-error"
                            />
                            <p id="share-password-hint" class="text-xs text-muted-foreground">{{ t('meetings.show.sharePasswordHint') }}</p>
                            <p v-if="shareForm.errors.password" id="share-password-error" class="text-xs font-medium text-destructive">
                                {{ shareForm.errors.password }}
                            </p>
                        </div>
                        <div class="space-y-1.5">
                            <label for="share-password-confirmation" class="text-sm font-medium">{{
                                t('meetings.show.sharePasswordConfirmation')
                            }}</label>
                            <Input
                                id="share-password-confirmation"
                                v-model="shareForm.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                :aria-invalid="!!shareForm.errors.password_confirmation"
                            />
                            <p v-if="shareForm.errors.password_confirmation" class="text-xs font-medium text-destructive">
                                {{ shareForm.errors.password_confirmation }}
                            </p>
                        </div>
                    </div>

                    <label v-if="!isEncrypted && !requiresSharePassword" class="flex items-center gap-2 text-sm">
                        <input v-model="shareForm.include_pdf" type="checkbox" class="size-4 rounded border-input accent-primary" />
                        {{ t('meetings.show.includePdf') }}
                    </label>
                    <p v-else-if="isEncrypted" class="text-xs leading-5 text-muted-foreground">{{ t('encryption.shareHint') }}</p>
                    <p v-else class="text-xs text-muted-foreground">{{ t('meetings.show.sharePdfDisabled') }}</p>
                    <p v-if="shareForm.errors.include_pdf" class="text-xs font-medium text-destructive">{{ shareForm.errors.include_pdf }}</p>

                    <div
                        v-if="requiresShareConfirmation"
                        class="space-y-2 rounded-md border border-warning/30 bg-warning/10 p-3 text-xs text-warning-strong"
                    >
                        <p>{{ shareConfirmText }}</p>
                        <label class="flex items-center gap-2">
                            <input v-model="shareForm.confirm_share" type="checkbox" class="size-4 rounded border-input accent-primary" />
                            {{ t('meetings.show.shareConfirmCheckbox') }}
                        </label>
                        <p v-if="shareForm.errors.confirm_share" class="font-medium">{{ shareForm.errors.confirm_share }}</p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="shareOpen = false">{{ t('meetings.show.cancel') }}</Button>
                        <Button type="submit" :loading="shareForm.processing">
                            <Share2 class="size-4" />
                            {{ t('meetings.show.send') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="editRequestOpen">
            <DialogContent class="sm:max-w-md">
                <form class="space-y-4" @submit.prevent="submitEditRequest">
                    <DialogHeader>
                        <DialogTitle>{{ t('meetings.editRequest.title') }}</DialogTitle>
                        <DialogDescription>{{ t('meetings.editRequest.description') }}</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-1.5">
                        <label for="edit-request-message" class="text-sm font-medium">{{ t('meetings.editRequest.message') }}</label>
                        <textarea
                            id="edit-request-message"
                            v-model="editRequestForm.message"
                            rows="3"
                            class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            :placeholder="t('meetings.editRequest.messagePlaceholder')"
                        />
                        <p v-if="editRequestForm.errors.message" class="text-xs font-medium text-destructive">
                            {{ editRequestForm.errors.message }}
                        </p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="editRequestOpen = false">{{ t('meetings.editRequest.cancel') }}</Button>
                        <Button type="submit" :loading="editRequestForm.processing">
                            <UserPlus class="size-4" />
                            {{ t('meetings.editRequest.send') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <E2eUnlockDialog
            v-if="props.encryption && wrapper"
            :open="unlockOpen"
            :meeting-id="props.meeting.id"
            :encryption="props.encryption"
            :wrapper="wrapper"
            @update:open="unlockOpen = $event"
            @unlocked="handleUnlocked"
        />

        <ActionItemFeedbackDialog
            :open="feedbackTaskId !== null"
            :task="selectedFeedbackTask"
            :can-respond="selectedFeedbackTask ? canEditTask(selectedFeedbackTask) : false"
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

        <Dialog :open="Boolean(editingSummary)" @update:open="(open) => !open && !editSummaryBusy && (editingSummary = null)">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ t('ai.editTitle', { n: editingSummary?.version ?? '' }) }}</DialogTitle>
                    <DialogDescription>{{ t('ai.editDescription') }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="ai-edit-ringkasan">{{ t('ai.summaryLabel') }}</Label>
                        <textarea
                            id="ai-edit-ringkasan"
                            v-model="editSummaryForm.ringkasan"
                            rows="4"
                            class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="ai-edit-poin">{{ t('ai.pointsLabel') }}</Label>
                            <textarea
                                id="ai-edit-poin"
                                v-model="editSummaryForm.poin"
                                rows="6"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :placeholder="t('ai.linesPlaceholder')"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ai-edit-keputusan">{{ t('ai.decisionsLabel') }}</Label>
                            <textarea
                                id="ai-edit-keputusan"
                                v-model="editSummaryForm.keputusan"
                                rows="6"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :placeholder="t('ai.linesPlaceholder')"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">{{ t('ai.editHint') }}</p>
                    <p
                        v-if="editSummaryError"
                        role="alert"
                        class="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs font-medium text-destructive-strong"
                    >
                        {{ editSummaryError }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" :disabled="editSummaryBusy" @click="editingSummary = null">{{
                        t('common.cancel')
                    }}</Button>
                    <Button type="button" :loading="editSummaryBusy" @click="submitSummaryEdit">{{ t('common.save') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="Boolean(historySummary)" @update:open="(open) => !open && (historySummary = null)">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ t('ai.historyTitle', { n: historySummary?.version ?? '' }) }}</DialogTitle>
                    <DialogDescription>{{ t('ai.historyDescription') }}</DialogDescription>
                </DialogHeader>

                <p v-if="historyLoading" class="py-4 text-sm text-muted-foreground">{{ t('common.loading') }}</p>
                <p
                    v-else-if="historyError"
                    class="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs font-medium text-destructive-strong"
                >
                    {{ historyError }}
                </p>
                <p v-else-if="historyRevisions.length === 0" class="py-4 text-sm text-muted-foreground">{{ t('ai.historyEmpty') }}</p>
                <div v-else class="max-h-[60vh] space-y-3 overflow-y-auto pr-1">
                    <article v-for="revision in historyRevisions" :key="revision.id" class="rounded-lg border border-border/70 p-3">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-semibold">{{ t('ai.revisionVersion', { n: revision.version }) }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="
                                    revision.source === 'manual'
                                        ? 'bg-warning-soft text-warning-strong'
                                        : revision.source === 'revert'
                                          ? 'bg-info-soft text-info-strong'
                                          : 'bg-ai-soft text-ai'
                                "
                            >
                                {{ revisionSourceLabel(revision.source) }}
                            </span>
                            <span v-if="revision.editor" class="text-muted-foreground">{{ revision.editor.name }}</span>
                            <span class="text-muted-foreground">{{ formatDateTime(revision.created_at) }}</span>
                        </div>
                        <p v-if="revision.content.ringkasan" class="mt-2 whitespace-pre-wrap text-sm leading-6">{{ revision.content.ringkasan }}</p>
                        <p v-if="revision.content.poin?.length" class="mt-1.5 text-xs leading-5 text-muted-foreground">
                            {{ t('ai.pointsCount', { n: revision.content.poin.length }) }} ·
                            {{ t('ai.decisionsCount', { n: revision.content.keputusan?.length ?? 0 }) }}
                        </p>
                    </article>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="historySummary = null">{{ t('common.close') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="confirmState.open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ confirmState.title }}</DialogTitle>
                    <DialogDescription>{{ confirmState.description }}</DialogDescription>
                </DialogHeader>

                <div v-if="confirmState.kind === 'finalize'" class="space-y-1.5">
                    <label for="finalize-approver" class="text-sm font-medium">{{ t('meetings.show.approverOptional') }}</label>
                    <Select id="finalize-approver" v-model="finalizeApproverId">
                        <option value="">{{ t('meetings.show.noApprover') }}</option>
                        <option v-for="candidate in finalizeApproverOptions" :key="candidate.id" :value="String(candidate.id)">
                            {{ candidate.name }}
                        </option>
                    </Select>
                    <p class="text-xs text-muted-foreground">{{ t('meetings.show.approverHint') }}</p>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="confirmState.open = false">{{ t('meetings.show.cancel') }}</Button>
                    <Button :variant="confirmState.tone === 'danger' ? 'destructive' : 'default'" @click="runConfirm">{{
                        confirmState.label
                    }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <TrackoMeetingDialog v-model:open="trackoDialogOpen" :meeting="props.meeting" />
    </AppLayout>
</template>
