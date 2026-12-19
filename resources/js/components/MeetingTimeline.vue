<script setup lang="ts">
import { formatDateTime } from '@/lib/labels';
import { CheckCircle2, Clock3, FileClock, PenLine, RefreshCw, Settings2, XCircle } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

interface TimelineEvent {
    id: number;
    type: string;
    actor: { id: number; name: string } | null;
    summary: string | null;
    payload: Record<string, unknown>;
    created_at: string | null;
}

const props = defineProps<{
    events: TimelineEvent[];
}>();

const { t } = useI18n();

function eventLabel(type: string): string {
    const key = `timeline.types.${type.replaceAll('.', '_')}`;
    const translated = t(key);

    return translated === key ? type : translated;
}

function iconFor(type: string) {
    if (type.startsWith('signature.')) {
        return PenLine;
    }

    if (type === 'approval.configured') {
        return Settings2;
    }

    if (type.endsWith('.approved')) {
        return CheckCircle2;
    }

    if (type.endsWith('.rejected')) {
        return XCircle;
    }

    if (type.endsWith('.revision_requested')) {
        return RefreshCw;
    }

    if (type.includes('finalized')) {
        return FileClock;
    }

    return Clock3;
}

function statusClass(type: string): string {
    if (type.endsWith('.approved') || type === 'signature.signed' || type === 'meeting.finalized') {
        return 'bg-success-soft text-success-strong';
    }

    if (type.endsWith('.rejected')) {
        return 'bg-destructive-soft text-destructive-strong';
    }

    if (type.endsWith('.revision_requested')) {
        return 'bg-info-soft text-info-strong';
    }

    return 'bg-muted text-muted-foreground';
}

const sortedEvents = computed(() => [...props.events].sort((a, b) => b.id - a.id));
</script>

<template>
    <div class="space-y-3">
        <div>
            <p class="text-sm font-semibold">{{ t('timeline.title') }}</p>
            <p class="mt-0.5 text-xs leading-5 text-muted-foreground">{{ t('timeline.description') }}</p>
        </div>

        <p v-if="sortedEvents.length === 0" class="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-sm text-muted-foreground">
            {{ t('timeline.empty') }}
        </p>

        <ol v-else class="space-y-3" aria-live="polite">
            <li v-for="event in sortedEvents" :key="event.id" class="flex gap-3">
                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full" :class="statusClass(event.type)">
                    <component :is="iconFor(event.type)" class="size-3.5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1 border-b border-border/50 pb-3 last:border-b-0 last:pb-0">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="statusClass(event.type)">
                            {{ eventLabel(event.type) }}
                        </span>
                        <span class="text-xs text-muted-foreground">{{ formatDateTime(event.created_at) }}</span>
                    </div>
                    <p class="mt-1 break-words text-sm leading-6 text-foreground">{{ event.summary || eventLabel(event.type) }}</p>
                    <p v-if="event.actor" class="mt-0.5 text-xs text-muted-foreground">{{ event.actor.name }}</p>
                </div>
            </li>
        </ol>
    </div>
</template>
