<script setup lang="ts">
import MeetingEditor from '@/components/MeetingEditor.vue';
import RoleBadge from '@/components/RoleBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { getInitials } from '@/composables/useInitials';
import { confidentialityLabels } from '@/lib/labels';
import { extractPersonMentions } from '@/lib/mentions';
import { countImages } from '@/lib/tiptap';
import { saveFileToDevice } from '@/mobile/native';
import type { Division, QuickNote } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import type { JSONContent } from '@tiptap/core';
import { AlertCircle, Camera, CheckCircle2, Clock3, ImagePlus, Loader2, ShieldCheck, StickyNote, Trash2, Users, Wifi } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface Props {
    note?: QuickNote | null;
    users: { id: number; name: string; email?: string; division_id?: number | null; job_title?: string | null; role?: string }[];
    divisions: Division[];
    topics: { id: number; name: string }[];
    responseOptions: { value: number; label: string }[];
    emptyContent: Record<string, unknown>;
}

const props = defineProps<Props>();

const { t } = useI18n();

interface QuickNoteForm {
    title: string;
    confidentiality: 'open' | 'division' | 'restricted' | 'secret';
    content: JSONContent;
    mentions: { user_id: number; response_hours: number }[];
    photos: File[];
}

const isEdit = computed(() => Boolean(props.note));
const form = useForm<QuickNoteForm>({
    title: props.note?.title ?? '',
    confidentiality: props.note?.confidentiality ?? 'restricted',
    content: (props.note?.content ?? props.emptyContent) as unknown as JSONContent,
    mentions: [],
    photos: [],
});

const autosaveState = ref<'idle' | 'saving' | 'saved' | 'error' | 'offline'>('idle');
const lastSavedAt = ref<string | null>(null);
const isDirty = ref(false);
const isOffline = ref(false);
let autosaveTimer: ReturnType<typeof setTimeout> | null = null;
let autosaveInFlight = false;
let changeVersion = 0;
let applyingServerState = false;

const responseHours = ref<Record<number, number>>(
    Object.fromEntries(
        (props.note?.mentions ?? []).filter((mention) => mention.user_id).map((mention) => [mention.user_id as number, mention.response_hours]),
    ),
);

const mentionedPeople = computed(() => extractPersonMentions(form.content));
const usersById = computed(() => new Map(props.users.map((user) => [user.id, user])));
const visibilityDescription = computed(() => t(`quickNotes.visibility.${form.confidentiality}`));

const editorRef = ref<{ insertPhoto: (src: string) => void; removeImages: () => void; focusEditor: () => void } | null>(null);
const cameraInput = ref<HTMLInputElement | null>(null);
const galleryInput = ref<HTMLInputElement | null>(null);
const cameraOpen = ref(false);
const cameraVideo = ref<HTMLVideoElement | null>(null);
const cameraStream = ref<MediaStream | null>(null);
const cameraError = ref<string | null>(null);
const cameraReady = ref(false);
const selectedPhotoUrls = ref<string[]>([]);
const imageCount = computed(() => countImages(form.content));

function applyPhotoFile(file: File) {
    form.photos = [...form.photos, file];
    const url = URL.createObjectURL(file);
    selectedPhotoUrls.value = [...selectedPhotoUrls.value, url];
    editorRef.value?.insertPhoto(url);
}

function onPhotoSelected(event: Event, saveCopy = false) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    for (const file of files) {
        if (saveCopy) {
            void saveFileToDevice(file);
        }

        applyPhotoFile(file);
    }

    input.value = '';
    editorRef.value?.focusEditor();
}

async function openCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        useNativeCamera();
        return;
    }

    cameraError.value = null;
    cameraReady.value = false;
    cameraOpen.value = true;

    await nextTick();

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false,
        });

        if (!cameraOpen.value) {
            stream.getTracks().forEach((track) => track.stop());
            return;
        }

        cameraStream.value = stream;
        const video = cameraVideo.value;

        if (video) {
            video.srcObject = stream;

            await video.play();
            cameraReady.value = true;
        }
    } catch {
        cameraError.value = t('quickNotes.composer.cameraError');
    }
}

