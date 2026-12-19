<script setup lang="ts">
import E2eCreateFields from '@/components/E2eCreateFields.vue';
import MinutesCanvas from '@/components/minutes/MinutesCanvas.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import { createEncryption, encryptContent, isCryptoAvailable } from '@/lib/e2e';
import { clearPendingDek, setDek, setPendingDek } from '@/lib/e2e-key-store';
import { actionPriorityLabels, attendanceLabels, confidentialityLabels, documentTypeClasses, documentTypeLabels, formatDateTime, meetingTypeLabels } from '@/lib/labels';
import { sanitizeE2eContent } from '@/lib/tiptap';
import { type BreadcrumbItem, type Division, type E2eDraft, type Location, type SharedData, type User } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { CalendarDays, ChevronDown, FileText, Link2, MapPin, PanelRightClose, PanelRightOpen, Search, ShieldCheck, Sparkles, UserRound, Users, X } from 'lucide-vue-next';
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const MeetingEditor = defineAsyncComponent(() => import('@/components/MeetingEditor.vue'));

const { t } = useI18n();
const page = usePage<SharedData>();

interface Template {
    id: number;
    name: string;
    document_type: string;
    meeting_type: string;
    description: string | null;
    sections: string[] | null;
    content: JSONContent | null;
    division_ids?: number[];
    divisions?: { id: number; name: string }[];
}

interface SuggestedTemplate extends Template {
    score: number;
    reasons: string[];
}

const props = defineProps<{
    templates: Template[];
    divisions: Division[];
    locations: Location[];
    users: (Pick<User, 'id' | 'name' | 'email'> & { division_id: number | null; job_title?: string | null; role?: string })[];
    topics: { id: number; name: string }[];
    defaultContent: JSONContent;
    documentTypes: { value: string; label: string; description: string }[];
    creatorName: string;
    approverName: string;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.documents'), href: '/notulen' },
    { title: t('meetings.create.breadcrumb'), href: '/notulen/buat' },
]);

const now = new Date();
const localNow = new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

interface CreateForm {
    title: string;
    nomor_notulensi: string;
    editor_mode: 'docs' | 'sheet';
    meeting_type: string;
    meeting_template_id: string;
    division_id: string;
    location_id: string;
    notetaker_name: string;
    scheduled_at: string;
    location: string;
    meeting_link: string;
    agenda: string;
    confidentiality: string;
    priority: string;
    participant_ids: number[];
    participant_attendance: Record<string, string>;
    content: JSONContent;
}

const form = useForm<CreateForm>({
    title: '',
    nomor_notulensi: '',
    editor_mode: 'sheet',
    meeting_type: 'division',
    meeting_template_id: '',
    division_id: '',
    location_id: '',
    notetaker_name: props.creatorName,
    scheduled_at: localNow,
    location: '',
    meeting_link: '',
    agenda: '',
    confidentiality: 'division',
    priority: 'medium',
    participant_ids: [],
    participant_attendance: {},
    content: props.defaultContent as JSONContent,
});

const e2e = ref<E2eDraft>({ enabled: false, password: '', confirm: '' });
const e2eError = ref('');
const encrypting = ref(false);
const cryptoAvailable = isCryptoAvailable();

const selectedTemplate = computed(() => props.templates.find((template) => String(template.id) === String(form.meeting_template_id)));

const templateSuggestions = ref<SuggestedTemplate[]>([]);
const suggestionQuery = ref('');
const suggestionLoading = ref(false);
const suggestionError = ref('');
const suggestionsDismissed = ref(false);
const templateSelectNonce = ref(0);
const pendingTemplateChange = ref<{ id: string; template: Template | SuggestedTemplate | null } | null>(null);
let suggestionTimer: ReturnType<typeof setTimeout> | null = null;
let suggestionRequestId = 0;

