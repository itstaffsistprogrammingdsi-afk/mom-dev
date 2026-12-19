<script setup lang="ts">
import AvatarGroup from '@/components/AvatarGroup.vue';
import E2ePasswordChangeDialog from '@/components/E2ePasswordChangeDialog.vue';
import E2eUnlockDialog from '@/components/E2eUnlockDialog.vue';
import MinutesCanvas from '@/components/minutes/MinutesCanvas.vue';
import PageHeader from '@/components/PageHeader.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { decryptContent, encryptContent, isCryptoAvailable, isE2eWrapper, notifyEncryptionUnlocked } from '@/lib/e2e';
import { clearDek, getDek } from '@/lib/e2e-key-store';
import { actionPriorityLabels, confidentialityLabels, roleLabels } from '@/lib/labels';
import { generateMeetingNumber, isGeneratedMeetingNumber, replaceMeetingNumberDivision, resolveNotetakerDivisionName } from '@/lib/meetingNumber';
import { createClientId, heartbeatPresence, leavePresence, type PresenceUser } from '@/lib/presence';
import { sanitizeE2eContent } from '@/lib/tiptap';
import {
    type BreadcrumbItem,
    type Division,
    type E2eKeyMaterial,
    type E2eWrapper,
    type Location,
    type Meeting,
    type MeetingSignatures,
    type Participant,
    type SharedData,
    type Tag,
} from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    CircleDashed,
    KeyRound,
    Loader2,
    LockKeyhole,
    Maximize2,
    Minimize2,
    PenLine,
    Plus,
    Search,
    Settings2,
    UserRound,
    Users,
    Wifi,
    X,
} from 'lucide-vue-next';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const MeetingEditor = defineAsyncComponent(() => import('@/components/MeetingEditor.vue'));

interface EditableMeeting extends Meeting {
    participants: Participant[];
    tags: Tag[];
    division?: Division | null;
}

const props = defineProps<{
    meeting: EditableMeeting;
    encryption?: E2eKeyMaterial | null;
    users: {
        id: number;
        name: string;
        job_title?: string | null;
        role?: string;
        division_id?: number | null;
        division_name?: string | null;
        can_approve?: boolean;
    }[];
    divisions: Division[];
    locations: Location[];
    topics: { id: number; name: string }[];
    collab?: { url: string; document: string; token: string; user: string } | null;
    creatorName: string;
    creatorDivisionName?: string | null;
    approverName: string;
    defaultApproverName?: string;
    signatures: MeetingSignatures;
    can: { changeConfidentiality: boolean; changeEncryptionPassword?: boolean };
}>();

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const { t, locale } = useI18n();
const collabUrl = props.collab?.url ?? null;

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.documents'), href: '/notulen' },
    { title: props.meeting.title, href: `/notulen/${props.meeting.id}` },
    { title: t('editor.breadcrumbEdit'), href: `/notulen/${props.meeting.id}/sunting` },
]);

interface EditForm {
    title: string;
    nomor_notulensi: string;
    editor_mode: 'docs' | 'sheet';
    location_id: string;
    agenda: string;
    notetaker_name: string;
    approver_name: string;
    confidentiality: string;
    priority: string;
    content: JSONContent;
    content_revision: number;
}

const form = useForm<EditForm>({
    title: props.meeting.title,
    nomor_notulensi: props.meeting.nomor_notulensi ?? '',
    editor_mode: (props.meeting.editor_mode ?? 'docs') as 'docs' | 'sheet',
    location_id: props.meeting.location_id ? String(props.meeting.location_id) : '',
    agenda: props.meeting.agenda ?? '',
    notetaker_name: props.meeting.notetaker_name ?? props.creatorName,
    approver_name: props.meeting.approver_name?.trim() || props.approverName || '',
    confidentiality: props.meeting.confidentiality,
    priority: props.meeting.priority ?? 'medium',
    content: (props.meeting.content ?? { type: 'doc', content: [{ type: 'paragraph' }] }) as JSONContent,
    content_revision: props.meeting.content_revision ?? 0,
});

const nomorAuto = ref(isGeneratedMeetingNumber(form.nomor_notulensi) || form.nomor_notulensi.trim() === '');

function resolveEditDivisionName(notetakerName: string): string | null {
    return resolveNotetakerDivisionName({
        notetakerName,
        users: props.users,
        divisions: props.divisions,
        creatorDivisionName: props.creatorDivisionName,
        meetingDivisionName: props.meeting.division?.name ?? null,
    });
}

const nomorModel = computed({
    get: () => form.nomor_notulensi,
    set: (value: string) => {
        if (value === form.nomor_notulensi) {
            return;
        }

        nomorAuto.value = false;
        form.nomor_notulensi = value;
    },
});

watch(
    () => form.notetaker_name,
    (notetakerName, previous) => {
        if (!nomorAuto.value || notetakerName === previous) {
            return;
        }

        const divisionName = resolveEditDivisionName(notetakerName);

        form.nomor_notulensi =
            form.nomor_notulensi.trim() === ''
                ? generateMeetingNumber(props.meeting.scheduled_at, divisionName)
                : replaceMeetingNumberDivision(form.nomor_notulensi, divisionName);
    },
);

