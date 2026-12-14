<script setup lang="ts">
import { normalizeCellBlocks, type SheetCellBlocks, type SheetFormatState } from '@/lib/sheetRichText';
import type { Editor } from '@tiptap/core';
import Placeholder from '@tiptap/extension-placeholder';
import TaskItem from '@tiptap/extension-task-item';
import TaskList from '@tiptap/extension-task-list';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { onBeforeUnmount, onMounted } from 'vue';

const props = defineProps<{
    modelValue: SheetCellBlocks;
    placeholder?: string;
    ariaLabel?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: SheetCellBlocks];
    state: [value: SheetFormatState];
    navigate: [direction: 1 | -1];
}>();

function emitState(instance: Editor | null | undefined = editor.value): void {
    if (!instance) {
        return;
    }

    emit('state', {
        bold: instance.isActive('bold'),
        italic: instance.isActive('italic'),
        bulletList: instance.isActive('bulletList'),
        orderedList: instance.isActive('orderedList'),
        taskList: instance.isActive('taskList'),
        canUndo: instance.can().undo(),
        canRedo: instance.can().redo(),
    });
}

const editor = useEditor({
    content: { type: 'doc', content: normalizeCellBlocks(props.modelValue) },
    autofocus: 'end',
    extensions: [
        StarterKit,
        TaskList,
        TaskItem.configure({ nested: true }),
        Placeholder.configure({
            placeholder: props.placeholder ?? '',
        }),
    ],
    editorProps: {
        attributes: {
            role: 'textbox',
            'aria-multiline': 'true',
            'aria-label': props.ariaLabel ?? 'Format teks sel notulensi',
        },
    },
    onUpdate: ({ editor: instance }) => {
        emit('update:modelValue', normalizeCellBlocks(instance.getJSON().content));
        emitState(instance);
    },
    onSelectionUpdate: ({ editor: instance }) => emitState(instance),
    onTransaction: ({ editor: instance }) => emitState(instance),
    onFocus: ({ editor: instance }) => emitState(instance),
});

function onKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab') {
        return;
    }

    event.preventDefault();
    emit('navigate', event.shiftKey ? -1 : 1);
}

function toggleBold(): void {
    editor.value?.chain().focus().toggleBold().run();
}

function toggleItalic(): void {
    editor.value?.chain().focus().toggleItalic().run();
}

function toggleBulletList(): void {
    editor.value?.chain().focus().toggleBulletList().run();
}

function toggleOrderedList(): void {
    editor.value?.chain().focus().toggleOrderedList().run();
}

function toggleTaskList(): void {
    editor.value?.chain().focus().toggleTaskList().run();
}

function undo(): void {
    editor.value?.chain().focus().undo().run();
}

function redo(): void {
    editor.value?.chain().focus().redo().run();
}

function focus(): void {
    editor.value?.commands.focus('end');
}

onMounted(() => {
    focus();
    emitState();
});

onBeforeUnmount(() => {
    editor.value?.destroy();
});

defineExpose({
    toggleBold,
    toggleItalic,
    toggleBulletList,
    toggleOrderedList,
    toggleTaskList,
    undo,
    redo,
    focus,
});
</script>

<template>
    <div class="sheet-cell-editor min-h-20 focus-within:bg-primary/5" @keydown="onKeydown">
        <EditorContent :editor="editor" />
    </div>
</template>