async function fetchTemplateSuggestions(manual = false): Promise<void> {
    if (suggestionsDismissed.value || selectedTemplate.value) {
        return;
    }

    const requestId = ++suggestionRequestId;
    suggestionLoading.value = true;
    suggestionError.value = '';

    try {
        const params = new URLSearchParams();

        if (form.title.trim() !== '') {
            params.set('title', form.title.trim());
        }

        if (form.meeting_type) {
            params.set('meeting_type', form.meeting_type);
        }

        if (form.division_id) {
            params.set('division_id', form.division_id);
        }

        if (manual && suggestionQuery.value.trim() !== '') {
            params.set('q', suggestionQuery.value.trim());
        }

        const response = await fetch(`${route('meetings.templates.suggest')}?${params.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            throw new Error('request failed');
        }

        const data = (await response.json()) as { templates?: SuggestedTemplate[] };

        if (requestId === suggestionRequestId) {
            templateSuggestions.value = data.templates ?? [];
        }
    } catch {
        if (requestId === suggestionRequestId) {
            suggestionError.value = t('meetings.create.suggestError');
            templateSuggestions.value = [];
        }
    } finally {
        if (requestId === suggestionRequestId) {
            suggestionLoading.value = false;
        }
    }
}

function scheduleSuggestionFetch(delay = 350): void {
    if (suggestionsDismissed.value || selectedTemplate.value) {
        return;
    }

    if (suggestionTimer) {
        clearTimeout(suggestionTimer);
    }

    suggestionTimer = setTimeout(() => void fetchTemplateSuggestions(suggestionQuery.value.trim() !== ''), delay);
}

function dismissSuggestions(): void {
    suggestionsDismissed.value = true;
    templateSuggestions.value = [];

    if (suggestionTimer) {
        clearTimeout(suggestionTimer);
    }
}

function applyTemplateSelection(template: Template | SuggestedTemplate | null, templateId: string): void {
    form.meeting_template_id = templateId;
    form.content = (template?.content ?? props.defaultContent) as JSONContent;

    if (template?.meeting_type) {
        form.meeting_type = template.meeting_type;
    }

    if (template) {
        dismissSuggestions();
    }
}

function hasCustomizedContent(): boolean {
    const baseline = (selectedTemplate.value?.content ?? props.defaultContent) as JSONContent;

    return JSON.stringify(form.content) !== JSON.stringify(baseline);
}

function requestTemplateChange(template: Template | SuggestedTemplate | null, templateId: string): void {
    if (templateId === form.meeting_template_id) {
        return;
    }

    if (hasCustomizedContent()) {
        pendingTemplateChange.value = { id: templateId, template };

        return;
    }

    applyTemplateSelection(template, templateId);
}

function onTemplateSelect(value: string | number): void {
    const templateId = String(value);
    const template = props.templates.find((item) => String(item.id) === templateId) ?? null;

    requestTemplateChange(template, templateId);
}

function cancelTemplateChange(): void {
    pendingTemplateChange.value = null;
    templateSelectNonce.value += 1;
}

function confirmTemplateChange(): void {
    const pending = pendingTemplateChange.value;

    if (!pending) {
        return;
    }

    pendingTemplateChange.value = null;
    applyTemplateSelection(pending.template, pending.id);
}

function useSuggestedTemplate(template: SuggestedTemplate): void {
    requestTemplateChange(template, String(template.id));
}

const templateChangeTargetName = computed(() => {
    const pending = pendingTemplateChange.value;

    if (!pending) {
        return '';
    }

    return pending.template?.name ?? t('meetings.create.noTemplate');
});

function suggestionReasonLabel(reason: string): string {
    const key = `meetings.create.suggestReasons.${reason}`;
    const translated = t(key);

    return translated === key ? reason : translated;
}

const participantCount = computed(() => form.participant_ids.length);
const isMeetingDocument = computed(() => !selectedTemplate.value || selectedTemplate.value.document_type === 'meeting');

function storedPanelState(key: string): boolean {
    if (typeof window === 'undefined') {
        return true;
    }

    return window.localStorage.getItem(key) !== 'closed';
}

const panelOpen = ref(storedPanelState('meeting-create:panel'));
const detailsOpen = ref(storedPanelState('meeting-create:details'));
const attendanceOpen = ref(storedPanelState('meeting-create:attendance'));

watch(panelOpen, (open) => window.localStorage.setItem('meeting-create:panel', open ? 'open' : 'closed'));
watch(detailsOpen, (open) => window.localStorage.setItem('meeting-create:details', open ? 'open' : 'closed'));
watch(attendanceOpen, (open) => window.localStorage.setItem('meeting-create:attendance', open ? 'open' : 'closed'));

watch(
    () => [
        form.errors.scheduled_at,
        form.errors.division_id,
        form.errors.location_id,
        form.errors.notetaker_name,
        form.errors.location,
        form.errors.meeting_link,
        form.errors.confidentiality,
        form.errors.priority,
    ],
    (errors) => {
        if (errors.some(Boolean)) {
            panelOpen.value = true;
            detailsOpen.value = true;
        }
    },
);

watch(
    () => form.errors.participant_ids,
    (error) => {
        if (error) {
            panelOpen.value = true;
            attendanceOpen.value = true;
        }
    },
);

function togglePanel() {
    panelOpen.value = !panelOpen.value;
}

function openPanelSection(section: 'details' | 'attendance') {
    panelOpen.value = true;

    if (section === 'details') {
        detailsOpen.value = true;
    } else {
        attendanceOpen.value = true;
    }
}

const groupedTemplates = computed(() => {
    const groups: Record<string, Template[]> = {};

    for (const template of props.templates) {
        groups[template.document_type] ??= [];
        groups[template.document_type].push(template);
    }

    return Object.entries(groups).map(([value, templates]) => ({
        value,
        label: documentTypeLabels[value] ?? value,
        templates,
    }));
});

const divisionUsers = computed(() => {
    if (!form.division_id) {
        return props.users;
    }

    return props.users.filter((user) => user.division_id === Number(form.division_id));
});

const selectedDivision = computed(() => props.divisions.find((division) => String(division.id) === String(form.division_id)));

const participantQuery = ref('');
const filteredUsers = computed(() => {
    const query = participantQuery.value.trim().toLowerCase();

    if (!query) {
        return divisionUsers.value;
    }

    return divisionUsers.value.filter((user) => user.name.toLowerCase().includes(query) || user.email.toLowerCase().includes(query));
});

const selectedParticipants = computed(() =>
    props.users
        .filter((user) => form.participant_ids.includes(user.id))
        .map((user) => ({
            id: user.id,
            name: user.name,
            email: user.email,
            job_title: user.job_title ?? null,
            role: user.role ?? null,
            attendance: form.participant_attendance[user.id] ?? 'invited',
        })),
);

const presentCount = computed(() => selectedParticipants.value.filter((participant) => participant.attendance === 'present').length);

const detailsSummary = computed(() => {
    const parts: string[] = [];

    if (form.scheduled_at) {
        parts.push(formatDateTime(form.scheduled_at));
    }

    if (selectedDivision.value) {
        parts.push(`${selectedDivision.value.name}${selectedDivision.value.branch ? ` · ${selectedDivision.value.branch.name}` : ''}`);
    }

    parts.push(actionPriorityLabels[form.priority] ?? form.priority);

    return parts.join(' · ');
});

const attendanceSummary = computed(() => `${participantCount.value} peserta · ${presentCount.value} hadir`);

function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function attendanceFor(id: number): string {
    return form.participant_attendance[id] ?? 'invited';
}

function setAttendance(id: number, value: string) {
    form.participant_attendance = { ...form.participant_attendance, [id]: value };
}

function toggleParticipant(id: number, checked: boolean) {
    if (checked) {
        if (!form.participant_ids.includes(id)) {
            form.participant_ids = [...form.participant_ids, id];
        }

        form.participant_attendance = { ...form.participant_attendance, [id]: attendanceFor(id) };

        return;
    }

    removeParticipant(id);
}

function removeParticipant(id: number) {
    form.participant_ids = form.participant_ids.filter((participantId) => participantId !== id);
    const rest = { ...form.participant_attendance };
    delete rest[id];
    form.participant_attendance = rest;
}

function selectAllParticipants() {
    form.participant_ids = divisionUsers.value.map((user) => user.id);

    const attendance = { ...form.participant_attendance };

    for (const id of form.participant_ids) {
        attendance[id] ??= 'invited';
    }

    form.participant_attendance = attendance;
}

function clearParticipants() {
    form.participant_ids = [];
    form.participant_attendance = {};
}

async function submit() {
    e2eError.value = '';

    if (form.processing || encrypting.value) {
        return;
    }

    if (!e2e.value.enabled) {
        form.post(route('meetings.store'));

        return;
    }

    if (!cryptoAvailable) {
        e2eError.value = t('encryption.browserUnsupported');

        return;
    }

    if (e2e.value.password.length < 12) {
        e2eError.value = t('encryption.passwordMin');

        return;
    }

    if (e2e.value.password !== e2e.value.confirm) {
        e2eError.value = t('encryption.passwordMismatch');

        return;
    }

    encrypting.value = true;

    try {
        const { dek, material } = await createEncryption(e2e.value.password);
        const wrapper = await encryptContent(dek, sanitizeE2eContent(form.content));

        setPendingDek(page.props.auth.user.id, wrapper.ciphertext, dek);

        form.transform((data) => ({ ...data, content: wrapper, e2e: material }) as Record<string, unknown>);

        form.post(route('meetings.store'), {
            onSuccess: (responsePage) => {
                const meetingId = Number((responsePage.props as { meeting?: { id?: number } }).meeting?.id);

                clearPendingDek(page.props.auth.user.id, wrapper.ciphertext);

                if (meetingId) {
                    setDek(page.props.auth.user.id, meetingId, dek);
                }
            },
            onError: () => {
                clearPendingDek(page.props.auth.user.id, wrapper.ciphertext);
                form.transform((data) => data);
            },
            onFinish: () => {
                encrypting.value = false;
            },
        });
    } catch {
        encrypting.value = false;
        e2eError.value = t('encryption.browserUnsupported');
    }
}

watch(
    () => form.division_id,
    () => {
        form.participant_ids = form.division_id ? divisionUsers.value.map((user) => user.id) : [];
        form.participant_attendance = Object.fromEntries(form.participant_ids.map((id) => [id, 'invited']));
        participantQuery.value = '';
    },
);

watch(
    () => [form.title, form.meeting_type, form.division_id, form.meeting_template_id],
    () => {
        if (!form.meeting_template_id) {
            suggestionsDismissed.value = false;
        }

        if (!selectedTemplate.value) {
            scheduleSuggestionFetch();
        }
    },
);

watch(
    () => suggestionQuery.value,
    () => {
        scheduleSuggestionFetch(300);
    },
);

onMounted(() => {
    scheduleSuggestionFetch(150);
});

onBeforeUnmount(() => {
    if (suggestionTimer) {
        clearTimeout(suggestionTimer);
    }
});
</script>

<template>
    <Head :title="t('meetings.create.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form
            :class="['mx-auto flex w-full flex-col gap-6 px-4 py-6 md:px-8 md:py-8', panelOpen ? 'max-w-[1800px]' : 'max-w-none']"
            @submit.prevent="submit"
        >
            <PageHeader :title="t('meetings.create.title')" :description="t('meetings.create.description')">
                <template #actions>
                    <div class="flex w-full items-center gap-2 sm:w-auto sm:justify-end">
                        <Button variant="outline" as-child class="flex-1 sm:flex-none">
                            <Link :href="route('meetings.index')">{{ t('meetings.create.cancel') }}</Link>
                        </Button>
                        <Button type="submit" :loading="form.processing || encrypting" class="flex-1 sm:flex-none">{{ t('meetings.create.saveDraft') }}</Button>
                        <span class="hidden h-6 w-px bg-border sm:block" aria-hidden="true" />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="shrink-0"
                            :aria-pressed="panelOpen"
                            :title="panelOpen ? t('meetings.create.hidePanel') : t('meetings.create.showPanel')"
                            :aria-label="panelOpen ? t('meetings.create.hidePanel') : t('meetings.create.showPanel')"
                            @click="togglePanel"
                        >
                            <PanelRightClose v-if="panelOpen" class="size-4" aria-hidden="true" />
                            <PanelRightOpen v-else class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <div :class="['grid gap-6', panelOpen ? 'xl:grid-cols-[minmax(0,1fr)_400px]' : 'xl:grid-cols-[minmax(0,1fr)_56px]']">
                <div class="min-w-0 space-y-6">
                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5">
                            <Label for="title">{{ t('meetings.create.titleLabel') }}</Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-11 text-base"
                                :placeholder="t('meetings.create.titlePlaceholder')"
                                :aria-invalid="Boolean(form.errors.title)"
                                aria-describedby="title-hint title-error"
                            />
                            <p id="title-hint" class="text-xs text-muted-foreground">{{ t('meetings.create.titleHint') }}</p>
                            <p v-if="form.errors.title" id="title-error" class="text-xs font-medium text-destructive">{{ form.errors.title }}</p>
                        </div>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <div v-if="isMeetingDocument" class="space-y-1.5">
                                <Label for="meeting_type">{{ t('meetings.create.meetingType') }}</Label>
                                <Select id="meeting_type" v-model="form.meeting_type">
                                    <option v-for="(label, value) in meetingTypeLabels" :key="value" :value="value">{{ label }}</option>
                                </Select>
                            </div>
                            <div v-else class="space-y-1.5">
                                <Label>{{ t('meetings.create.documentType') }}</Label>
                                <div class="flex h-10 items-center rounded-md border border-border bg-muted/40 px-3 text-sm text-muted-foreground">
                                    {{ documentTypeLabels[selectedTemplate?.document_type ?? 'other'] }}
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="template">{{ t('meetings.create.template') }}</Label>
                                <Select
                                    id="template"
                                    :key="`template-${form.meeting_template_id}-${templateSelectNonce}`"
                                    :model-value="form.meeting_template_id"
                                    @update:model-value="onTemplateSelect"
                                >
                                    <option value="">{{ t('meetings.create.noTemplate') }}</option>
                                    <optgroup v-for="group in groupedTemplates" :key="group.value" :label="group.label">
                                        <option v-for="template in group.templates" :key="template.id" :value="String(template.id)">
                                            {{ template.name }}
                                        </option>
                                    </optgroup>
                                </Select>
                            </div>
                        </div>

                        <div v-if="selectedTemplate" class="mt-5 flex gap-3 rounded-md border border-border bg-muted/30 p-4">
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-md bg-card text-muted-foreground ring-1 ring-border"
                            >
                                <FileText class="size-5" />
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-[11px] font-semibold"
                                        :class="documentTypeClasses[selectedTemplate.document_type]"
                                    >
                                        {{ documentTypeLabels[selectedTemplate.document_type] ?? selectedTemplate.document_type }}
                                    </span>
                                    <p class="text-sm font-semibold">{{ selectedTemplate.name }}</p>
                                </div>
                                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                                    {{ selectedTemplate.description ?? t('meetings.create.templateReady') }}
                                </p>
                                <div v-if="selectedTemplate.sections?.length" class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="section in selectedTemplate.sections"
                                        :key="section"
                                        class="rounded-full bg-card px-2.5 py-1 text-[11px] text-muted-foreground ring-1 ring-border"
                                    >
                                        {{ section }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="!selectedTemplate && !suggestionsDismissed"
                            class="mt-5 rounded-xl border border-primary/20 bg-accent/40 p-4"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-card text-primary ring-1 ring-border">
                                        <Sparkles class="size-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p class="text-sm font-semibold">{{ t('meetings.create.suggestTitle') }}</p>
                                        <p class="mt-0.5 text-xs leading-5 text-muted-foreground">{{ t('meetings.create.suggestHint') }}</p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-card hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    :aria-label="t('meetings.create.suggestDismiss')"
                                    @click="dismissSuggestions"
                                >
                                    <X class="size-4" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="relative mt-3">
                                <label for="template-suggestion-search" class="sr-only">{{ t('meetings.create.suggestSearch') }}</label>
                                <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                                <Input
                                    id="template-suggestion-search"
                                    v-model="suggestionQuery"
                                    class="bg-card pl-9"
                                    :placeholder="t('meetings.create.suggestSearchPlaceholder')"
                                    autocomplete="off"
                                />
                            </div>

                            <p v-if="suggestionLoading" class="mt-3 text-xs text-muted-foreground">{{ t('meetings.create.suggestLoading') }}</p>
                            <p v-else-if="suggestionError" class="mt-3 text-xs font-medium text-destructive-strong">{{ suggestionError }}</p>
                            <p v-else-if="templateSuggestions.length === 0" class="mt-3 text-xs text-muted-foreground">{{ t('meetings.create.suggestEmpty') }}</p>
                            <div v-else class="mt-3 grid gap-2 sm:grid-cols-2">
                                <article
                                    v-for="template in templateSuggestions"
                                    :key="template.id"
                                    class="flex flex-col gap-2 rounded-lg border border-border/70 bg-card p-3"
                                >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="truncate text-sm font-semibold">{{ template.name }}</p>
                                            <span
                                                class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                :class="documentTypeClasses[template.document_type]"
                                            >
                                                {{ documentTypeLabels[template.document_type] ?? template.document_type }}
                                            </span>
                                        </div>
                                        <p class="mt-1 line-clamp-2 text-xs leading-5 text-muted-foreground">{{ template.description ?? t('meetings.create.templateReady') }}</p>
                                        <div v-if="template.reasons.length" class="mt-2 flex flex-wrap gap-1">
                                            <span
                                                v-for="reason in template.reasons"
                                                :key="reason"
                                                class="rounded-full bg-accent px-2 py-0.5 text-[10px] font-medium text-accent-foreground"
                                            >
                                                {{ suggestionReasonLabel(reason) }}
                                            </span>
                                        </div>
                                    </div>
                                    <Button type="button" size="sm" variant="outline" class="self-start" @click="useSuggestedTemplate(template)">
                                        {{ t('meetings.create.suggestUse') }}
                                    </Button>
                                </article>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                        <div class="space-y-1.5">
                            <Label for="agenda">{{ t('meetings.create.agendaLabel') }}</Label>
                            <textarea
                                id="agenda"
                                v-model="form.agenda"
                                rows="4"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-sm leading-6 text-foreground shadow-sm transition-[border-color,box-shadow] duration-fast ease-ui placeholder:text-muted-foreground hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                :placeholder="t('meetings.create.agendaPlaceholder')"
                            />
                            <p class="text-xs text-muted-foreground">{{ t('meetings.create.agendaHint') }}</p>
                        </div>
                    </section>

                    <section class="space-y-2">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>{{ t('meetings.create.contentLabel') }}</Label>
                            <p class="text-xs text-muted-foreground">{{ t('meetings.create.contentHint') }}</p>
                        </div>
                        <MinutesCanvas
                            v-if="isMeetingDocument"
                            v-model:content="form.content"
                            v-model:mode="form.editor_mode"
                            v-model:nomor="form.nomor_notulensi"
                            :title="form.title"
                            :agenda="form.agenda"
                            :scheduled-at="form.scheduled_at"
                            :participants="selectedParticipants"
                            :creator-name="form.notetaker_name || props.creatorName"
                            :approver-name="props.approverName"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                            :wide="form.editor_mode === 'sheet' || !panelOpen"
                        />
                        <MeetingEditor v-else v-model="form.content" :users="props.users" :divisions="props.divisions" :topics="props.topics" />
                    </section>

                    <E2eCreateFields v-model="e2e" :error="e2eError" />
                </div>

                <aside v-show="panelOpen" class="min-w-0 space-y-6 xl:sticky xl:top-20 xl:self-start">
                    <Collapsible v-model:open="detailsOpen" class="rounded-lg border border-border bg-card">
                        <CollapsibleTrigger type="button" class="flex w-full items-start justify-between gap-3 rounded-lg p-5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold">{{ t('meetings.create.detailsTitle') }}</h2>
                                <p class="mt-1 text-xs text-muted-foreground">{{ detailsOpen ? t('meetings.create.detailsHint') : detailsSummary }}</p>
                            </div>
                            <ChevronDown
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground transition-transform duration-fast"
                                :class="detailsOpen ? 'rotate-180' : ''"
                                aria-hidden="true"
                            />
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <div class="px-5 pb-5">
                                <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="scheduled_at" class="flex items-center gap-2">
                                    <CalendarDays class="size-4 text-muted-foreground" />
                                    {{ isMeetingDocument ? t('meetings.create.scheduleMeeting') : t('meetings.create.scheduleDocument') }}
                                </Label>
                                <Input
                                    id="scheduled_at"
                                    v-model="form.scheduled_at"
                                    type="datetime-local"
                                    :aria-invalid="Boolean(form.errors.scheduled_at)"
                                    :aria-describedby="form.errors.scheduled_at ? 'scheduled-at-error' : undefined"
                                />
                                <p v-if="form.errors.scheduled_at" id="scheduled-at-error" role="alert" class="text-xs font-medium text-destructive">
                                    {{ form.errors.scheduled_at }}
                                </p>
                            </div>

                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="division_id">{{ t('meetings.create.division') }}</Label>
                                <Select id="division_id" v-model="form.division_id">
                                    <option value="">{{ t('meetings.create.noDivision') }}</option>
                                    <option v-for="division in props.divisions" :key="division.id" :value="String(division.id)">
                                        {{ division.name }}{{ division.branch ? ` — ${division.branch.name}` : '' }}
                                    </option>
                                </Select>
                            </div>

                            <div v-if="isMeetingDocument" class="space-y-1.5 sm:col-span-2">
                                <Label for="notetaker_name" class="flex items-center gap-2">
                                    <UserRound class="size-4 text-muted-foreground" />
                                    {{ t('meetings.create.notetaker') }}
                                </Label>
                                <Input
                                    id="notetaker_name"
                                    v-model="form.notetaker_name"
                                    list="notetaker-options"
                                    :placeholder="t('meetings.create.notetakerPlaceholder')"
                                    :aria-invalid="Boolean(form.errors.notetaker_name)"
                                    aria-describedby="notetaker-hint notetaker-error"
                                />
                                <datalist id="notetaker-options">
                                    <option v-for="userOption in props.users" :key="userOption.id" :value="userOption.name" />
                                </datalist>
                                <p id="notetaker-hint" class="text-xs text-muted-foreground">{{ t('meetings.create.notetakerHint') }}</p>
                                <p v-if="form.errors.notetaker_name" id="notetaker-error" role="alert" class="text-xs font-medium text-destructive">
                                    {{ form.errors.notetaker_name }}
                                </p>
                            </div>

                            <template v-if="isMeetingDocument">
                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label for="location_id" class="flex items-center gap-2">
                                        <MapPin class="size-4 text-muted-foreground" />
                                        {{ t('meetings.create.businessLocation') }}
                                    </Label>
                                    <Select id="location_id" v-model="form.location_id">
                                        <option value="">{{ t('meetings.create.noBusinessLocation') }}</option>
                                        <option v-for="location in props.locations" :key="location.id" :value="String(location.id)">
                                            {{ location.name }} — {{ t(`meetings.create.businessLocationTypes.${location.type}`) }}{{ location.branch ? ` (${location.branch.name})` : '' }}
                                        </option>
                                    </Select>
                                    <p class="text-xs text-muted-foreground">{{ t('meetings.create.businessLocationHint') }}</p>
                                    <p v-if="form.errors.location_id" class="text-xs font-medium text-destructive">{{ form.errors.location_id }}</p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="location" class="flex items-center gap-2">
                                        <MapPin class="size-4 text-muted-foreground" />
                                        {{ t('meetings.create.location') }}
                                    </Label>
                                    <Input id="location" v-model="form.location" :placeholder="t('meetings.create.locationPlaceholder')" />
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label for="meeting_link" class="flex items-center gap-2">
                                        <Link2 class="size-4 text-muted-foreground" />
                                        {{ t('meetings.create.meetingLink') }}
                                    </Label>
                                    <Input
                                        id="meeting_link"
                                        v-model="form.meeting_link"
                                        placeholder="https://"
                                        :aria-invalid="Boolean(form.errors.meeting_link)"
                                        :aria-describedby="form.errors.meeting_link ? 'meeting-link-error' : undefined"
                                    />
                                    <p
                                        v-if="form.errors.meeting_link"
                                        id="meeting-link-error"
                                        role="alert"
                                        class="text-xs font-medium text-destructive"
                                    >
                                        {{ form.errors.meeting_link }}
                                    </p>
                                </div>
                            </template>

                            <div class="space-y-1.5">
                                <Label for="confidentiality" class="flex items-center gap-2">
                                    <ShieldCheck class="size-4 text-muted-foreground" />
                                    {{ t('meetings.create.confidentiality') }}
                                </Label>
                                <Select id="confidentiality" v-model="form.confidentiality">
                                    <option v-for="(label, value) in confidentialityLabels" :key="value" :value="value">{{ label }}</option>
                                </Select>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="priority">{{ t('meetings.create.priority') }}</Label>
                                <Select id="priority" v-model="form.priority">
                                    <option v-for="(label, value) in actionPriorityLabels" :key="value" :value="value">{{ label }}</option>
                                </Select>
                                <p class="text-xs text-muted-foreground">{{ t('meetings.create.priorityHint') }}</p>
                            </div>
                                </div>
                            </div>
                        </CollapsibleContent>
                    </Collapsible>

                    <Collapsible v-model:open="attendanceOpen" class="rounded-lg border border-border bg-card">
                        <CollapsibleTrigger type="button" class="flex w-full items-start justify-between gap-3 rounded-lg p-5 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                            <div class="min-w-0">
                                <h2 id="participants-heading" class="flex items-center gap-2 text-sm font-semibold">
                                    <Users class="size-4 text-muted-foreground" />
                                    {{ t('meetings.create.participantsTitle') }}
                                </h2>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        attendanceOpen
                                            ? selectedDivision
                                                ? t('meetings.create.participantsAuto', { division: selectedDivision.name })
                                                : t('meetings.create.participantsHint')
                                            : attendanceSummary
                                    }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground">{{
                                    t('meetings.create.selectedCount', { n: participantCount })
                                }}</span>
                                <ChevronDown
                                    class="size-4 text-muted-foreground transition-transform duration-fast"
                                    :class="attendanceOpen ? 'rotate-180' : ''"
                                    aria-hidden="true"
                                />
                            </div>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <div class="px-5 pb-5">

                        <div v-if="selectedParticipants.length" class="mt-4 space-y-2">
                            <p class="text-xs font-medium text-muted-foreground">{{ t('meetings.create.selectedLabel') }}</p>
                            <div class="max-h-64 space-y-1 overflow-y-auto rounded-md border border-border bg-muted/20 p-2">
                                <div
                                    v-for="participant in selectedParticipants"
                                    :key="participant.id"
                                    class="flex items-center gap-2 rounded-md px-2 py-1.5 transition-colors hover:bg-card"
                                >
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                    >
                                        {{ initials(participant.name) }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">{{ participant.name }}</p>
                                        <RoleBadge :job-title="participant.job_title" :role="participant.role" />
                                    </div>
                                    <Select
                                        :model-value="attendanceFor(participant.id)"
                                        class="h-8 w-28 shrink-0 text-xs"
                                        :aria-label="t('meetings.create.attendanceAria', { name: participant.name })"
                                        @update:model-value="setAttendance(participant.id, String($event))"
                                    >
                                        <option v-for="(label, value) in attendanceLabels" :key="value" :value="value">{{ label }}</option>
                                    </Select>
                                    <button
                                        type="button"
                                        class="inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                        :aria-label="t('meetings.create.removeParticipant', { name: participant.name })"
                                        @click="removeParticipant(participant.id)"
                                    >
                                        <X class="size-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                            <div class="relative flex-1">
                                <label for="participant-search" class="sr-only">{{ t('meetings.create.searchParticipants') }}</label>
                                <Search
                                    class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="participant-search"
                                    v-model="participantQuery"
                                    :placeholder="t('meetings.create.searchPlaceholder')"
                                    class="pl-9"
                                />
                            </div>
                            <div class="flex gap-2">
                                <Button type="button" size="sm" variant="outline" class="h-10" @click="selectAllParticipants">{{
                                    t('meetings.create.selectAll')
                                }}</Button>
                                <Button type="button" size="sm" variant="ghost" class="h-10" @click="clearParticipants">{{
                                    t('meetings.create.clear')
                                }}</Button>
                            </div>
                        </div>

                        <div
                            role="group"
                            aria-labelledby="participants-heading"
                            :aria-describedby="form.errors.participant_ids ? 'participant-ids-error' : undefined"
                            class="mt-3 max-h-72 space-y-1 overflow-y-auto pr-1"
                        >
                            <label
                                v-for="user in filteredUsers"
                                :key="user.id"
                                class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm transition-colors duration-fast hover:bg-muted/60"
                            >
                                <input
                                    :checked="form.participant_ids.includes(user.id)"
                                    type="checkbox"
                                    :value="user.id"
                                    class="size-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                    @change="toggleParticipant(user.id, ($event.target as HTMLInputElement).checked)"
                                />
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                >
                                    {{ initials(user.name) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-1.5">
                                        <span class="truncate font-medium text-foreground">{{ user.name }}</span>
                                        <RoleBadge :job-title="user.job_title" :role="user.role" />
                                    </span>
                                    <span class="block truncate text-xs text-muted-foreground">{{ user.email }}</span>
                                </span>
                            </label>
                            <p v-if="filteredUsers.length === 0" class="px-2 py-6 text-center text-xs text-muted-foreground">
                                {{ participantQuery ? t('meetings.create.noMatch') : t('meetings.create.noUsers') }}
                            </p>
                        </div>
                        <p
                            v-if="form.errors.participant_ids"
                            id="participant-ids-error"
                            role="alert"
                            class="mt-2 text-xs font-medium text-destructive"
                        >
                            {{ form.errors.participant_ids }}
                        </p>
                            </div>
                        </CollapsibleContent>
                    </Collapsible>
                </aside>

                    <aside
                        v-if="!panelOpen"
                        class="hidden xl:sticky xl:top-20 xl:flex xl:h-fit xl:flex-col xl:items-center xl:gap-1 xl:rounded-lg xl:border xl:border-border xl:bg-card xl:p-2"
                    >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :title="t('meetings.create.showPanel')"
                            :aria-label="t('meetings.create.showPanel')"
                            @click="panelOpen = true"
                        >
                            <PanelRightOpen class="size-4" aria-hidden="true" />
                        </Button>
                        <div class="my-1 h-px w-6 bg-border" aria-hidden="true" />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :title="t('meetings.create.detailsTitle')"
                            :aria-label="t('meetings.create.detailsTitle')"
                            @click="openPanelSection('details')"
                        >
                            <FileText class="size-4" aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :title="t('meetings.create.participantsTitle')"
                            :aria-label="t('meetings.create.participantsTitle')"
                            @click="openPanelSection('attendance')"
                        >
                            <Users class="size-4" aria-hidden="true" />
                        </Button>
                    </aside>
            </div>
        </form>

        <ConfirmDialog
            :open="Boolean(pendingTemplateChange)"
            :title="t('meetings.create.overwriteTitle')"
            :description="t('meetings.create.overwriteDescription', { name: templateChangeTargetName })"
            :confirm-label="t('meetings.create.overwriteConfirm')"
            :cancel-label="t('common.cancel')"
            variant="danger"
            @update:open="(open) => { if (!open) cancelTemplateChange(); }"
            @confirm="confirmTemplateChange"
        />
    </AppLayout>
</template>