const eligibleApprovers = computed(() => {
    const eligible = props.users.filter((userOption) => userOption.can_approve === true);
    const defaultName = props.defaultApproverName?.trim();

    if (!defaultName || eligible.some((userOption) => userOption.name.trim().toLowerCase() === defaultName.toLowerCase())) {
        return eligible;
    }

    return [
        {
            id: -1,
            name: defaultName,
            job_title: t('editor.defaultApproverRole'),
            role: '',
            can_approve: true,
        },
        ...eligible,
    ];
});
const approverListOpen = ref(false);
const approverEdited = ref(false);
const approverActiveIndex = ref(-1);
const approverWrapper = ref<HTMLElement | null>(null);
const approverDropdown = ref<HTMLElement | null>(null);
const approverDropdownStyle = ref<Record<string, string>>({});
const filteredApprovers = computed(() => {
    const query = approverEdited.value ? form.approver_name.trim().toLowerCase() : '';
    const tokens = query.split(/\s+/).filter(Boolean);
    const eligible = eligibleApprovers.value;
    const matches =
        tokens.length === 0
            ? eligible
            : eligible.filter((userOption) => {
                  const haystack = [
                      userOption.name,
                      userOption.job_title ?? '',
                      userOption.role ?? '',
                      userOption.role ? (roleLabels[userOption.role] ?? '') : '',
                  ]
                      .join(' ')
                      .toLowerCase();

                  return tokens.every((token) => haystack.includes(token));
              });

    return matches.slice(0, 20);
});

function positionApproverDropdown(): void {
    const input = approverWrapper.value?.querySelector('input');

    if (!input) {
        return;
    }

    const rect = input.getBoundingClientRect();
    const gap = 4;
    const margin = 8;
    const spaceBelow = window.innerHeight - rect.bottom - margin;
    const spaceAbove = rect.top - margin;
    const openAbove = spaceBelow < 160 && spaceAbove > spaceBelow;
    const maxHeight = Math.min(256, Math.max(96, openAbove ? spaceAbove : spaceBelow));
    const style: Record<string, string> = {
        position: 'fixed',
        left: `${Math.round(rect.left)}px`,
        width: `${Math.round(rect.width)}px`,
        maxHeight: `${Math.round(maxHeight)}px`,
    };

    if (openAbove) {
        style.bottom = `${Math.round(window.innerHeight - rect.top + gap)}px`;
    } else {
        style.top = `${Math.round(rect.bottom + gap)}px`;
    }

    approverDropdownStyle.value = style;
}

function openApproverList(): void {
    positionApproverDropdown();
    approverListOpen.value = true;
}

function closeApproverList(): void {
    approverListOpen.value = false;
    approverActiveIndex.value = -1;
}

function handleApproverInput(): void {
    approverEdited.value = true;
    openApproverList();
}

function selectApprover(userOption: { id: number; name: string; job_title?: string | null; role?: string }): void {
    form.approver_name = userOption.name;
    approverEdited.value = false;
    closeApproverList();
}

function onApproverKeydown(event: KeyboardEvent): void {
    const items = filteredApprovers.value;

    if (event.key === 'Escape') {
        closeApproverList();

        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        if (!approverListOpen.value) {
            openApproverList();
        }

        if (items.length === 0) {
            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowDown') {
            approverActiveIndex.value = approverActiveIndex.value < items.length - 1 ? approverActiveIndex.value + 1 : 0;
        } else {
            approverActiveIndex.value = approverActiveIndex.value > 0 ? approverActiveIndex.value - 1 : items.length - 1;
        }

        return;
    }

    if (event.key === 'Enter' && approverListOpen.value && approverActiveIndex.value >= 0 && items[approverActiveIndex.value]) {
        event.preventDefault();
        selectApprover(items[approverActiveIndex.value]);
    }
}

function handleApproverOutsidePointer(event: PointerEvent): void {
    if (!approverListOpen.value) {
        return;
    }

    const target = event.target as Node | null;

    if (target && (approverWrapper.value?.contains(target) || approverDropdown.value?.contains(target))) {
        return;
    }

    closeApproverList();
}

function handleApproverViewportChange(): void {
    if (approverListOpen.value) {
        positionApproverDropdown();
    }
}

watch(
    () => form.approver_name,
    () => {
        approverActiveIndex.value = -1;
    },
);

const autosaveState = ref<'idle' | 'saving' | 'saved' | 'error' | 'offline'>('idle');
const clientId = createClientId();
const activeSection = ref('content');
const activePresences = ref<PresenceUser[]>([]);
let presenceTimer: ReturnType<typeof setInterval> | null = null;
let presentChannel: BroadcastChannel | null = null;

const conflictOpen = ref(false);
const conflictData = ref<{ message?: string; current_revision?: number; current_updated_at?: string | null; editor?: { id?: number; name?: string } | null } | null>(null);
const conflictError = ref('');
const conflictCopyBusy = ref(false);

function sectionLabel(section: string | null | undefined): string {
    if (!section) {
        return '';
    }

    const key = `presence.sections.${section}`;
    const translated = t(key);

    return translated === key ? section : translated;
}

function sectionEditors(section: string): PresenceUser[] {
    return activePresences.value.filter((presence) => !presence.is_self && presence.status === 'editing' && presence.section === section);
}

function sectionEditorsLabel(section: string): string {
    return sectionEditors(section)
        .map((presence) => presence.name)
        .join(', ');
}

async function sendPresenceHeartbeat() {
    if (document.visibilityState !== 'visible') {
        return;
    }

    activePresences.value = await heartbeatPresence(props.meeting.id, clientId, {
        status: 'editing',
        section: activeSection.value,
        context: { label: sectionLabel(activeSection.value) },
    });
}

function setActiveSection(section: string) {
    if (activeSection.value === section) {
        return;
    }

    activeSection.value = section;
    void sendPresenceHeartbeat();
}

function handlePresenceVisibility() {
    if (document.visibilityState === 'visible') {
        void sendPresenceHeartbeat();
    } else {
        leavePresence(props.meeting.id, clientId);
    }
}

function handlePresencePageHide() {
    leavePresence(props.meeting.id, clientId);
}

function openConflict(payload: { message?: string; current_revision?: number; current_updated_at?: string | null; editor?: { id?: number; name?: string } | null }) {
    conflictData.value = payload;
    conflictError.value = '';
    conflictOpen.value = true;
}

function reloadLatestVersion() {
    window.location.reload();
}

