<script setup lang="ts">
import { roleLabels } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';

const props = defineProps<{
    jobTitle?: string | null;
    role?: string | null;
    roleLabel?: string | null;
    class?: HTMLAttributes['class'];
}>();

const roleLabel = computed(() => (props.role ? roleLabels[props.role] : null) ?? props.roleLabel?.trim() ?? '');

const jobLabel = computed(() => {
    const job = props.jobTitle?.trim();

    return job && job !== roleLabel.value ? job : null;
});
</script>

<template>
    <span v-if="roleLabel || jobLabel" :class="cn('inline-flex flex-wrap items-center gap-1', props.class)">
        <span
            v-if="roleLabel"
            class="inline-flex max-w-40 shrink-0 items-center truncate rounded-full border border-primary/20 bg-primary/5 px-1.5 py-0.5 text-[10px] font-medium text-primary"
        >
            {{ roleLabel }}
        </span>
        <span
            v-if="jobLabel"
            class="inline-flex max-w-40 shrink-0 items-center truncate rounded-full border border-border bg-secondary/60 px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
        >
            {{ jobLabel }}
        </span>
    </span>
</template>
