<script setup lang="ts">
import PhotoAttachmentField from '@/components/PhotoAttachmentField.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { currentLocale } from '@/i18n';
import { formatDateTime } from '@/lib/labels';
import type { ActionItem, ActionItemFeedback } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { Clock3, ImageIcon, Info } from 'lucide-vue-next';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{
        open: boolean;
        task: ActionItem | null;
        canRespond: boolean;
        pendingStatus?: string | null;
    }>(),
    {
        pendingStatus: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const { t } = useI18n();

const statusOptions = computed<{ value: ActionItemFeedback['response_status']; label: string; variant: BadgeVariants['variant'] }[]>(() => [
    { value: 'acknowledged', label: t('tasks.feedback.quickReplies.acknowledged'), variant: 'info' },
    { value: 'scheduled', label: t('tasks.feedback.quickReplies.scheduled'), variant: 'info' },
    { value: 'in_progress', label: t('tasks.feedback.quickReplies.in_progress'), variant: 'warning' },
    { value: 'blocked', label: t('tasks.feedback.quickReplies.blocked'), variant: 'danger' },
    { value: 'done', label: t('tasks.feedback.quickReplies.done'), variant: 'success' },
    { value: 'need_help', label: t('tasks.feedback.quickReplies.need_help'), variant: 'warning' },
]);

const responseOptions = [1, 4, 24, 48];

const quickReplies = computed(() => [
    {
        label: t('tasks.feedback.quickReplies.acknowledged'),
        status: 'acknowledged' as const,
        body: t('tasks.feedback.quickReplyBodies.acknowledged'),
    },
    {
        label: t('tasks.feedback.quickReplies.scheduled'),
        status: 'scheduled' as const,
        body: t('tasks.feedback.quickReplyBodies.scheduled'),
    },
    {
        label: t('tasks.feedback.quickReplies.in_progress'),
        status: 'in_progress' as const,
        body: t('tasks.feedback.quickReplyBodies.in_progress'),
    },
    {
        label: t('tasks.feedback.quickReplies.blocked'),
        status: 'blocked' as const,
        body: t('tasks.feedback.quickReplyBodies.blocked'),
    },
    {
        label: t('tasks.feedback.quickReplies.done'),
        status: 'done' as const,
        body: t('tasks.feedback.quickReplyBodies.done'),
    },
    {
        label: t('tasks.feedback.quickReplies.need_help'),
        status: 'need_help' as const,
        body: t('tasks.feedback.quickReplyBodies.need_help'),
    },
]);

const form = useForm<{
    body: string;
    response_status: ActionItemFeedback['response_status'];
    status: string;
    response_hours: number;
    photo: File | null;
}>({
    body: '',
    response_status: 'acknowledged',
    status: '',
    response_hours: 24,
    photo: null,
});

const numberFormat = new Intl.NumberFormat(currentLocale(), { maximumFractionDigits: 1 });

const showResponseHours = computed(() => props.canRespond && props.task !== null && !props.task.response_due_at);
const responseDueSoon = computed(() => {
    if (!props.task?.response_due_at) {
        return false;
    }

    return !props.task.is_response_overdue && new Date(props.task.response_due_at).getTime() - Date.now() < 4 * 60 * 60 * 1000;
});

function formatHours(value: number | null | undefined): string {
    return value === null || value === undefined ? '-' : t('quickNotes.composer.hours', { n: numberFormat.format(value) });
}

function variantFor(status: ActionItemFeedback['response_status']): BadgeVariants['variant'] {
    return statusOptions.value.find((option) => option.value === status)?.variant ?? 'neutral';
}

function applyQuickReply(reply: (typeof quickReplies.value)[number]) {
    form.response_status = reply.status;
    form.body = reply.body;
}

function resetForm() {
    form.body = '';
    form.response_status = props.pendingStatus === 'in_progress' ? 'in_progress' : 'acknowledged';
    form.status = props.pendingStatus ?? '';
    form.response_hours = props.task?.response_hours ?? 24;
    form.photo = null;
    form.clearErrors();
}

function submit() {
    if (!props.task || !form.body.trim()) {
        return;
    }

    form.post(route('action-items.feedback.store', props.task.id), {
        preserveScroll: true,
        preserveState: true,
        forceFormData: true,
        onSuccess: () => {
            emit('update:open', false);
            resetForm();
        },
    });
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            resetForm();
        }
    },
);

