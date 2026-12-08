<script setup lang="ts">
import MeetingEditor from '@/components/MeetingEditor.vue';
import { sanitizeE2eContent } from '@/lib/tiptap';
import type { JSONContent } from '@tiptap/core';
import { computed } from 'vue';

const props = defineProps<{
    content: JSONContent;
}>();

const sanitized = computed(() => sanitizeE2eContent(props.content));
</script>

<template>
    <MeetingEditor :model-value="sanitized" :editable="false" :show-tag-picker="false" flat />
</template>
