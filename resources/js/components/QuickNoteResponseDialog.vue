<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/labels';
import type { QuickNoteMention, QuickNoteResponseStatus } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps<{
    open: boolean;
    noteId: number;
    mention: QuickNoteMention | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const options = computed<{ value: QuickNoteResponseStatus; label: string }[]>(() => [
    { value: 'acknowledged', label: t('quickNotes.response.options.acknowledged') },
    { value: 'scheduled', label: t('quickNotes.response.options.scheduled') },
    { value: 'in_progress', label: t('quickNotes.response.options.in_progress') },
    { value: 'blocked', label: t('quickNotes.response.options.blocked') },
    { value: 'done', label: t('quickNotes.response.options.done') },
    { value: 'need_help', label: t('quickNotes.response.options.need_help') },
]);

const form = useForm({
    response_status: 'acknowledged' as QuickNoteResponseStatus,
    response_body: '',
});

const name = computed(() => props.mention?.user?.name ?? t('quickNotes.mention.user'));

const description = computed(() => {
    const hours = props.mention?.response_hours ?? 24;

    if (props.mention?.due_at) {
        return t('quickNotes.response.description', { due: formatDateTime(props.mention.due_at), hours });
    }

    return t('quickNotes.response.descriptionNoDue', { hours });
});

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.response_status = props.mention?.response_status ?? 'acknowledged';
            form.response_body = props.mention?.response_body ?? '';
            form.clearErrors();
        }
    },
);

function submit() {
    if (!props.mention) {
        return;
    }

    form.post(route('quick-notes.respond', props.noteId), {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
            form.reset();
        },
    });
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ t('quickNotes.response.title', { name }) }}</DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-1.5">
                    <Label for="quick-note-response-status">{{ t('quickNotes.response.status') }}</Label>
                    <Select id="quick-note-response-status" v-model="form.response_status">
                        <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </Select>
                    <p v-if="form.errors.response_status" class="text-xs font-medium text-destructive" role="alert">
                        {{ form.errors.response_status }}
                    </p>
                </div>

                <div class="space-y-1.5">
                    <Label for="quick-note-response-body">{{ t('quickNotes.response.body') }}</Label>
                    <Textarea
                        id="quick-note-response-body"
                        v-model="form.response_body"
                        rows="3"
                        :placeholder="t('quickNotes.response.bodyPlaceholder')"
                        :aria-invalid="Boolean(form.errors.response_body)"
                        :aria-describedby="form.errors.response_body ? 'quick-note-response-error' : undefined"
                    />
                    <p v-if="form.errors.response_body" id="quick-note-response-error" class="text-xs font-medium text-destructive" role="alert">
                        {{ form.errors.response_body }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="emit('update:open', false)">{{ t('quickNotes.response.cancel') }}</Button>
                    <Button type="submit" :loading="form.processing">{{ t('quickNotes.response.submit') }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
