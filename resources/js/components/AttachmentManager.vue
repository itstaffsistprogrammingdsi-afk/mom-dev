<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useToast } from '@/composables/useToast';
import { saveAttachmentToDevice, saveFileToDevice } from '@/mobile/native';
import { router, useForm } from '@inertiajs/vue3';
import {
    Download,
    Eye,
    FileArchive,
    FileSpreadsheet,
    FileText,
    FileUp,
    Image as ImageIcon,
    Link2,
    Mic,
    Music,
    Paperclip,
    Trash2,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface MeetingAttachment {
    id: number;
    original_name: string;
    url: string | null;
    kind: string;
    category?: string | null;
    mime_type: string | null;
    size: number | null;
}

const props = defineProps<{
    meetingId: number;
    attachments: MeetingAttachment[];
    canManage: boolean;
}>();

const { t } = useI18n();
const toast = useToast();

const fileInput = ref<HTMLInputElement | null>(null);
const audioInput = ref<HTMLInputElement | null>(null);
const selectedFiles = ref<File[]>([]);
const uploading = ref(false);
const uploadProgress = ref(0);
const uploadError = ref('');

const linkForm = useForm({
    url: '',
    name: '',
});

const deleting = ref<MeetingAttachment | null>(null);
const deleteBusy = ref(false);
const previewAttachment = ref<MeetingAttachment | null>(null);

const acceptedTypes = [
    'audio/*',
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    '.pdf',
    '.doc',
    '.docx',
    '.xls',
    '.xlsx',
    '.ppt',
    '.pptx',
    '.odt',
    '.ods',
    '.odp',
    '.txt',
    '.csv',
    '.rtf',
    '.md',
    '.zip',
    '.webm',
].join(',');

const deleteDescription = computed(() =>
    deleting.value ? t('meetings.show.deleteAttachmentBody', { name: deleting.value.original_name }) : '',
);

function categoryFor(attachment: MeetingAttachment): string {
    if (attachment.category && attachment.category !== 'other') {
        return attachment.category;
    }

    if (attachment.kind === 'link') {
        return 'link';
    }

    const mime = (attachment.mime_type ?? '').toLowerCase();

    if (mime.startsWith('audio/')) {
        return 'audio';
    }

    if (mime.startsWith('image/')) {
        return 'image';
    }

    if (mime === 'application/pdf') {
        return 'pdf';
    }

    if (
        mime.includes('word') ||
        mime.includes('excel') ||
        mime.includes('powerpoint') ||
        mime.includes('opendocument') ||
        mime.includes('msword') ||
        mime.includes('ms-excel') ||
        mime.includes('ms-powerpoint')
    ) {
        return 'office';
    }

    if (mime.startsWith('text/') || mime === 'application/rtf' || mime === 'application/csv') {
        return 'document';
    }

    return attachment.category ?? 'other';
}

function categoryLabel(category: string): string {
    const key = `meetings.show.attachmentCategory.${category}`;
    const translated = t(key);

    return translated === key ? category : translated;
}

function iconFor(category: string) {
    if (category === 'audio') {
        return Music;
    }

    if (category === 'image') {
        return ImageIcon;
    }

    if (category === 'pdf' || category === 'document') {
        return FileText;
    }

    if (category === 'office') {
        return FileSpreadsheet;
    }

    if (category === 'link') {
        return Link2;
    }

    if (category === 'other') {
        return FileArchive;
    }

    return Paperclip;
}

function formatSize(bytes: number | null): string {
    if (!bytes || bytes <= 0) {
        return '—';
    }

    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function downloadUrl(attachment: MeetingAttachment): string {
    return route('attachments.download', attachment.id);
}

function previewUrl(attachment: MeetingAttachment): string {
    return route('attachments.preview', attachment.id);
}

function csrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function reloadMeeting(): void {
    router.reload({ only: ['meeting'] });
}

function addSelectedFiles(files: File[]): void {
    if (files.length === 0) {
        return;
    }

    selectedFiles.value = [...selectedFiles.value, ...files];
    uploadError.value = '';
}

function onFilesSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    addSelectedFiles(Array.from(input.files ?? []));
    input.value = '';
}

function onAudioCaptured(event: Event): void {
    const input = event.target as HTMLInputElement;
    const captured = Array.from(input.files ?? []);

    for (const file of captured) {
        void saveFileToDevice(file);
    }

    addSelectedFiles(captured);
    input.value = '';
}

function removeSelectedFile(index: number): void {
    selectedFiles.value = selectedFiles.value.filter((_, itemIndex) => itemIndex !== index);
}

function clearSelectedFiles(): void {
    selectedFiles.value = [];
    uploadError.value = '';
}

function uploadSelectedFiles(): void {
    if (selectedFiles.value.length === 0 || uploading.value) {
        return;
    }

    uploading.value = true;
    uploadProgress.value = 0;
    uploadError.value = '';

    const formData = new FormData();
    selectedFiles.value.forEach((file) => formData.append('files[]', file, file.name));

    const xhr = new XMLHttpRequest();
    xhr.open('POST', route('attachments.store', props.meetingId));
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken());

    xhr.upload.onprogress = (event) => {
        if (event.lengthComputable) {
            uploadProgress.value = Math.min(100, Math.round((event.loaded / event.total) * 100));
        }
    };

    xhr.onload = () => {
        uploading.value = false;

        if (xhr.status >= 200 && xhr.status < 300) {
            uploadProgress.value = 100;
            selectedFiles.value = [];
            toast.success(t('meetings.show.uploadSuccess'));
            reloadMeeting();

            return;
        }

        uploadProgress.value = 0;
        uploadError.value = extractUploadError(xhr.responseText);
    };

    xhr.onerror = () => {
        uploading.value = false;
        uploadProgress.value = 0;
        uploadError.value = t('meetings.show.uploadError');
    };

    xhr.send(formData);
}

