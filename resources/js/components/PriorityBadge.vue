<script setup lang="ts">
import { actionPriorityClasses, actionPriorityLabels } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        value?: string | null;
        class?: HTMLAttributes['class'];
    }>(),
    {
        value: 'medium',
    },
);

const priority = computed(() => props.value ?? 'medium');
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 text-[11px] font-medium',
                actionPriorityClasses[priority] ?? actionPriorityClasses.medium,
                props.class,
            )
        "
    >
        {{ actionPriorityLabels[priority] ?? priority }}
    </span>
</template>