function stopCamera() {
    cameraStream.value?.getTracks().forEach((track) => track.stop());
    cameraStream.value = null;

    if (cameraVideo.value) {
        cameraVideo.value.srcObject = null;
    }

    cameraReady.value = false;
}

function closeCamera() {
    stopCamera();
    cameraOpen.value = false;
}

function focusComposer() {
    nextTick(() => editorRef.value?.focusEditor());
}

function useNativeCamera() {
    closeCamera();
    cameraInput.value?.click();
}

async function capturePhoto() {
    const video = cameraVideo.value;

    if (!video || video.videoWidth === 0) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const context = canvas.getContext('2d');

    if (!context) {
        return;
    }

    context.drawImage(video, 0, 0, canvas.width, canvas.height);

    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

    if (!blob) {
        return;
    }

    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    const file = new File([blob], `kamera-${stamp}.jpg`, { type: 'image/jpeg' });
    void saveFileToDevice(file);
    applyPhotoFile(file);
    closeCamera();

    setTimeout(() => editorRef.value?.focusEditor(), 80);
}

function clearPhotos() {
    form.photos = [];
    editorRef.value?.removeImages();
    selectedPhotoUrls.value.forEach((url) => URL.revokeObjectURL(url));
    selectedPhotoUrls.value = [];

    if (cameraInput.value) {
        cameraInput.value.value = '';
    }

    if (galleryInput.value) {
        galleryInput.value.value = '';
    }
}

function clearUploadedPhotoState() {
    form.photos = [];
    selectedPhotoUrls.value.forEach((url) => URL.revokeObjectURL(url));
    selectedPhotoUrls.value = [];

    if (cameraInput.value) {
        cameraInput.value.value = '';
    }

    if (galleryInput.value) {
        galleryInput.value.value = '';
    }
}