function extractUploadError(responseText: string): string {
    try {
        const parsed = JSON.parse(responseText) as {
            message?: string;
            errors?: Record<string, string[] | string>;
        };
        const errors = parsed.errors ?? {};
        const firstKey = Object.keys(errors)[0];
        const firstError = firstKey ? errors[firstKey] : null;

        if (Array.isArray(firstError) && firstError[0]) {
            return firstError[0];
        }

        if (typeof firstError === 'string') {
            return firstError;
        }

        if (parsed.message) {
            return parsed.message;
        }
    } catch {
        // Ignore invalid JSON and use the translated fallback below.
    }

    return t('meetings.show.uploadError');
}

function submitLink(): void {
    linkForm.post(route('attachments.store', props.meetingId), {
        preserveScroll: true,
        onSuccess: () => linkForm.reset(),
    });
}

function askDelete(attachment: MeetingAttachment): void {
    deleting.value = attachment;
}

function confirmDelete(): void {
    const attachment = deleting.value;

    if (!attachment) {
        return;
    }

    deleteBusy.value = true;
    router.delete(route('attachments.destroy', attachment.id), {
        preserveScroll: true,
        onSuccess: () => reloadMeeting(),
        onFinish: () => {
            deleteBusy.value = false;
            deleting.value = null;
        },
    });
}

async function downloadAttachment(attachment: MeetingAttachment): Promise<void> {
    if (attachment.kind === 'link') {
        window.open(downloadUrl(attachment), '_blank', 'noopener,noreferrer');

        return;
    }

    try {
        const result = await saveAttachmentToDevice({
            url: downloadUrl(attachment),
            fileName: attachment.original_name,
            mimeType: attachment.mime_type,
            category: categoryFor(attachment),
        });

        if (result) {
            toast.success(t('meetings.show.savedToDevice'), result.location ?? undefined);

            return;
        }
    } catch {
        toast.error(t('meetings.show.saveFailed'));

        return;
    }

    const anchor = document.createElement('a');
    anchor.href = downloadUrl(attachment);
    anchor.rel = 'noopener';
    anchor.download = attachment.original_name;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
}

function openPreview(attachment: MeetingAttachment): void {
    previewAttachment.value = attachment;
}

function closePreview(): void {
    previewAttachment.value = null;
}

function closeDeleteDialog(): void {
    if (!deleteBusy.value) {
        deleting.value = null;
    }
}

function handleDeleteOpen(open: boolean): void {
    if (!open) {
        closeDeleteDialog();
    }
}

function handlePreviewOpen(open: boolean): void {
    if (!open) {
        closePreview();
    }
}

const previewCategory = computed(() => (previewAttachment.value ? categoryFor(previewAttachment.value) : ''));
</script>

