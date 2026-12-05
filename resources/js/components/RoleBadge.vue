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

const label = computed(() => props.jobTitle?.trim() || (props.role ? roleLabels[props.role] : null) || props.roleLabel?.trim() || '');
</script>

<template>
    <span
        v-if="label"
        :class="
            cn(
                'inline-flex max-w-40 shrink-0 items-center truncate rounded-full border border-border bg-secondary/60 px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground',
                props.class,
            )
        "
    >
        {{ label }}
    </span>
</template>
