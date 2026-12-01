<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const { t } = useI18n();

const shortcuts = computed(() => [
    { keys: ['Ctrl', 'K'], label: t('shortcuts.items.0') },
    { keys: ['Ctrl', 'Shift', 'F'], label: t('shortcuts.items.1') },
    { keys: ['Esc'], label: t('shortcuts.items.2') },
    { keys: ['@'], label: t('shortcuts.items.3') },
    { keys: ['#'], label: t('shortcuts.items.4') },
    { keys: ['/'], label: t('shortcuts.items.5') },
    { keys: ['Tab'], label: t('shortcuts.items.6') },
    { keys: ['Enter'], label: t('shortcuts.items.7') },
]);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ t('shortcuts.title') }}</DialogTitle>
                <DialogDescription>{{ t('shortcuts.description') }}</DialogDescription>
            </DialogHeader>

            <ul class="divide-y divide-border/60">
                <li v-for="shortcut in shortcuts" :key="shortcut.label" class="flex items-start justify-between gap-4 py-3">
                    <span class="text-sm leading-relaxed text-muted-foreground">{{ shortcut.label }}</span>
                    <span class="flex shrink-0 items-center gap-1">
                        <kbd
                            v-for="key in shortcut.keys"
                            :key="key"
                            class="inline-flex min-w-7 items-center justify-center rounded-sm border border-border bg-muted px-1.5 py-0.5 font-mono text-[10px] font-medium text-secondary-foreground"
                        >
                            {{ key }}
                        </kbd>
                    </span>
                </li>
            </ul>

            <DialogFooter>
                <Button type="button" @click="emit('update:open', false)">{{ t('shortcuts.gotIt') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