<template>
    <div class="space-y-4">
        <div v-if="props.canManage" class="space-y-3">
            <form class="space-y-3 rounded-xl border border-dashed border-border bg-muted/20 p-4" @submit.prevent="uploadSelectedFiles">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold">{{ t('meetings.show.uploadFilesTitle') }}</p>
                        <p class="mt-1 text-xs leading-5 text-muted-foreground">
                            {{ t('meetings.show.attachmentTypesHint', { size: 20 }) }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <input
                            ref="audioInput"
                            type="file"
                            accept="audio/*"
                            capture
                            class="sr-only"
                            tabindex="-1"
                            aria-hidden="true"
                            @change="onAudioCaptured"
                        />
                        <Button type="button" size="sm" variant="outline" :disabled="uploading" @click="audioInput?.click()">
                            <Mic class="size-4" aria-hidden="true" />
                            {{ t('meetings.show.recordAudio') }}
                        </Button>
                        <input
                            ref="fileInput"
                            id="attachment-file"
                            type="file"
                            multiple
                            :accept="acceptedTypes"
                            class="peer sr-only"
                            :disabled="uploading"
                            @change="onFilesSelected"
                        />
                        <Button type="button" size="sm" variant="outline" :disabled="uploading" @click="fileInput?.click()">
                            <Paperclip class="size-4" aria-hidden="true" />
                            {{ t('meetings.show.chooseFiles') }}
                        </Button>
                    </div>
                </div>

                <div v-if="selectedFiles.length > 0" class="space-y-1.5 rounded-lg border border-border/70 bg-card p-2.5">
                    <div
                        v-for="(file, index) in selectedFiles"
                        :key="`${file.name}-${file.size}-${index}`"
                        class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted/40"
                    >
                        <Paperclip class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ file.name }}</span>
                        <span class="shrink-0 text-xs text-muted-foreground">{{ formatSize(file.size) }}</span>
                        <button
                            type="button"
                            class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :disabled="uploading"
                            :aria-label="t('meetings.show.removeSelectedFile', { name: file.name })"
                            @click="removeSelectedFile(index)"
                        >
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <p v-else class="text-xs text-muted-foreground">{{ t('meetings.show.noFiles') }}</p>

                <div v-if="uploading" class="space-y-1.5" aria-live="polite">
                    <div class="flex items-center justify-between text-xs text-muted-foreground">
                        <span>{{ t('meetings.show.uploading') }}</span>
                        <span>{{ uploadProgress }}%</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-primary transition-[width] duration-base" :style="{ width: `${uploadProgress}%` }"></div>
                    </div>
                </div>

                <p v-if="uploadError" role="alert" class="rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-xs font-medium text-destructive-strong">
                    {{ uploadError }}
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <Button type="submit" size="sm" :loading="uploading" :disabled="selectedFiles.length === 0">
                        <FileUp class="size-4" aria-hidden="true" />
                        {{ t('meetings.show.upload') }}
                    </Button>
                    <Button v-if="selectedFiles.length > 0 && !uploading" type="button" size="sm" variant="ghost" @click="clearSelectedFiles">
                        {{ t('common.cancel') }}
                    </Button>
                </div>
            </form>

            <form class="space-y-2 rounded-xl border border-border bg-card p-4" @submit.prevent="submitLink">
                <p class="text-xs font-medium text-muted-foreground">{{ t('meetings.show.linkHint') }}</p>
                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <div>
                        <label for="attachment-url" class="sr-only">{{ t('meetings.show.attachmentUrl') }}</label>
                        <Input id="attachment-url" v-model="linkForm.url" type="url" placeholder="https://" />
                        <p v-if="linkForm.errors.url" class="mt-1 text-xs font-medium text-destructive-strong">{{ linkForm.errors.url }}</p>
                    </div>
                    <div>
                        <label for="attachment-name" class="sr-only">{{ t('meetings.show.attachmentName') }}</label>
                        <Input
                            id="attachment-name"
                            v-model="linkForm.name"
                            :placeholder="t('meetings.show.attachmentNamePlaceholder')"
                        />
                    </div>
                    <Button type="submit" size="sm" variant="outline" :loading="linkForm.processing">
                        <Link2 class="size-4" aria-hidden="true" />
                        {{ t('meetings.show.addLink') }}
                    </Button>
                </div>
            </form>
        </div>

        <p v-if="props.attachments.length === 0" class="rounded-xl border border-dashed border-border p-5 text-center text-sm text-muted-foreground">
            {{ t('meetings.show.noAttachments') }}
        </p>

        <div v-else class="space-y-2.5">
            <article
                v-for="attachment in props.attachments"
                :key="attachment.id"
                class="rounded-xl border border-border/80 bg-card p-3 transition-shadow hover:shadow-soft-sm"
            >
                <div class="flex flex-wrap items-start gap-3 sm:flex-nowrap">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                        <component :is="iconFor(categoryFor(attachment))" class="size-4" aria-hidden="true" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <p class="min-w-0 break-words text-sm font-medium">{{ attachment.original_name }}</p>
                            <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground">
                                {{ categoryLabel(categoryFor(attachment)) }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ formatSize(attachment.size) }}
                            <span v-if="attachment.kind === 'link'" aria-hidden="true"> · {{ t('meetings.show.externalLink') }}</span>
                        </p>

                        <div v-if="categoryFor(attachment) === 'audio'" class="mt-2">
                            <audio controls preload="metadata" class="h-9 w-full max-w-xl" :src="previewUrl(attachment)">
                                {{ t('meetings.show.audioFallback') }}
                            </audio>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-1">
                        <Button
                            v-if="categoryFor(attachment) !== 'link' && ['audio', 'image', 'pdf'].includes(categoryFor(attachment))"
                            size="sm"
                            variant="ghost"
                            :aria-label="t('meetings.show.previewAria', { name: attachment.original_name })"
                            @click="openPreview(attachment)"
                        >
                            <Eye class="size-4" aria-hidden="true" />
                            <span class="hidden sm:inline">{{ t('meetings.show.preview') }}</span>
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            :aria-label="t('meetings.show.downloadAria', { name: attachment.original_name })"
                            @click="downloadAttachment(attachment)"
                        >
                            <Download class="size-4" aria-hidden="true" />
                            <span class="hidden sm:inline">{{ t('meetings.show.downloadFile') }}</span>
                        </Button>
                        <Button
                            v-if="props.canManage"
                            size="icon"
                            variant="ghost"
                            class="size-8 text-muted-foreground hover:bg-destructive-soft hover:text-destructive-strong"
                            :aria-label="t('meetings.show.deleteAttachmentAria', { name: attachment.original_name })"
                            @click="askDelete(attachment)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            </article>
        </div>

        <ConfirmDialog
            :open="Boolean(deleting)"
            :title="t('meetings.show.deleteAttachmentTitle')"
            :description="deleteDescription"
            :confirm-label="t('meetings.show.deleteAttachmentLabel')"
            :cancel-label="t('common.cancel')"
            variant="danger"
            :loading="deleteBusy"
            @update:open="handleDeleteOpen"
            @confirm="confirmDelete"
        />

        <Dialog :open="Boolean(previewAttachment)" @update:open="handlePreviewOpen">
            <DialogContent v-if="previewAttachment" class="sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle class="break-words pr-8">{{ previewAttachment.original_name }}</DialogTitle>
                    <DialogDescription>{{ categoryLabel(previewCategory) }} · {{ formatSize(previewAttachment.size) }}</DialogDescription>
                </DialogHeader>

                <div class="min-h-40 overflow-hidden rounded-lg border border-border bg-muted/30">
                    <img
                        v-if="previewCategory === 'image'"
                        :src="previewUrl(previewAttachment)"
                        :alt="previewAttachment.original_name"
                        class="mx-auto max-h-[65vh] w-auto object-contain"
                    />
                    <iframe
                        v-else-if="previewCategory === 'pdf'"
                        :src="previewUrl(previewAttachment)"
                        :title="previewAttachment.original_name"
                        class="h-[65vh] w-full bg-white"
                    ></iframe>
                    <div v-else-if="previewCategory === 'audio'" class="p-6">
                        <audio controls preload="metadata" class="w-full" :src="previewUrl(previewAttachment)"></audio>
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="closePreview">{{ t('meetings.show.closePreview') }}</Button>
                    <Button type="button" @click="downloadAttachment(previewAttachment)">
                        <Download class="size-4" aria-hidden="true" />
                        {{ t('meetings.show.downloadFile') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