function saveConflictCopy() {
    if (!conflictOpen.value || isEncrypted.value || conflictCopyBusy.value) {
        return;
    }

    conflictCopyBusy.value = true;
    conflictError.value = '';

    router.post(
        route('meetings.store'),
        {
            title: `${form.title} (Salinan)`,
            meeting_type: props.meeting.meeting_type,
            division_id: props.meeting.division?.id ?? null,
            location_id: form.location_id || null,
            scheduled_at: props.meeting.scheduled_at,
            confidentiality: form.confidentiality,
            priority: form.priority,
            notetaker_name: form.notetaker_name,
            agenda: form.agenda,
            content: form.content,
            participant_ids: [],
        },
        {
            onError: (errors) => {
                const first = Object.values(errors)[0];
                conflictError.value = Array.isArray(first) ? first[0] : (first ?? t('presence.conflictError'));
            },
            onFinish: () => {
                conflictCopyBusy.value = false;
            },
        },
    );
}
const lastSavedAt = ref<string | null>(null);
const isDirty = ref(false);
const isOffline = ref(false);
const isEncrypted = computed(() => Boolean(props.meeting.is_e2e_encrypted));
const decryptedContent = ref<JSONContent | null>(null);
const unlockOpen = ref(false);
const passwordChangeOpen = ref(false);
const unlockError = ref('');
const encrypting = ref(false);
const cryptoAvailable = isCryptoAvailable();
const wrapper = computed<E2eWrapper | null>(() => (isE2eWrapper(props.meeting.content) ? props.meeting.content : null));
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;
let autosaveReady = false;

const autosaveLabel = computed(() => {
    if (autosaveState.value === 'saving') {
        return t('editor.autosave.saving');
    }

    if (autosaveState.value === 'saved') {
        return t('editor.autosave.saved', { time: lastSavedAt.value ?? '' }).trim();
    }

    if (autosaveState.value === 'error') {
        return t('editor.autosave.failed');
    }

    if (autosaveState.value === 'offline') {
        return t('editor.autosave.offline');
    }

    return t('editor.autosave.idle');
});

const autosaveTone = computed(() => {
    if (autosaveState.value === 'error') {
        return 'text-destructive';
    }

    if (autosaveState.value === 'offline') {
        return 'text-warning-strong';
    }

    if (autosaveState.value === 'saved') {
        return 'text-success-strong';
    }

    return 'text-muted-foreground';
});

const settingsOpen = ref(typeof window === 'undefined' || window.localStorage.getItem('meeting-edit:settings') !== 'closed');
const settingsSummary = computed(() => {
    const parts: string[] = [];

    if (form.notetaker_name.trim() !== '') {
        parts.push(form.notetaker_name.trim());
    }

    if (confidentialityLabels[form.confidentiality]) {
        parts.push(confidentialityLabels[form.confidentiality]);
    }

    if (actionPriorityLabels[form.priority]) {
        parts.push(actionPriorityLabels[form.priority]);
    }

    return parts.join(' · ');
});

watch(settingsOpen, (open) => {
    window.localStorage.setItem('meeting-edit:settings', open ? 'open' : 'closed');
});

const collabActive = computed(() => Boolean(props.collab));
const participants = computed(() =>
    props.meeting.participants.map((participant) => ({
        id: participant.id,
        userId: participant.user_id,
        name: participant.user?.name ?? participant.name ?? participant.email ?? 'Tanpa nama',
        source: participant.source ?? 'manual',
        email: participant.user?.email ?? participant.email ?? null,
        jobTitle: participant.user?.job_title ?? null,
        role: participant.user?.role ?? null,
    })),
);

const memberQuery = ref('');
const memberBusy = ref(false);

const addableUsers = computed(() => {
    const existingIds = new Set(
        props.meeting.participants.map((participant) => participant.user_id).filter((id): id is number => id !== null),
    );
    const query = memberQuery.value.trim().toLowerCase();

    return props.users
        .filter((user) => !existingIds.has(user.id))
        .filter((user) => {
            if (!query) {
                return true;
            }

            return [user.name, user.job_title ?? '', user.role ?? ''].join(' ').toLowerCase().includes(query);
        })
        .slice(0, 8);
});

function addMember(userId: number) {
    if (memberBusy.value) {
        return;
    }

    memberBusy.value = true;
    router.post(
        route('meetings.members.store', props.meeting.id),
        { user_id: userId },
        {
            preserveScroll: true,
            onSuccess: () => {
                memberQuery.value = '';
            },
            onFinish: () => {
                memberBusy.value = false;
            },
        },
    );
}

function removeMember(userId: number | null) {
    if (!userId || memberBusy.value) {
        return;
    }

    memberBusy.value = true;
    router.delete(route('meetings.members.destroy', { meeting: props.meeting.id, user: userId }), {
        preserveScroll: true,
        onFinish: () => {
            memberBusy.value = false;
        },
    });
}

function initials(name: string): string {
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

function handleOnline() {
    isOffline.value = false;

    if (isDirty.value) {
        scheduleAutosave();
    }
}

function handleOffline() {
    isOffline.value = true;

    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
        autosaveTimer = null;
    }

    if (isDirty.value) {
        autosaveState.value = 'offline';
    }
}

