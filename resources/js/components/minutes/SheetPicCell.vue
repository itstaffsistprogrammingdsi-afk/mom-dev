<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Check, ChevronDown, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface PicUser {
    id: number;
    name: string;
    job_title?: string | null;
}

const props = defineProps<{
    modelValue: string;
    users?: PicUser[];
    placeholder?: string;
    ariaLabel?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
    focus: [];
}>();

const { t } = useI18n();
const open = ref(false);
const query = ref('');
const trigger = ref<HTMLButtonElement | null>(null);

function parseNames(value: string): string[] {
    const seen = new Set<string>();
    const names: string[] = [];

    for (const part of value.split(/\r?\n|,|;/)) {
        const name = part.trim().replace(/^@+/, '').trim();

        if (name === '') {
            continue;
        }

        const key = name.toLowerCase();

        if (seen.has(key)) {
            continue;
        }

        seen.add(key);
        names.push(name);
    }

    return names;
}

function formatNames(names: string[]): string {
    return names.map((name) => `@${name}`).join(', ');
}

const selectedNames = computed(() => parseNames(props.modelValue));
const normalizedQuery = computed(() => query.value.trim().replace(/^@+/, '').trim());
const userNames = computed(() => new Set((props.users ?? []).map((user) => user.name.toLowerCase())));

const unknownSelected = computed(() => selectedNames.value.filter((name) => !userNames.value.has(name.toLowerCase())));

const filteredUsers = computed(() => {
    const term = normalizedQuery.value.toLowerCase();
    const users = [...(props.users ?? [])].sort((a, b) => a.name.localeCompare(b.name));

    if (term === '') {
        return users;
    }

    return users.filter((user) => `${user.name} ${user.job_title ?? ''}`.toLowerCase().includes(term));
});

const isCustomSelected = computed(() => selectedNames.value.some((name) => name.toLowerCase() === normalizedQuery.value.toLowerCase()));
const canAddCustom = computed(
    () =>
        normalizedQuery.value !== '' &&
        !isCustomSelected.value &&
        !(props.users ?? []).some((user) => user.name.toLowerCase() === normalizedQuery.value.toLowerCase()),
);

function isSelected(name: string): boolean {
    return selectedNames.value.some((selected) => selected.toLowerCase() === name.toLowerCase());
}

function toggleName(name: string): void {
    const current = [...selectedNames.value];

    if (isSelected(name)) {
        emit('update:modelValue', formatNames(current.filter((selected) => selected.toLowerCase() !== name.toLowerCase())));

        return;
    }

    emit('update:modelValue', formatNames([...current, name]));
}

function addCustom(): void {
    if (!canAddCustom.value) {
        return;
    }

    toggleName(normalizedQuery.value);
    query.value = '';
}

function submitQuery(): void {
    if (canAddCustom.value) {
        addCustom();

        return;
    }

    if (filteredUsers.value.length === 1) {
        toggleName(filteredUsers.value[0].name);
    }
}

function clear(): void {
    emit('update:modelValue', '');
}

function focus(): void {
    trigger.value?.focus();
}

defineExpose({ focus });
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button
                ref="trigger"
                type="button"
                class="flex min-h-20 w-full items-start gap-1.5 border-0 bg-transparent p-2 text-left text-sm leading-6 text-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary data-[state=open]:bg-primary/5"
                :aria-label="ariaLabel ?? t('minutes.picPlaceholder')"
                @focus="emit('focus')"
            >
                <span v-if="selectedNames.length > 0" class="flex min-w-0 flex-1 flex-wrap items-start gap-1">
                    <span
                        v-for="name in selectedNames"
                        :key="name"
                        class="inline-flex max-w-full items-center rounded-full border border-tag-person-border bg-tag-person-soft px-2 py-0.5 text-[11px] font-medium leading-4 text-tag-person"
                    >
                        <span class="truncate">@{{ name }}</span>
                    </span>
                </span>
                <span v-else class="min-w-0 flex-1 text-subtle-foreground">{{ placeholder ?? t('minutes.picPlaceholder') }}</span>
                <ChevronDown class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </PopoverTrigger>

        <PopoverContent class="w-80 p-0" align="start">
            <div class="border-b border-border p-2">
                <Input
                    v-model="query"
                    class="h-9 text-sm"
                    :placeholder="t('minutes.picSearchPlaceholder')"
                    :aria-label="t('minutes.picSearchAria')"
                    @keydown.enter.prevent="submitQuery"
                />
            </div>

            <div class="max-h-64 overflow-y-auto p-1">
                <button
                    v-for="name in unknownSelected"
                    :key="`custom-${name}`"
                    type="button"
                    class="flex w-full items-start gap-2 rounded px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    @click="toggleName(name)"
                >
                    <span
                        class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-sm border border-primary bg-primary text-primary-foreground"
                    >
                        <Check class="size-3 stroke-[3]" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">@{{ name }}</span>
                        <span class="block truncate text-xs text-muted-foreground">{{ t('minutes.picCustom') }}</span>
                    </span>
                </button>

                <button
                    v-for="person in filteredUsers"
                    :key="person.id"
                    type="button"
                    class="flex w-full items-start gap-2 rounded px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    @click="toggleName(person.name)"
                >
                    <span
                        class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-sm border"
                        :class="isSelected(person.name) ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-card'"
                    >
                        <Check v-if="isSelected(person.name)" class="size-3 stroke-[3]" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">@{{ person.name }}</span>
                        <span v-if="person.job_title" class="block truncate text-xs text-muted-foreground">{{ person.job_title }}</span>
                    </span>
                </button>

                <button
                    v-if="canAddCustom"
                    type="button"
                    class="flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    @click="addCustom"
                >
                    <Plus class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span class="min-w-0 truncate">{{ t('minutes.picAddCustom', { name: normalizedQuery }) }}</span>
                </button>

                <p
                    v-if="filteredUsers.length === 0 && unknownSelected.length === 0 && !canAddCustom"
                    class="px-2 py-3 text-center text-xs text-muted-foreground"
                >
                    {{ t('minutes.picNoResults') }}
                </p>
            </div>

            <div v-if="selectedNames.length > 0" class="flex items-center justify-between gap-2 border-t border-border px-2 py-1.5">
                <span class="text-xs text-muted-foreground">{{ t('minutes.picSelectedCount', { n: selectedNames.length }) }}</span>
                <button type="button" class="text-xs font-medium text-destructive-strong hover:underline" @click="clear">
                    {{ t('minutes.picClear') }}
                </button>
            </div>
        </PopoverContent>
    </Popover>
</template>