const autosaveLabel = computed(() => {
    if (autosaveState.value === 'saving') {
        return t('quickNotes.composer.autosave.saving');
    }

    if (autosaveState.value === 'saved') {
        return t('quickNotes.composer.autosave.saved', { time: lastSavedAt.value ?? '' }).trim();
    }

    if (autosaveState.value === 'error') {
        return t('quickNotes.composer.autosave.failed');
    }

    if (autosaveState.value === 'offline') {
        return t('quickNotes.composer.autosave.offline');
    }

    return t('quickNotes.composer.autosave.idle');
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

function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function scheduleAutosave(): void {
    if (!isEdit.value) {
        return;
    }

    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    if (isOffline.value) {
        autosaveState.value = 'offline';

        return;
    }

    autosaveTimer = setTimeout(() => {
        void autosave();
    }, 1500);
}

function markDirty(): void {
    if (!isEdit.value || applyingServerState) {
        return;
    }

    changeVersion += 1;
    isDirty.value = true;

    if (!navigator.onLine) {
        isOffline.value = true;
        autosaveState.value = 'offline';

        return;
    }

    isOffline.value = false;
    autosaveState.value = 'idle';
    scheduleAutosave();
}

function handleOffline(): void {
    isOffline.value = true;

    if (isEdit.value && isDirty.value) {
        autosaveState.value = 'offline';
    }
}

function handleOnline(): void {
    isOffline.value = false;

    if (isEdit.value && isDirty.value) {
        autosaveState.value = 'idle';
        scheduleAutosave();
    }
}

function handleBeforeUnload(event: BeforeUnloadEvent): void {
    if (!isEdit.value || (!isDirty.value && !autosaveInFlight)) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

async function autosave(): Promise<void> {
    if (!isEdit.value || !props.note || !isDirty.value || autosaveInFlight) {
        return;
    }

    if (!navigator.onLine) {
        isOffline.value = true;
        autosaveState.value = 'offline';

        return;
    }

    const requestedVersion = changeVersion;
    const payload = new FormData();
    payload.append('_method', 'PATCH');
    payload.append('title', form.title);
    payload.append('confidentiality', form.confidentiality);
    payload.append('content', JSON.stringify(form.content));
    payload.append(
        'mentions',
        JSON.stringify(
            mentionedPeople.value.map((person) => ({
                user_id: person.id,
                response_hours: responseHours.value[person.id] ?? 24,
            })),
        ),
    );
    form.photos.forEach((photo) => payload.append('photos[]', photo));

    autosaveInFlight = true;
    autosaveState.value = 'saving';

    try {
        const response = await fetch(route('quick-notes.autosave', props.note.id), {
            method: 'POST',
            body: payload,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken(),
            },
        });

        if (!response.ok) {
            throw new Error(`Autosave failed with status ${response.status}`);
        }

        const data = (await response.json()) as {
            saved_at: string;
            note: QuickNote;
        };

        if (requestedVersion !== changeVersion) {
            scheduleAutosave();

            return;
        }

        applyingServerState = true;
        form.title = data.note.title;
        form.confidentiality = data.note.confidentiality;
        form.content = data.note.content as JSONContent;
        responseHours.value = Object.fromEntries(
            (data.note.mentions ?? []).filter((mention) => mention.user_id).map((mention) => [mention.user_id as number, mention.response_hours]),
        );
        clearUploadedPhotoState();
        await nextTick();
        applyingServerState = false;

        isDirty.value = false;
        isOffline.value = false;
        lastSavedAt.value = new Date(data.saved_at).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
        autosaveState.value = 'saved';
    } catch {
        autosaveState.value = isOffline.value ? 'offline' : 'error';
    } finally {
        autosaveInFlight = false;
    }
}

onBeforeUnmount(() => {
    stopCamera();

    if (autosaveTimer) {
        clearTimeout(autosaveTimer);
    }

    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('beforeunload', handleBeforeUnload);

    const urls = selectedPhotoUrls.value;
    setTimeout(() => urls.forEach((url) => URL.revokeObjectURL(url)), 1000);
});

watch(
    mentionedPeople,
    (people) => {
        const ids = new Set(people.map((person) => person.id));
        const next = { ...responseHours.value };

        for (const person of people) {
            if (next[person.id] === undefined) {
                next[person.id] = 24;
            }
        }

        for (const key of Object.keys(next)) {
            if (!ids.has(Number(key))) {
                delete next[Number(key)];
            }
        }

        responseHours.value = next;
    },
    { immediate: true, deep: true },
);

function setHours(userId: number, value: string | number) {
    responseHours.value = { ...responseHours.value, [userId]: Number(value) };
}

function submit() {
    if (props.note) {
        return;
    }

    form.mentions = mentionedPeople.value.map((person) => ({
        user_id: person.id,
        response_hours: responseHours.value[person.id] ?? 24,
    }));

    form.post(route('quick-notes.store'), { forceFormData: true });
}

watch(
    () => [form.title, form.confidentiality, form.content, responseHours.value, form.photos],
    () => {
        markDirty();
    },
    { deep: true },
);

onMounted(() => {
    isOffline.value = !navigator.onLine;

    if (isEdit.value && isOffline.value) {
        autosaveState.value = 'offline';
    }

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('beforeunload', handleBeforeUnload);
});
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit">
        <div class="grid gap-6 min-[1800px]:grid-cols-[minmax(0,1fr)_340px] min-[1800px]:items-start">
            <div class="min-w-0 space-y-6">
                <section class="rounded-lg border border-border bg-card p-5 md:p-6">
                    <div class="space-y-1.5">
                        <Label for="quick-note-title">{{ t('quickNotes.composer.title') }}</Label>
                        <Input
                            id="quick-note-title"
                            v-model="form.title"
                            class="h-11 text-base font-semibold"
                            :placeholder="t('quickNotes.composer.titlePlaceholder')"
                            :aria-invalid="Boolean(form.errors.title)"
                            :aria-describedby="form.errors.title ? 'quick-note-title-error' : undefined"
                        />
                        <p v-if="form.errors.title" id="quick-note-title-error" class="text-xs font-medium text-destructive" role="alert">
                            {{ form.errors.title }}
                        </p>
                        <p class="text-xs text-muted-foreground">{{ t('quickNotes.composer.titleHint') }}</p>
                    </div>

                    <div class="mt-5 border-t border-border/60 pt-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-sm font-semibold">{{ t('quickNotes.composer.photos') }}</h2>
                                <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.photosHint') }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" @click="openCamera">
                                    <Camera class="size-4" />
                                    {{ t('quickNotes.composer.takePhoto') }}
                                </Button>
                                <Button type="button" variant="outline" @click="galleryInput?.click()">
                                    <ImagePlus class="size-4" />
                                    {{ t('quickNotes.composer.chooseImage') }}
                                </Button>
                            </div>
                        </div>

                        <input
                            ref="cameraInput"
                            type="file"
                            accept="image/*"
                            capture="environment"
                            class="sr-only"
                            :aria-label="t('quickNotes.composer.cameraInputAria')"
                            @change="onPhotoSelected($event, true)"
                        />
                        <input
                            ref="galleryInput"
                            type="file"
                            accept="image/*"
                            multiple
                            class="sr-only"
                            :aria-label="t('quickNotes.composer.galleryInputAria')"
                            @change="onPhotoSelected($event, false)"
                        />

                        <div
                            v-if="imageCount > 0"
                            class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-success/25 bg-success/10 p-3"
                        >
                            <p class="text-xs leading-5 text-success-strong">
                                {{ t('quickNotes.composer.photosAdded', { n: imageCount }) }}
                            </p>
                            <Button type="button" variant="ghost" class="text-destructive-strong" @click="clearPhotos">
                                <Trash2 class="size-4" />
                                {{ t('quickNotes.composer.removePhotos') }}
                            </Button>
                        </div>
                        <p v-else class="mt-3 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.photoHint') }}</p>

                        <p v-if="form.errors.photos" class="mt-2 text-xs font-medium text-destructive" role="alert">
                            {{ form.errors.photos }}
                        </p>
                    </div>

                    <div class="mt-5 space-y-2 border-t border-border/60 pt-5">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <Label>{{ t('quickNotes.composer.content') }}</Label>
                            <p class="text-xs text-muted-foreground">{{ t('quickNotes.composer.contentHint') }}</p>
                        </div>
                        <MeetingEditor
                            ref="editorRef"
                            v-model="form.content"
                            :users="props.users"
                            :divisions="props.divisions"
                            :topics="props.topics"
                            :placeholder="t('quickNotes.composer.contentPlaceholder')"
                            wide
                        />
                    </div>
                </section>
            </div>

            <aside class="min-w-0 space-y-4 min-[1800px]:sticky min-[1800px]:top-20">
                <section class="rounded-lg border border-border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <ShieldCheck class="size-4 text-muted-foreground" />
                        {{ t('quickNotes.composer.visibilityTitle') }}
                    </h2>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.visibilityHint') }}</p>

                    <div class="mt-3">
                        <label for="quick-note-confidentiality" class="sr-only">{{ t('quickNotes.composer.visibilityTitle') }}</label>
                        <Select id="quick-note-confidentiality" v-model="form.confidentiality" wrapper-class="w-full">
                            <option v-for="(label, value) in confidentialityLabels" :key="value" :value="value">{{ label }}</option>
                        </Select>
                    </div>

                    <p class="mt-2 text-xs leading-5 text-muted-foreground">{{ visibilityDescription }}</p>
                    <p v-if="form.errors.confidentiality" class="mt-1 text-xs font-medium text-destructive">
                        {{ form.errors.confidentiality }}
                    </p>
                </section>

                <section class="rounded-lg border border-border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <Users class="size-4 text-muted-foreground" />
                        {{ t('quickNotes.composer.recipientsTitle') }}
                    </h2>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.recipientsHint') }}</p>

                    <div v-if="mentionedPeople.length === 0" class="mt-4 rounded-md border border-dashed border-border bg-muted/20 p-4">
                        <StickyNote class="size-5 text-muted-foreground" aria-hidden="true" />
                        <p class="mt-2 text-sm font-medium">{{ t('quickNotes.composer.noRecipientsTitle') }}</p>
                        <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.noRecipientsBody') }}</p>
                    </div>

                    <ul v-else class="mt-4 space-y-2">
                        <li
                            v-for="person in mentionedPeople"
                            :key="person.id"
                            class="flex items-center gap-3 rounded-md border border-border bg-muted/20 p-2.5"
                        >
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-[11px] font-semibold text-secondary-foreground"
                                aria-hidden="true"
                            >
                                {{ getInitials(usersById.get(person.id)?.name ?? person.label) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    <p class="truncate text-sm font-medium">{{ usersById.get(person.id)?.name ?? person.label }}</p>
                                    <RoleBadge :job-title="usersById.get(person.id)?.job_title" :role="usersById.get(person.id)?.role" />
                                </div>
                                <p class="truncate text-xs text-muted-foreground">
                                    {{ usersById.get(person.id)?.email ?? t('quickNotes.composer.teamMember') }}
                                </p>
                            </div>
                            <div class="w-28 shrink-0">
                                <label :for="`response-hours-${person.id}`" class="sr-only">
                                    {{ t('quickNotes.composer.responseLimitAria', { name: usersById.get(person.id)?.name ?? person.label }) }}
                                </label>
                                <Select
                                    :id="`response-hours-${person.id}`"
                                    :model-value="responseHours[person.id] ?? 24"
                                    wrapper-class="w-full"
                                    class="h-9 text-xs"
                                    @update:model-value="setHours(person.id, $event)"
                                >
                                    <option v-for="option in props.responseOptions" :key="option.value" :value="option.value">
                                        {{ t('quickNotes.composer.hours', { n: option.value }) }}
                                    </option>
                                </Select>
                            </div>
                        </li>
                    </ul>

                    <p class="mt-4 flex items-start gap-2 rounded-md bg-muted/40 p-3 text-xs leading-5 text-muted-foreground">
                        <Clock3 class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        {{ t('quickNotes.composer.responseDefault') }}
                    </p>
                </section>

                <section class="rounded-lg border border-border bg-card p-5">
                    <h2 class="text-sm font-semibold">{{ t('quickNotes.composer.noteTitle') }}</h2>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('quickNotes.composer.noteBody') }}</p>
                </section>
            </aside>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
            <Button variant="outline" as-child>
                <Link :href="props.note ? route('quick-notes.show', props.note.id) : route('quick-notes.index')">{{
                    t('quickNotes.composer.cancel')
                }}</Link>
            </Button>
            <span
                v-if="isEdit"
                class="inline-flex items-center gap-2 text-xs font-medium transition-colors duration-fast"
                :class="autosaveTone"
                role="status"
                aria-live="polite"
            >
                <Loader2 v-if="autosaveState === 'saving'" class="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                <CheckCircle2 v-else-if="autosaveState === 'saved'" class="size-3.5" aria-hidden="true" />
                <AlertCircle v-else-if="autosaveState === 'error'" class="size-3.5" aria-hidden="true" />
                <Wifi v-else-if="autosaveState === 'offline'" class="size-3.5" aria-hidden="true" />
                {{ autosaveLabel }}
            </span>
            <Button v-else type="submit" :loading="form.processing">
                {{ t('quickNotes.composer.createNote') }}
            </Button>
        </div>

        <Dialog
            v-model:open="cameraOpen"
            @update:open="
                (open) => {
                    if (!open) closeCamera();
                }
            "
        >
            <DialogContent class="sm:max-w-2xl" @close-auto-focus.prevent="focusComposer">
                <DialogHeader>
                    <DialogTitle>{{ t('quickNotes.composer.cameraTitle') }}</DialogTitle>
                    <DialogDescription>{{ t('quickNotes.composer.cameraDescription') }}</DialogDescription>
                </DialogHeader>

                <div class="relative overflow-hidden rounded-lg border border-border bg-slate-950">
                    <video ref="cameraVideo" class="aspect-video w-full object-cover" autoplay muted playsinline />
                    <div
                        v-if="cameraError"
                        class="absolute inset-0 flex items-center justify-center bg-slate-950/85 p-4 text-center text-sm text-white"
                        role="alert"
                    >
                        {{ cameraError }}
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="closeCamera">{{ t('quickNotes.composer.cancel') }}</Button>
                    <Button v-if="!cameraError" type="button" :disabled="!cameraReady" @click="capturePhoto">
                        <Camera class="size-4" />
                        {{ t('quickNotes.composer.capture') }}
                    </Button>
                    <Button v-else type="button" variant="outline" @click="useNativeCamera">
                        <Camera class="size-4" />
                        {{ t('quickNotes.composer.useDeviceCamera') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </form>
</template>