watch(
    () => props.task?.id,
    () => {
        if (props.open) {
            resetForm();
        }
    },
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ t('tasks.feedback.title') }}</DialogTitle>
                <DialogDescription>{{ props.task?.title ?? t('tasks.feedback.descriptionFallback') }}</DialogDescription>
            </DialogHeader>

            <div v-if="props.task" class="space-y-4">
                <div class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                    <div class="rounded-md bg-muted/40 p-2.5">
                        <p class="text-muted-foreground">{{ t('tasks.feedback.owner') }}</p>
                        <p class="font-medium">{{ props.task.is_owned ? t('tasks.feedback.owned') : t('tasks.feedback.unowned') }}</p>
                    </div>
                    <div class="rounded-md bg-muted/40 p-2.5">
                        <p class="text-muted-foreground">{{ t('tasks.feedback.responseTime') }}</p>
                        <p class="font-medium">{{ formatHours(props.task.response_time_hours) }}</p>
                    </div>
                    <div class="rounded-md bg-muted/40 p-2.5">
                        <p class="text-muted-foreground">{{ t('tasks.feedback.responseDue') }}</p>
                        <p
                            class="font-medium"
                            :class="props.task.is_response_overdue ? 'text-destructive-strong' : responseDueSoon ? 'text-warning-strong' : ''"
                        >
                            {{
                                props.task.response_due_at
                                    ? formatDateTime(props.task.response_due_at)
                                    : t('quickNotes.composer.hours', { n: props.task.response_hours ?? 24 })
                            }}
                        </p>
                    </div>
                    <div class="rounded-md bg-muted/40 p-2.5">
                        <p class="text-muted-foreground">{{ t('tasks.feedback.overdue') }}</p>
                        <p class="font-medium" :class="props.task.is_response_overdue ? 'text-destructive-strong' : ''">
                            {{ formatHours(props.task.response_overdue_hours) }}
                        </p>
                    </div>
                </div>

                <p
                    v-if="props.task.is_response_overdue"
                    class="flex items-start gap-2 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-xs leading-5 text-destructive-strong"
                >
                    <Clock3 class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    {{ t('tasks.feedback.overdueWarning', { hours: formatHours(props.task.response_overdue_hours) }) }}
                </p>

                <div class="space-y-2">
                    <p class="text-xs font-medium text-subtle-foreground">{{ t('tasks.feedback.historyTitle') }}</p>
                    <div
                        v-if="(props.task.feedback?.length ?? 0) === 0"
                        class="rounded-md border border-dashed border-border p-4 text-center text-sm text-muted-foreground"
                    >
                        {{ t('tasks.feedback.empty') }}
                    </div>
                    <div v-else class="max-h-64 space-y-3 overflow-y-auto pr-1" aria-live="polite">
                        <div v-for="feedback in props.task.feedback" :key="feedback.id" class="space-y-2 rounded-md border border-border/70 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-medium">{{ feedback.user?.name ?? t('tasks.feedback.unknownUser') }}</p>
                                    <Badge :variant="variantFor(feedback.response_status)">
                                        {{ feedback.response_status_label }}
                                    </Badge>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ formatDateTime(feedback.created_at) }}</span>
                            </div>
                            <p class="text-sm leading-relaxed text-muted-foreground">{{ feedback.body }}</p>
                            <a
                                v-if="feedback.photo_url"
                                :href="feedback.photo_url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 rounded-md border border-border bg-muted/30 p-2 text-xs font-medium text-primary hover:underline"
                            >
                                <img :src="feedback.photo_url" :alt="t('tasks.feedback.photoAlt')" class="size-14 rounded object-cover" />
                                <span class="inline-flex items-center gap-1">
                                    <ImageIcon class="size-3.5" aria-hidden="true" />
                                    {{ feedback.photo_original_name ?? t('tasks.feedback.viewPhoto') }}
                                </span>
                            </a>
                        </div>
                    </div>
                </div>

                <form v-if="props.canRespond" class="space-y-3 border-t border-border/60 pt-4" @submit.prevent="submit">
                    <p class="flex items-start gap-2 rounded-md bg-muted/40 p-3 text-xs leading-5 text-muted-foreground">
                        <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        {{ t('tasks.feedback.formInfo') }}
                    </p>

                    <div class="space-y-1.5">
                        <Label for="feedback-status">{{ t('tasks.feedback.statusLabel') }}</Label>
                        <Select id="feedback-status" v-model="form.response_status">
                            <option v-for="option in statusOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </Select>
                    </div>

                    <div v-if="showResponseHours" class="space-y-1.5">
                        <Label for="feedback-response-hours">{{ t('tasks.feedback.responseHoursLabel') }}</Label>
                        <Select id="feedback-response-hours" v-model.number="form.response_hours">
                            <option v-for="option in responseOptions" :key="option" :value="option">
                                {{ t('quickNotes.composer.hours', { n: option }) }}
                            </option>
                        </Select>
                        <p class="text-xs leading-5 text-muted-foreground">{{ t('tasks.feedback.responseHoursHint') }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <p class="text-xs font-medium text-subtle-foreground">{{ t('tasks.feedback.quickRepliesTitle') }}</p>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                v-for="reply in quickReplies"
                                :key="reply.label"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="applyQuickReply(reply)"
                            >
                                {{ reply.label }}
                            </Button>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="feedback-body">{{ t('tasks.feedback.messageLabel') }}</Label>
                        <Textarea id="feedback-body" v-model="form.body" rows="3" :placeholder="t('tasks.feedback.messagePlaceholder')" />
                        <p v-if="form.errors.body" class="text-xs font-medium text-destructive-strong">{{ form.errors.body }}</p>
                        <p v-if="form.errors.response_status" class="text-xs font-medium text-destructive-strong">
                            {{ form.errors.response_status }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>{{ t('tasks.feedback.photoLabel') }}</Label>
                        <PhotoAttachmentField v-model="form.photo" :hint="t('tasks.feedback.photoHint')" />
                        <p v-if="form.errors.photo" class="text-xs font-medium text-destructive-strong">{{ form.errors.photo }}</p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="emit('update:open', false)">{{ t('tasks.feedback.cancel') }}</Button>
                        <Button type="submit" :loading="form.processing" :disabled="!form.body.trim()">{{ t('tasks.feedback.submit') }}</Button>
                    </DialogFooter>
                </form>

                <p v-else class="border-t border-border/60 pt-4 text-xs leading-relaxed text-muted-foreground">
                    {{ t('tasks.feedback.noPermission') }}
                </p>
            </div>
        </DialogContent>
    </Dialog>
</template>
