<script setup lang="ts">
import SignaturePad from '@/components/SignaturePad.vue';
import { Button } from '@/components/ui/button';
import type { MeetingSignatures } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Loader2, PenLine, Trash2, Upload } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = withDefaults(
    defineProps<{
        meetingId: number;
        signatures: MeetingSignatures;
        creatorName: string;
        creatorJobTitle?: string | null;
        approverName: string;
        approverJobTitle?: string | null;
        canSignCreator: boolean;
        canSignApprover: boolean;
        showApproverSlot?: boolean;
    }>(),
    {
        showApproverSlot: true,
    },
);

const creatorInput = ref<HTMLInputElement | null>(null);
const approverInput = ref<HTMLInputElement | null>(null);
const drawingRole = ref<'creator' | 'approver' | null>(null);

const creatorForm = useForm<{ signature: File | null }>({ signature: null });
const approverForm = useForm<{ signature: File | null }>({ signature: null });

function submit(role: 'creator' | 'approver', form: typeof creatorForm, file: File, inputRef?: HTMLInputElement | null): void {
    form.signature = file;
    form.post(route('meeting-signatures.store', { meeting: props.meetingId, role }), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            drawingRole.value = null;

            if (inputRef) {
                inputRef.value = '';
            }
        },
    });
}

function pick(form: typeof creatorForm, role: 'creator' | 'approver', inputRef: HTMLInputElement | null, event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    if (!file) {
        return;
    }

    submit(role, form, file, inputRef);
}

function startDrawing(role: 'creator' | 'approver'): void {
    drawingRole.value = role;
}

function saveDrawing(role: 'creator' | 'approver', file: File): void {
    submit(role, role === 'creator' ? creatorForm : approverForm, file);
}

function remove(role: 'creator' | 'approver'): void {
    if (drawingRole.value === role) {
        drawingRole.value = null;
    }

    router.delete(route('meeting-signatures.destroy', { meeting: props.meetingId, role }), { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-4">
        <div class="rounded-lg border border-border bg-muted/20 p-3">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold">{{ t('signatures.notetaker') }}</p>
                    <p class="text-xs text-muted-foreground">{{ props.signatures.creator?.name ?? props.creatorName }}</p>
                    <p v-if="props.creatorJobTitle" class="text-xs text-muted-foreground">{{ props.creatorJobTitle }}</p>
                </div>
                <span
                    v-if="props.signatures.creator"
                    class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-[11px] font-medium text-success-strong"
                >
                    <CheckCircle2 class="size-3.5" aria-hidden="true" />
                    {{ t('signatures.signed') }}
                </span>
                <span v-else class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">{{
                    t('signatures.notYet')
                }}</span>
            </div>

            <div v-if="props.signatures.creator" class="mt-3 flex items-center gap-3">
                <img
                    :src="props.signatures.creator.url"
                    :alt="t('signatures.creatorAlt')"
                    class="max-h-20 max-w-full rounded border border-border bg-white p-1"
                />
                <Button variant="outline" size="sm" type="button" @click="remove('creator')">
                    <Trash2 class="size-3.5" aria-hidden="true" />
                    {{ t('signatures.remove') }}
                </Button>
            </div>

            <div v-else-if="props.canSignCreator" class="mt-3 space-y-2">
                <SignaturePad
                    v-if="drawingRole === 'creator'"
                    :processing="creatorForm.processing"
                    @save="saveDrawing('creator', $event)"
                    @cancel="drawingRole = null"
                />
                <div v-else class="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="sm" type="button" :disabled="creatorForm.processing" @click="startDrawing('creator')">
                        <PenLine class="size-3.5" aria-hidden="true" />
                        {{ t('signatures.draw') }}
                    </Button>
                    <input
                        id="creator-signature-input"
                        ref="creatorInput"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="hidden"
                        aria-hidden="true"
                        tabindex="-1"
                        @change="pick(creatorForm, 'creator', creatorInput, $event)"
                    />
                    <Button variant="outline" size="sm" type="button" :disabled="creatorForm.processing" @click="creatorInput?.click()">
                        <Upload class="size-3.5" aria-hidden="true" />
                        {{ t('signatures.uploadFile') }}
                    </Button>
                    <span v-if="creatorForm.processing" class="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Loader2 class="size-3.5 animate-spin" aria-hidden="true" />
                        {{ t('signatures.uploading') }}
                    </span>
                </div>
            </div>
            <p v-if="creatorForm.errors.signature" class="mt-2 text-xs font-medium text-destructive-strong">{{ creatorForm.errors.signature }}</p>
            <p v-if="!props.canSignCreator && !props.signatures.creator" class="mt-2 text-xs text-muted-foreground">
                {{ t('signatures.creatorOnly') }}
            </p>
        </div>

        <div v-if="props.showApproverSlot" class="rounded-lg border border-border bg-muted/20 p-3">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold">{{ t('signatures.chair') }}</p>
                    <p class="text-xs text-muted-foreground">{{ props.signatures.approver?.name ?? props.approverName }}</p>
                    <p v-if="props.approverJobTitle" class="text-xs text-muted-foreground">{{ props.approverJobTitle }}</p>
                </div>
                <span
                    v-if="props.signatures.approver"
                    class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-[11px] font-medium text-success-strong"
                >
                    <CheckCircle2 class="size-3.5" aria-hidden="true" />
                    {{ t('signatures.signed') }}
                </span>
                <span v-else class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">{{
                    t('signatures.notYet')
                }}</span>
            </div>

            <div v-if="props.signatures.approver" class="mt-3 flex items-center gap-3">
                <img
                    :src="props.signatures.approver.url"
                    :alt="t('signatures.approverAlt')"
                    class="max-h-20 max-w-full rounded border border-border bg-white p-1"
                />
                <Button variant="outline" size="sm" type="button" @click="remove('approver')">
                    <Trash2 class="size-3.5" aria-hidden="true" />
                    {{ t('signatures.remove') }}
                </Button>
            </div>

            <div v-else-if="props.canSignApprover" class="mt-3 space-y-2">
                <SignaturePad
                    v-if="drawingRole === 'approver'"
                    :processing="approverForm.processing"
                    @save="saveDrawing('approver', $event)"
                    @cancel="drawingRole = null"
                />
                <div v-else class="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="sm" type="button" :disabled="approverForm.processing" @click="startDrawing('approver')">
                        <PenLine class="size-3.5" aria-hidden="true" />
                        {{ t('signatures.draw') }}
                    </Button>
                    <input
                        id="approver-signature-input"
                        ref="approverInput"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="hidden"
                        aria-hidden="true"
                        tabindex="-1"
                        @change="pick(approverForm, 'approver', approverInput, $event)"
                    />
                    <Button variant="outline" size="sm" type="button" :disabled="approverForm.processing" @click="approverInput?.click()">
                        <Upload class="size-3.5" aria-hidden="true" />
                        {{ t('signatures.uploadFile') }}
                    </Button>
                    <span v-if="approverForm.processing" class="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Loader2 class="size-3.5 animate-spin" aria-hidden="true" />
                        {{ t('signatures.uploading') }}
                    </span>
                </div>
            </div>
            <p v-if="approverForm.errors.signature" class="mt-2 text-xs font-medium text-destructive-strong">{{ approverForm.errors.signature }}</p>
            <p v-if="!props.canSignApprover && !props.signatures.approver" class="mt-2 text-xs text-muted-foreground">
                {{ t('signatures.approverOnly') }}
            </p>
        </div>
    </div>
</template>
