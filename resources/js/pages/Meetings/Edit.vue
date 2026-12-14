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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { decryptContent, encryptContent, isCryptoAvailable, isE2eWrapper, notifyEncryptionUnlocked } from '@/lib/e2e';
import { clearDek, getDek } from '@/lib/e2e-key-store';
import { actionPriorityLabels, attendanceLabels, confidentialityLabels } from '@/lib/labels';
import { sanitizeE2eContent } from '@/lib/tiptap';
import {
    type BreadcrumbItem,
    type Division,
    type E2eKeyMaterial,
    type E2eWrapper,
    type Meeting,
    type MeetingSignatures,
    type Participant,
    type SharedData,
    type Tag,
} from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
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
    Settings2,
    UserRound,
    Users,
    Wifi,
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
    users: { id: number; name: string; job_title?: string | null; role?: string }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    collab?: { url: string; document: string; token: string; user: string } | null;
    creatorName: string;
    approverName: string;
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
    agenda: string;
    notetaker_name: string;
    confidentiality: string;
    priority: string;
    content: JSONContent;
}

const form = useForm<EditForm>({
    title: props.meeting.title,
    nomor_notulensi: props.meeting.nomor_notulensi ?? '',
    editor_mode: (props.meeting.editor_mode ?? 'docs') as 'docs' | 'sheet',
    agenda: props.meeting.agenda ?? '',
    notetaker_name: props.meeting.notetaker_name ?? props.creatorName,
    confidentiality: props.meeting.confidentiality,
    priority: props.meeting.priority ?? 'medium',
    content: (props.meeting.content ?? { type: 'doc', content: [{ type: 'paragraph' }] }) as JSONContent,
});

const autosaveState = ref<'idle' | 'saving' | 'saved' | 'error' | 'offline'>('idle');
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
        name: participant.user?.name ?? participant.name ?? participant.email ?? 'Tanpa nama',
        attendance: participant.attendance,
        email: participant.user?.email ?? participant.email ?? null,
        jobTitle: participant.user?.job_title ?? null,
        role: participant.user?.role ?? null,
    })),
);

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
    () => [form.title, form.nomor_notulensi, form.editor_mode, form.agenda, form.notetaker_name, form.confidentiality, form.priority, form.content],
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
                agenda: form.agenda,
                notetaker_name: form.notetaker_name,
                confidentiality: form.confidentiality,
                priority: form.priority,
                content: payloadContent,
            }),
        });

        if (!response.ok) {
            throw new Error(await response.text());
        }

        const data = await response.json();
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
        onError: () => form.transform((data) => data),
        onFinish: () => {
            encrypting.value = false;
        },
    });
}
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
                    <Collapsible v-model:open="settingsOpen" class="rounded-lg border border-border bg-card">
                        <CollapsibleTrigger
                            type="button"
                            class="flex w-full items-start justify-between gap-3 rounded-lg p-5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 md:p-6"
                            :title="t('editor.settingsToggle')"
                        >
                            <div class="min-w-0">
                                <h2 class="flex items-center gap-2 text-sm font-semibold">
                                    <Settings2 class="size-4 text-muted-foreground" aria-hidden="true" />
                                    {{ t('editor.settings') }}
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
                                <div v-if="props.meeting.document_type === 'meeting'" class="space-y-1.5 sm:col-span-2 xl:col-span-1">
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
                        <div class="space-y-1.5">
                            <Label for="title">{{ t('editor.titleField') }}</Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-11 text-base font-semibold"
                                :aria-invalid="Boolean(form.errors.title)"
                                aria-describedby="edit-title-error"
                            />
                            <p v-if="form.errors.title" id="edit-title-error" class="text-xs font-medium text-destructive">{{ form.errors.title }}</p>
                        </div>

                        <div class="mt-4 space-y-1.5">
                            <Label for="agenda">{{ t('editor.agenda') }}</Label>
                            <textarea
                                id="agenda"
                                v-model="form.agenda"
                                rows="3"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :placeholder="t('editor.agendaPlaceholder')"
                            />
                        </div>
                    </section>

                    <section class="space-y-2" :class="contentWide ? 'fixed inset-0 z-[70] overflow-y-auto bg-background p-4 md:p-8' : ''">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>{{ t('editor.content') }}</Label>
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
                                v-model:nomor="form.nomor_notulensi"
                                :title="form.title"
                                :agenda="form.agenda"
                                :scheduled-at="props.meeting.scheduled_at"
                                :participants="participants"
                                :creator-name="form.notetaker_name || props.creatorName"
                                :approver-name="props.approverName"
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
                            <div>
                                <p class="text-sm font-medium">
                                    {{ collabActive ? t('editor.collabActive') : t('editor.collabInactive') }}
                                </p>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">
                                    {{ collabActive ? t('editor.collabActiveBody') : t('editor.collabInactiveBody') }}
                                </p>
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
                                    <span class="flex min-w-0 flex-1 items-center gap-1.5">
                                        <span class="truncate">{{ participant.name }}</span>
                                        <RoleBadge :job-title="participant.jobTitle" :role="participant.role" />
                                    </span>
                                    <span class="shrink-0 text-xs text-muted-foreground">{{ attendanceLabels[participant.attendance] }}</span>
                                </li>
                            </ul>
                        </div>
                        <p v-else class="mt-3 text-sm text-muted-foreground">{{ t('editor.noParticipants') }}</p>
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
    </AppLayout>
</template>
