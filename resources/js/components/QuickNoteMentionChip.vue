<script setup lang="ts">
import type { QuickNoteMention } from '@/types';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = withDefaults(
    defineProps<{
        mention: QuickNoteMention;
        showStatus?: boolean;
    }>(),
    {
        showStatus: true,
    },
);

const name = computed(() => props.mention.user?.name ?? t('quickNotes.mention.user'));

const meta = computed(() => {
    const mention = props.mention;

    if (mention.responded_at) {
        if (mention.response_time_hours === null) {
            return t('quickNotes.mention.responded');
        }

        return mention.response_time_hours < 1
            ? t('quickNotes.mention.respondedUnderHour')
            : t('quickNotes.mention.respondedHours', { n: mention.response_time_hours });
    }

    if (mention.is_overdue) {
        return t('quickNotes.mention.overdue', { n: mention.overdue_hours ?? 0 });
    }

    return t('quickNotes.mention.maxHours', { n: mention.response_hours });
});

const tone = computed(() => {
    if (props.mention.responded_at) {
        return props.mention.is_late ? 'border-warning/30 bg-warning/10 text-warning-strong' : 'border-success/25 bg-success/10 text-success-strong';
    }

    if (props.mention.is_overdue) {
        return 'border-destructive/30 bg-destructive/10 text-destructive-strong';
    }

    return 'border-border bg-muted/50 text-muted-foreground';
});
</script>

<template>
    <span :class="['inline-flex max-w-full items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs', tone]">
        <span class="truncate font-medium text-foreground">@{{ name }}</span>
        <span aria-hidden="true" class="text-border">·</span>
        <span class="shrink-0 tabular-nums">{{ meta }}</span>
        <span v-if="showStatus && mention.response_status_label" class="sr-only">{{
            t('quickNotes.mention.statusSr', { status: mention.response_status_label })
        }}</span>
    </span>
</template>
