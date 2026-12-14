<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { divisionAbbreviation } from '@/lib/divisions';
import type { Division } from '@/types';
import { Check, ChevronDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    modelValue: string;
    divisions?: Division[];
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
        const name = part.trim();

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
    return names.join(', ');
}

const selectedNames = computed(() => parseNames(props.modelValue));
const normalizedQuery = computed(() => query.value.trim());
const divisionsByName = computed(() => new Map((props.divisions ?? []).map((division) => [division.name.toLowerCase(), division])));

const selectedItems = computed(() =>
    selectedNames.value.map((name) => {
        const division = divisionsByName.value.get(name.toLowerCase());

        return {
            name: division?.name ?? name,
            abbreviation: divisionAbbreviation(division?.name ?? name, division?.short_name),
        };
    }),
);

const unknownSelected = computed(() => selectedNames.value.filter((name) => !divisionsByName.value.has(name.toLowerCase())));

const filteredDivisions = computed(() => {
    const term = normalizedQuery.value.toLowerCase();
    const divisions = [...(props.divisions ?? [])].sort((a, b) => a.name.localeCompare(b.name));

    if (term === '') {
        return divisions;
    }

    return divisions.filter((division) =>
        `${division.name} ${divisionAbbreviation(division.name, division.short_name)}`.toLowerCase().includes(term),
    );
});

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
                :aria-label="ariaLabel ?? t('minutes.divisionPlaceholder')"
                @focus="emit('focus')"
            >
                <span v-if="selectedItems.length > 0" class="flex min-w-0 flex-1 flex-wrap items-start gap-1">
                    <span
                        v-for="item in selectedItems"
                        :key="item.name"
                        class="inline-flex items-center rounded-full border border-tag-division-border bg-tag-division-soft px-2 py-0.5 text-[11px] font-semibold leading-4 text-tag-division"
                        :title="item.name"
                    >
                        {{ item.abbreviation }}
                    </span>
                </span>
                <span v-else class="min-w-0 flex-1 text-subtle-foreground">{{ placeholder ?? t('minutes.divisionPlaceholder') }}</span>
                <ChevronDown class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </PopoverTrigger>

        <PopoverContent class="w-80 p-0" align="start">
            <div class="border-b border-border p-2">
                <Input
                    v-model="query"
                    class="h-9 text-sm"
                    :placeholder="t('minutes.divisionSearchPlaceholder')"
                    :aria-label="t('minutes.divisionSearchAria')"
                />
            </div>

            <div class="max-h-64 overflow-y-auto p-1">
                <button
                    v-for="name in unknownSelected"
                    :key="`legacy-${name}`"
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
                        <span class="block truncate text-sm font-medium">{{ name }}</span>
                        <span class="block truncate text-xs text-muted-foreground">{{ t('minutes.divisionCustom') }}</span>
                    </span>
                </button>

                <button
                    v-for="division in filteredDivisions"
                    :key="division.id"
                    type="button"
                    class="flex w-full items-start gap-2 rounded px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    @click="toggleName(division.name)"
                >
                    <span
                        class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-sm border"
                        :class="isSelected(division.name) ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-card'"
                    >
                        <Check v-if="isSelected(division.name)" class="size-3 stroke-[3]" aria-hidden="true" />
                    </span>
                    <span class="flex min-w-0 flex-1 items-center gap-1.5">
                        <span
                            class="inline-flex shrink-0 items-center rounded border border-tag-division-border bg-tag-division-soft px-1.5 py-0.5 text-[10px] font-semibold leading-4 text-tag-division"
                        >
                            {{ divisionAbbreviation(division.name, division.short_name) }}
                        </span>
                        <span class="truncate text-sm font-medium">{{ division.name }}</span>
                    </span>
                </button>

                <p v-if="filteredDivisions.length === 0 && unknownSelected.length === 0" class="px-2 py-3 text-center text-xs text-muted-foreground">
                    {{ t('minutes.divisionNoResults') }}
                </p>
            </div>

            <div v-if="selectedNames.length > 0" class="flex items-center justify-between gap-2 border-t border-border px-2 py-1.5">
                <span class="text-xs text-muted-foreground">{{ t('minutes.divisionSelectedCount', { n: selectedNames.length }) }}</span>
                <button type="button" class="text-xs font-medium text-destructive-strong hover:underline" @click="clear">
                    {{ t('minutes.divisionClear') }}
                </button>
            </div>
        </PopoverContent>
    </Popover>
</template>