function handleBeforeUnload(event: BeforeUnloadEvent) {
    if (!isDirty.value) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

function scheduleAutosave() {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    autosaveTimer = setTimeout(runAutosave, 1500);
}

function applyDecryptedContent(content: JSONContent) {
    decryptedContent.value = content;
    form.content = content;
    isDirty.value = false;
    autosaveReady = false;

    window.setTimeout(() => {
        autosaveReady = true;
    }, 800);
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

async function hydrateFromCache() {
    if (!cryptoAvailable) {
        unlockError.value = t('encryption.browserUnsupported');
        unlockOpen.value = true;

        return;
    }

    if (!props.encryption || !wrapper.value) {
        unlockError.value = t('encryption.invalidData');
        unlockOpen.value = true;

        return;
    }

    const dek = getDek(user.value.id, props.meeting.id);

    if (!dek) {
        unlockOpen.value = true;

        return;
    }

    try {
        applyDecryptedContent(sanitizeE2eContent(await decryptContent(dek, wrapper.value)));
        void notifyEncryptionUnlocked(props.meeting.id);
    } catch {
        clearDek(user.value.id, props.meeting.id);
        unlockError.value = t('encryption.invalidData');
        unlockOpen.value = true;
    }
}

function handleUnlocked(content: JSONContent) {
    unlockError.value = '';
    unlockOpen.value = false;
    applyDecryptedContent(content);
}

const contentWide = ref(false);

function toggleContentWide() {
    contentWide.value = !contentWide.value;
}

function handleContentWideEscape(event: KeyboardEvent) {
    if (event.key === 'Escape' && contentWide.value) {
        contentWide.value = false;
    }
}

watch(contentWide, (open) => {
    document.body.classList.toggle('overflow-hidden', open);
});

watch(
    () => form.editor_mode,
    (mode) => {
        if (mode !== 'sheet') {
            contentWide.value = false;
        }
    },
);

onMounted(() => {
    isOffline.value = !navigator.onLine;

    if (isOffline.value) {
        autosaveState.value = 'offline';
    }

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('beforeunload', handleBeforeUnload);
    window.addEventListener('keydown', handleContentWideEscape);

    if (isEncrypted.value) {
        void hydrateFromCache();
    } else {
        window.setTimeout(() => {
            autosaveReady = true;
        }, 800);
    }
});

watch(
    () => [form.title, form.nomor_notulensi, form.editor_mode, form.location_id, form.agenda, form.notetaker_name, form.approver_name, form.confidentiality, form.priority, form.content],
    () => {
        if (!autosaveReady) {
            return;
        }

        isDirty.value = true;

        if (isOffline.value) {
            autosaveState.value = 'offline';

            return;
        }

        scheduleAutosave();
    },
    { deep: true },
);

async function runAutosave() {
    if (form.processing || props.meeting.status !== 'draft') {
        return;
    }

    if (isOffline.value) {
        autosaveState.value = 'offline';

        return;
    }

    autosaveState.value = 'saving';

    let payloadContent: JSONContent | E2eWrapper = form.content;

    if (isEncrypted.value) {
        if (!decryptedContent.value) {
            autosaveState.value = 'error';

            return;
        }

        const dek = getDek(user.value.id, props.meeting.id);

        if (!dek) {
            autosaveState.value = 'error';

            return;
        }

        try {
            payloadContent = await encryptContent(dek, sanitizeE2eContent(form.content));
        } catch {
            autosaveState.value = 'error';

            return;
        }
    }

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

        const response = await fetch(route('meetings.autosave', props.meeting.id), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                title: form.title,
                nomor_notulensi: form.nomor_notulensi,
                editor_mode: form.editor_mode,
                location_id: form.location_id || null,
                agenda: form.agenda,
                notetaker_name: form.notetaker_name,
                approver_name: form.approver_name,
                confidentiality: form.confidentiality,
                priority: form.priority,
                content: payloadContent,
                content_revision: form.content_revision,
            }),
        });

        if (response.status === 409) {
            const conflict = (await response.json()) as {
                message?: string;
                current_revision?: number;
                current_updated_at?: string | null;
                editor?: { id?: number; name?: string } | null;
            };
            autosaveState.value = 'idle';
            openConflict(conflict);

            return;
        }

        if (!response.ok) {
            throw new Error(await response.text());
        }

        const data = await response.json();

        if (typeof data.content_revision === 'number') {
            form.content_revision = data.content_revision;
            presentChannel?.postMessage({ type: 'updated', revision: data.content_revision });
        }

        if (typeof data.nomor_notulensi === 'string' && data.nomor_notulensi !== form.nomor_notulensi) {
            form.nomor_notulensi = data.nomor_notulensi;
        }

        lastSavedAt.value = new Date(data.saved_at).toLocaleTimeString(locale.value, {
            hour: '2-digit',
            minute: '2-digit',
        });
        isDirty.value = false;
        autosaveState.value = 'saved';
    } catch {
        autosaveState.value = isOffline.value ? 'offline' : 'error';
    }
}

onBeforeUnmount(() => {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    window.removeEventListener('keydown', handleContentWideEscape);
    document.body.classList.remove('overflow-hidden');
});

async function submit() {
    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    if (isEncrypted.value) {
        if (!decryptedContent.value) {
            openUnlock();

            return;
        }

        const dek = getDek(user.value.id, props.meeting.id);

        if (!dek) {
            openUnlock();

            return;
        }

        encrypting.value = true;

        try {
            const payload = await encryptContent(dek, sanitizeE2eContent(form.content));
            form.transform((data) => ({ ...data, content: payload }) as Record<string, unknown>);
        } catch {
            encrypting.value = false;
            unlockError.value = t('encryption.invalidData');

            return;
        }
    }

    form.patch(route('meetings.update', props.meeting.id), {
        onSuccess: () => {
            isDirty.value = false;
        },
        onError: (errors) => {
            form.transform((data) => data);

            if (errors.content_revision) {
                openConflict({ message: errors.content_revision });
            }
        },
        onFinish: () => {
            encrypting.value = false;
        },
    });
}

onMounted(() => {
    void sendPresenceHeartbeat();
    presenceTimer = setInterval(() => void sendPresenceHeartbeat(), 10_000);
    document.addEventListener('visibilitychange', handlePresenceVisibility);
    document.addEventListener('pointerdown', handleApproverOutsidePointer);
    window.addEventListener('pagehide', handlePresencePageHide);
    window.addEventListener('resize', handleApproverViewportChange);
    window.addEventListener('scroll', handleApproverViewportChange, true);

    if (typeof BroadcastChannel !== 'undefined') {
        presentChannel = new BroadcastChannel(`meeting-present-${props.meeting.id}`);
    }
});

onBeforeUnmount(() => {
    if (presenceTimer) {
        clearInterval(presenceTimer);
    }

    document.removeEventListener('visibilitychange', handlePresenceVisibility);
    document.removeEventListener('pointerdown', handleApproverOutsidePointer);
    window.removeEventListener('pagehide', handlePresencePageHide);
    window.removeEventListener('resize', handleApproverViewportChange);
    window.removeEventListener('scroll', handleApproverViewportChange, true);
    leavePresence(props.meeting.id, clientId);
    presentChannel?.close();
});
</script>

<template>
    <Head :title="t('editor.editHead', { title: props.meeting.title })" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="mx-auto flex w-full max-w-[1800px] flex-col gap-6 px-4 py-6 md:px-8 md:py-8" @submit.prevent="submit">
            <PageHeader
                :title="props.meeting.document_type === 'meeting' ? t('editor.title') : t('editor.titleDocument')"
                :description="t('editor.description')"
            >
                <template #actions>
                    <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                        <span
                            class="inline-flex basis-full items-center justify-center gap-2 text-xs font-medium transition-colors duration-fast sm:basis-auto sm:justify-start"
                            :class="autosaveTone"
                            role="status"
                            aria-live="polite"
                        >
                            <Loader2 v-if="autosaveState === 'saving'" class="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                            <CheckCircle2 v-else-if="autosaveState === 'saved'" class="size-3.5" aria-hidden="true" />
                            <AlertCircle v-else-if="autosaveState === 'error'" class="size-3.5" aria-hidden="true" />
                            <Wifi v-else-if="autosaveState === 'offline'" class="size-3.5" aria-hidden="true" />
                            <CircleDashed v-else class="size-3.5" aria-hidden="true" />
                            {{ autosaveLabel }}
                        </span>
                        <Button variant="outline" as-child class="flex-1 sm:flex-none">
                            <Link :href="route('meetings.show', props.meeting.id)">{{ t('editor.viewDocument') }}</Link>
                        </Button>
                        <Button type="submit" :loading="form.processing || encrypting" class="flex-1 sm:flex-none">{{ t('editor.finish') }}</Button>
                    </div>
                </template>
            </PageHeader>

            <div
                class="grid gap-6"
                :class="form.editor_mode === 'sheet' ? 'min-[1800px]:grid-cols-1' : 'min-[1800px]:grid-cols-[minmax(0,1fr)_340px]'"
            >
                <div class="min-w-0 space-y-6">
                    <Collapsible v-model:open="settingsOpen" class="rounded-lg border border-border bg-card" @focusin="setActiveSection('settings')">
                        <CollapsibleTrigger
                            type="button"
                            class="flex w-full items-start justify-between gap-3 rounded-lg p-5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 md:p-6"
                            :title="t('editor.settingsToggle')"
                        >
                            <div class="min-w-0">
                                <h2 class="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                    <Settings2 class="size-4 text-muted-foreground" aria-hidden="true" />
                                    {{ t('editor.settings') }}
                                    <span v-if="sectionEditors('settings').length" class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-medium text-success-strong">
                                        <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                        {{ t('presence.sectionEditing', { name: sectionEditorsLabel('settings') }) }}
                                    </span>
                                </h2>
                                <p v-if="!settingsOpen && settingsSummary" class="mt-1 truncate text-xs text-muted-foreground">
                                    {{ settingsSummary }}
                                </p>
                                <p v-else class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('editor.settingsHint') }}</p>
                            </div>
                            <ChevronDown
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground transition-transform duration-fast"
                                :class="settingsOpen ? 'rotate-180' : ''"
                                aria-hidden="true"
                            />
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <div class="grid gap-4 border-t border-border/60 px-5 pb-5 pt-4 sm:grid-cols-2 md:px-6 md:pb-6 xl:grid-cols-3">
                                <div v-if="props.meeting.document_type === 'meeting'" class="space-y-1.5">
                                    <Label for="edit-location_id">{{ t('editor.businessLocation') }}</Label>
                                    <Select id="edit-location_id" v-model="form.location_id">
                                        <option value="">{{ t('meetings.create.noBusinessLocation') }}</option>
                                        <option v-for="location in props.locations" :key="location.id" :value="String(location.id)">
                                            {{ location.name }}{{ location.branch ? ` — ${location.branch.name}` : '' }}
                                        </option>
                                    </Select>
                                    <p v-if="form.errors.location_id" class="text-xs font-medium text-destructive">{{ form.errors.location_id }}</p>
                                </div>
                                <div v-if="props.meeting.document_type === 'meeting'" class="space-y-1.5">
                                    <Label for="notetaker_name" class="flex items-center gap-2">
                                        <UserRound class="size-4 text-muted-foreground" />
                                        {{ t('editor.notetaker') }}
                                    </Label>
                                    <Input
                                        id="notetaker_name"
                                        v-model="form.notetaker_name"
                                        list="edit-notetaker-options"
                                        :placeholder="t('editor.notetakerPlaceholder')"
                                        :aria-invalid="Boolean(form.errors.notetaker_name)"
                                        aria-describedby="edit-notetaker-hint edit-notetaker-error"
                                    />
                                    <datalist id="edit-notetaker-options">
                                        <option v-for="userOption in props.users" :key="userOption.id" :value="userOption.name" />
                                    </datalist>
                                    <p id="edit-notetaker-hint" class="text-xs text-muted-foreground">{{ t('editor.notetakerHint') }}</p>
                                    <p
                                        v-if="form.errors.notetaker_name"
                                        id="edit-notetaker-error"
                                        role="alert"
                                        class="text-xs font-medium text-destructive"
                                    >
                                        {{ form.errors.notetaker_name }}
                                    </p>
                                </div>
                                <div v-if="props.meeting.document_type === 'meeting'" class="space-y-1.5">
                                    <Label for="approver_name" class="flex items-center gap-2">
                                        <PenLine class="size-4 text-muted-foreground" />
                                        {{ t('editor.approver') }}
                                    </Label>
                                    <div ref="approverWrapper" class="relative" @focusin="openApproverList">
                                        <Input
                                            id="approver_name"
                                            v-model="form.approver_name"
                                            autocomplete="off"
                                            role="combobox"
                                            aria-autocomplete="list"
                                            :aria-expanded="approverListOpen"
                                            aria-controls="edit-approver-listbox"
                                            :aria-activedescendant="
                                                approverActiveIndex >= 0 && filteredApprovers[approverActiveIndex]
                                                    ? `edit-approver-option-${filteredApprovers[approverActiveIndex].id}`
                                                    : undefined
                                            "
                                            :placeholder="t('editor.approverPlaceholder')"
                                            :aria-invalid="Boolean(form.errors.approver_name)"
                                            aria-describedby="edit-approver-hint edit-approver-error"
                                            @click="openApproverList"
                                            @input="handleApproverInput"
                                            @keydown="onApproverKeydown"
                                        />
                                        <Teleport to="body">
                                            <div
                                                v-if="approverListOpen"
                                                id="edit-approver-listbox"
                                                ref="approverDropdown"
                                                role="listbox"
                                                :style="approverDropdownStyle"
                                                class="z-[80] overflow-y-auto overscroll-contain rounded-lg border border-border bg-popover p-1.5 shadow-card"
                                                @pointerdown.stop
                                            >
                                                <p
                                                    v-if="filteredApprovers.length === 0"
                                                    class="px-2 py-3 text-xs text-muted-foreground"
                                                >
                                                    {{ t('editor.approverNoMatch') }}
                                                </p>
                                                <button
                                                    v-for="(userOption, index) in filteredApprovers"
                                                    :id="`edit-approver-option-${userOption.id}`"
                                                    :key="userOption.id"
                                                    type="button"
                                                    role="option"
                                                    :aria-selected="form.approver_name === userOption.name"
                                                    class="flex w-full items-center gap-2 rounded-md px-2 py-2 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                    :class="index === approverActiveIndex ? 'bg-muted' : 'hover:bg-muted/60'"
                                                    @mousedown.prevent
                                                    @click="selectApprover(userOption)"
                                                >
                                                    <span
                                                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-secondary-foreground"
                                                    >
                                                        {{ initials(userOption.name) }}
                                                    </span>
                                                    <span class="min-w-0 flex-1 truncate font-medium">{{ userOption.name }}</span>
                                                    <span class="max-w-32 truncate text-xs text-muted-foreground">
                                                        {{ userOption.job_title || (userOption.role ? (roleLabels[userOption.role] ?? userOption.role) : '') }}
                                                    </span>
                                                </button>
                                            </div>
                                        </Teleport>
                                    </div>
                                    <p id="edit-approver-hint" class="text-xs text-muted-foreground">{{ t('editor.approverHint') }}</p>
                                    <p
                                        v-if="form.errors.approver_name"
                                        id="edit-approver-error"
                                        role="alert"
                                        class="text-xs font-medium text-destructive"
                                    >
                                        {{ form.errors.approver_name }}
                                    </p>
                                </div>
                                <div class="space-y-1.5">
                                    <Label for="confidentiality">{{ t('editor.confidentiality') }}</Label>
                                    <Select id="confidentiality" v-model="form.confidentiality" :disabled="!props.can.changeConfidentiality">
                                        <option v-for="(label, value) in confidentialityLabels" :key="value" :value="value">{{ label }}</option>
                                    </Select>
                                    <p v-if="!props.can.changeConfidentiality" class="text-xs text-muted-foreground">
                                        {{ t('editor.confidentialityHint') }}
                                    </p>
                                </div>
                                <div class="space-y-1.5">
                                    <Label for="priority">{{ t('editor.priority') }}</Label>
                                    <Select id="priority" v-model="form.priority">
                                        <option v-for="(label, value) in actionPriorityLabels" :key="value" :value="value">{{ label }}</option>
                                    </Select>
                                </div>
                            </div>
                        </CollapsibleContent>
                    </Collapsible>

                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5" @focusin="setActiveSection('title')">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label for="title">{{ t('editor.titleField') }}</Label>
                                <span v-if="sectionEditors('title').length" class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-medium text-success-strong">
                                    <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                    {{ t('presence.sectionEditing', { name: sectionEditorsLabel('title') }) }}
                                </span>
                            </div>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-11 text-base font-semibold"
                                :aria-invalid="Boolean(form.errors.title)"
                                aria-describedby="edit-title-error"
                            />
                            <p v-if="form.errors.title" id="edit-title-error" class="text-xs font-medium text-destructive">{{ form.errors.title }}</p>
                        </div>

                        <div class="mt-4 space-y-1.5" @focusin="setActiveSection('agenda')">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Label for="agenda">{{ t('editor.agenda') }}</Label>
                                <span v-if="sectionEditors('agenda').length" class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-medium text-success-strong">
                                    <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                    {{ t('presence.sectionEditing', { name: sectionEditorsLabel('agenda') }) }}
                                </span>
                            </div>
                            <textarea
                                id="agenda"
                                v-model="form.agenda"
                                rows="3"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :placeholder="t('editor.agendaPlaceholder')"
                            />
                        </div>
                    </section>

                    <section
                        class="space-y-2"
                        :class="contentWide ? 'fixed inset-0 z-[70] overflow-y-auto bg-background p-4 md:p-8' : ''"
                        @focusin="setActiveSection('content')"
                    >
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <Label>{{ t('editor.content') }}</Label>
                                <span v-if="sectionEditors('content').length" class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-medium text-success-strong">
                                    <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                                    {{ t('presence.sectionEditing', { name: sectionEditorsLabel('content') }) }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <p class="text-xs text-muted-foreground">{{ t('editor.autosaveHint') }}</p>
                                <Button
                                    v-if="form.editor_mode === 'sheet'"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :aria-pressed="contentWide"
                                    :aria-label="contentWide ? 'Tutup tampilan lebar' : 'Tampilkan lebih lebar'"
                                    @click="toggleContentWide"
                                >
                                    <Minimize2 v-if="contentWide" class="size-4" aria-hidden="true" />
                                    <Maximize2 v-else class="size-4" aria-hidden="true" />
                                    <span>{{ contentWide ? 'Tutup' : 'Lebar penuh' }}</span>
                                </Button>
                            </div>
                        </div>
                        <template v-if="!isEncrypted || decryptedContent">
                            <MinutesCanvas
                                v-if="props.meeting.document_type === 'meeting'"
                                v-model:content="form.content"
                                v-model:mode="form.editor_mode"
                                v-model:nomor="nomorModel"
                                :title="form.title"
                                :agenda="form.agenda"
                                :scheduled-at="props.meeting.scheduled_at"
                                :participants="participants"
                                :creator-name="form.notetaker_name || props.creatorName"
                                :approver-name="form.approver_name.trim() || props.approverName"
                                :signatures="props.signatures"
                                :users="props.users"
                                :divisions="props.divisions"
                                :topics="props.topics"
                                :collab-url="collabUrl"
                                :collab-document="props.collab?.document ?? `meeting-${props.meeting.id}`"
                                :collab-token="props.collab?.token ?? null"
                                :collab-user="props.collab?.user ?? user.name"
                                :wide="form.editor_mode === 'sheet'"
                            />
                            <MeetingEditor
                                v-else
                                v-model="form.content"
                                :users="props.users"
                                :divisions="props.divisions"
                                :topics="props.topics"
                                :collab-url="collabUrl"
                                :collab-document="props.collab?.document ?? `meeting-${props.meeting.id}`"
                                :collab-token="props.collab?.token ?? null"
                                :collab-user="props.collab?.user ?? user.name"
                            />
                        </template>
                        <div v-else class="rounded-lg border border-border bg-card p-6 text-center">
                            <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <LockKeyhole class="size-5" aria-hidden="true" />
                            </span>
                            <p class="mt-3 text-sm font-semibold">{{ t('encryption.lockedTitle') }}</p>
                            <p class="mx-auto mt-1 max-w-md text-sm leading-6 text-muted-foreground">{{ t('encryption.lockedBody') }}</p>
                            <p v-if="unlockError" role="alert" class="mt-2 text-xs font-medium text-destructive">{{ unlockError }}</p>
                            <Button type="button" data-testid="e2e-unlock-open" class="mt-4" @click="openUnlock">{{ t('encryption.unlock') }}</Button>
                        </div>
                    </section>
                </div>

                <aside
                    class="min-w-0 space-y-6"
                    :class="
                        form.editor_mode === 'sheet'
                            ? 'min-[1800px]:grid min-[1800px]:grid-cols-3 min-[1800px]:items-start min-[1800px]:gap-4 min-[1800px]:space-y-0'
                            : ''
                    "
                >
                    <section v-if="isEncrypted && props.can.changeEncryptionPassword" class="rounded-lg border border-border bg-card p-5">
                        <h2 class="flex items-center gap-2 text-sm font-semibold">
                            <KeyRound class="size-4 text-muted-foreground" />
                            {{ t('encryption.changeTitle') }}
                        </h2>
                        <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('encryption.noRecovery') }}</p>
                        <Button
                            type="button"
                            data-testid="e2e-change-password"
                            variant="outline"
                            size="sm"
                            class="mt-3"
                            @click="passwordChangeOpen = true"
                        >
                            {{ t('encryption.change') }}
                        </Button>
                    </section>

                    <section v-if="!isEncrypted" class="rounded-lg border border-border bg-card p-5">
                        <h2 class="flex items-center gap-2 text-sm font-semibold">
                            <Wifi class="size-4 text-muted-foreground" />
                            {{ t('editor.collaboration') }}
                        </h2>
                        <div class="mt-3 flex items-start gap-3">
                            <span
                                class="mt-1.5 size-2 shrink-0 rounded-full"
                                :class="collabActive ? 'bg-success' : 'bg-muted-foreground/50'"
                                aria-hidden="true"
                            ></span>
                            <div class="min-w-0">
                                <p class="text-sm font-medium">
                                    {{ collabActive ? t('editor.collabActive') : t('editor.collabInactive') }}
                                </p>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">
                                    {{ collabActive ? t('editor.collabActiveBody') : t('editor.collabInactiveBody') }}
                                </p>
                            </div>
                        </div>
                        <div v-if="activePresences.length" class="mt-3 space-y-1.5 border-t border-border/60 pt-3">
                            <div v-for="presence in activePresences" :key="presence.user_id" class="flex items-center gap-2 text-xs">
                                <span class="relative flex size-6 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-secondary-foreground">
                                    {{ presence.initials }}
                                    <span
                                        class="absolute -bottom-0.5 -right-0.5 size-2 rounded-full border border-card"
                                        :class="presence.status === 'editing' ? 'bg-success' : 'bg-info'"
                                        aria-hidden="true"
                                    ></span>
                                </span>
                                <span class="truncate font-medium">{{ presence.is_self ? t('presence.you') : presence.name }}</span>
                                <span class="truncate text-muted-foreground">
                                    {{ presence.status === 'editing' ? t('presence.editing') : t('presence.viewing') }}
                                    <template v-if="presence.status === 'editing' && (presence.section || presence.context?.label)">
                                        · {{ presence.context?.label ?? sectionLabel(presence.section) }}
                                    </template>
                                </span>
                            </div>
                        </div>
                    </section>

                    <section v-if="!isEncrypted" class="rounded-lg border border-border bg-card p-5">
                        <h2 class="text-sm font-semibold">{{ t('editor.activeTags') }}</h2>
                        <p class="mt-1 text-xs text-muted-foreground">{{ t('editor.tagsHint') }}</p>
                        <div v-if="props.meeting.tags.length" class="mt-3 flex flex-wrap gap-1.5">
                            <TagChip
                                v-for="tag in props.meeting.tags"
                                :key="tag.id"
                                :kind="tag.type"
                                :label="tag.target_name ?? t('editor.untitled')"
                                :href="tagHref(tag)"
                            />
                        </div>
                        <p v-else class="mt-3 text-sm text-muted-foreground">{{ t('editor.noTags') }}</p>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="flex items-center gap-2 text-sm font-semibold">
                                <Users class="size-4 text-muted-foreground" />
                                {{ t('editor.participants') }}
                            </h2>
                            <span class="text-xs text-muted-foreground">{{ participants.length }}</span>
                        </div>
                        <div v-if="participants.length" class="mt-3 space-y-3">
                            <AvatarGroup :people="participants" :max="6" />
                            <ul class="space-y-2">
                                <li v-for="participant in participants" :key="participant.id" class="flex items-center gap-2 text-sm">
                                    <span
                                        class="flex size-7 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                    >
                                        {{ initials(participant.name) }}
                                    </span>
                                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span class="flex min-w-0 items-center gap-1.5">
                                            <span class="truncate">{{ participant.name }}</span>
                                            <RoleBadge :job-title="participant.jobTitle" :role="participant.role" />
                                        </span>
                                        <span
                                            v-if="participant.source === 'division_mention'"
                                            class="inline-flex w-fit items-center rounded-full bg-division-soft px-1.5 py-0.5 text-[10px] font-medium text-division"
                                        >
                                            {{ t('editor.memberAuto') }}
                                        </span>
                                    </span>
                                    <button
                                        v-if="participant.userId"
                                        type="button"
                                        class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-destructive-soft hover:text-destructive-strong focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                                        :disabled="memberBusy"
                                        :aria-label="t('editor.removeMember', { name: participant.name })"
                                        @click="removeMember(participant.userId)"
                                    >
                                        <X class="size-3.5" aria-hidden="true" />
                                    </button>
                                </li>
                            </ul>
                        </div>
                        <p v-else class="mt-3 text-sm text-muted-foreground">{{ t('editor.noParticipants') }}</p>

                        <div class="mt-4 space-y-2 border-t border-border/60 pt-4">
                            <div class="relative">
                                <label for="edit-member-search" class="sr-only">{{ t('editor.searchMember') }}</label>
                                <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                                <Input
                                    id="edit-member-search"
                                    v-model="memberQuery"
                                    class="pl-9"
                                    :placeholder="t('editor.searchMemberPlaceholder')"
                                    autocomplete="off"
                                />
                            </div>
                            <div v-if="memberQuery.trim() !== ''" class="space-y-1 rounded-lg border border-border/70 bg-muted/10 p-1.5">
                                <button
                                    v-for="user in addableUsers"
                                    :key="user.id"
                                    type="button"
                                    class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                                    :disabled="memberBusy"
                                    @click="addMember(user.id)"
                                >
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-secondary text-[10px] font-semibold text-secondary-foreground">
                                        {{ initials(user.name) }}
                                    </span>
                                    <span class="min-w-0 flex-1 truncate">{{ user.name }}</span>
                                    <Plus class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                </button>
                                <p v-if="addableUsers.length === 0" class="px-2 py-2 text-center text-xs text-muted-foreground">
                                    {{ t('editor.noMemberMatch') }}
                                </p>
                            </div>
                        </div>
                    </section>
                </aside>
            </div>
        </form>

        <E2eUnlockDialog
            v-if="props.encryption && wrapper"
            :open="unlockOpen"
            :meeting-id="props.meeting.id"
            :encryption="props.encryption"
            :wrapper="wrapper"
            @update:open="unlockOpen = $event"
            @unlocked="handleUnlocked"
        />

        <E2ePasswordChangeDialog
            v-if="props.encryption"
            :open="passwordChangeOpen"
            :meeting-id="props.meeting.id"
            :encryption="props.encryption"
            @update:open="passwordChangeOpen = $event"
        />

        <Dialog :open="conflictOpen" @update:open="(open) => !open && !conflictCopyBusy && (conflictOpen = false)">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ t('presence.conflictTitle') }}</DialogTitle>
                    <DialogDescription>{{ t('presence.conflictDescription') }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-3">
                    <p v-if="conflictData?.editor?.name" class="rounded-md border border-border/70 bg-muted/30 px-3 py-2 text-xs text-muted-foreground">
                        {{ t('presence.conflictEditor', { name: conflictData.editor.name }) }}
                    </p>
                    <p v-if="conflictData?.message" class="rounded-md border border-warning/30 bg-warning/10 px-3 py-2 text-xs leading-5 text-warning-strong">
                        {{ conflictData.message }}
                    </p>

                    <div class="rounded-lg border border-border/70 bg-card p-3">
                        <p class="text-sm font-medium">{{ t('presence.conflictCopy') }}</p>
                        <p class="mt-1 text-xs leading-5 text-muted-foreground">
                            {{ isEncrypted ? t('presence.conflictCopyEncrypted') : t('presence.conflictCopyHint') }}
                        </p>
                    </div>
                    <p v-if="conflictError" role="alert" class="text-xs font-medium text-destructive-strong">{{ conflictError }}</p>
                </div>

                <DialogFooter class="flex-col gap-2 sm:flex-row">
                    <Button type="button" variant="outline" :disabled="conflictCopyBusy" @click="conflictOpen = false">
                        {{ t('presence.conflictClose') }}
                    </Button>
                    <Button type="button" variant="outline" :disabled="conflictCopyBusy" @click="reloadLatestVersion">
                        {{ t('presence.conflictReload') }}
                    </Button>
                    <Button v-if="!isEncrypted" type="button" :loading="conflictCopyBusy" @click="saveConflictCopy">
                        {{ t('presence.conflictCopy') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
