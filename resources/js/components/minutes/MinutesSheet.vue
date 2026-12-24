<script setup lang="ts">
import SheetDivisionCell from '@/components/minutes/SheetDivisionCell.vue';
import SheetPicCell from '@/components/minutes/SheetPicCell.vue';
import { Button } from '@/components/ui/button';
import {
    blocksToPlainText,
    defaultSheetFormatState,
    emptyParagraph,
    hasCellContent,
    isRichSheetColumn,
    normalizeCellBlocks,
    plainTextToBlocks,
    renderCellHtml,
    type SheetCellBlocks,
    type SheetFormatState,
} from '@/lib/sheetRichText';
import { newBlockId } from '@/lib/tiptap';
import type { Division } from '@/types';
import type { JSONContent } from '@tiptap/core';
import { Bold, Italic, List, ListOrdered, ListTodo, Minus, Plus, Redo2, Undo2 } from 'lucide-vue-next';
import { computed, defineAsyncComponent, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const SheetRichTextCell = defineAsyncComponent(() => import('@/components/minutes/SheetRichTextCell.vue'));

interface TableCellNode {
    type?: string;
    attrs?: Record<string, unknown> & { colwidth?: number[] };
    content?: JSONContent[];
}

interface TableRowNode {
    type?: string;
    attrs?: Record<string, unknown>;
    content?: TableCellNode[];
}

interface TableNode {
    type: string;
    content?: TableRowNode[];
    attrs?: Record<string, unknown>;
}

interface RichCellHandle {
    toggleBold: () => void;
    toggleItalic: () => void;
    toggleBulletList: () => void;
    toggleOrderedList: () => void;
    toggleTaskList: () => void;
    undo: () => void;
    redo: () => void;
    focus: () => void;
}

type FormatCommand = 'toggleBold' | 'toggleItalic' | 'toggleBulletList' | 'toggleOrderedList' | 'toggleTaskList' | 'undo' | 'redo';

interface ActiveCell {
    row: number;
    col: number;
}

interface FocusableCell {
    focus: () => void;
}

const { t } = useI18n();

const props = defineProps<{
    modelValue: JSONContent;
    users?: { id: number; name: string; job_title?: string | null }[];
    divisions?: Division[];
}>();

const emit = defineEmits<{
    'update:modelValue': [value: JSONContent];
}>();

const columnPresets = [250, 360, 250, 170, 150, 190, 150, 270];
const legacyColumnPresetSets = [
    [220, 200, 220, 160, 150, 180, 150, 200],
    [260, 280, 280, 180, 160, 210, 160, 260],
];

const defaultHeaders = computed(() =>
    Array.from({ length: 8 }, (_, index) => ({
        title: t(`minutes.headers.${index}`),
        guidance: t(`minutes.guidance.${index}`),
        width: columnPresets[index] ?? 150,
    })),
);

function findTable(content: JSONContent): TableNode | undefined {
    return (content.content ?? []).find((node) => node.type === 'table') as TableNode | undefined;
}

const table = findTable(props.modelValue);
const existingHeaderRow = table?.content?.[0];
const headerCells = existingHeaderRow?.content ?? [];
const headers =
    headerCells.length > 0
        ? headerCells.map((cell) => {
              const paragraphs = normalizeCellBlocks(cell.content);
              const title = blocksToPlainText([paragraphs[0]]).trim();
              const guidance = blocksToPlainText(paragraphs.slice(1)).trim();
              const width = Number(cell.attrs?.colwidth?.[0] ?? 150);

              return { title, guidance, width };
          })
        : defaultHeaders.value;

const initialRows = (table?.content ?? []).slice(1);
const rows = ref<SheetCellBlocks[][]>(
    initialRows.map((row) => {
        const cells = row.content ?? [];

        return headers.map((_header, index) => normalizeCellBlocks(cells[index]?.content));
    }),
);
const rowBlockIds = ref<string[]>(
    initialRows.map((row) => {
        const existing = row.attrs?.blockId;

        return typeof existing === 'string' && existing.length >= 6 ? existing : newBlockId();
    }),
);

if (rows.value.length === 0) {
    rows.value = Array.from({ length: 5 }, () => headers.map(() => [emptyParagraph()]));
    rowBlockIds.value = Array.from({ length: 5 }, () => newBlockId());
}

const rowsCount = computed(() => rows.value.length);
const savedWidths = headers.map((header) => (Number.isFinite(header.width) ? header.width : 150));
const usesDefaultWidths =
    savedWidths.every((width) => width === 150) ||
    legacyColumnPresetSets.some((presets) => headers.length === presets.length && savedWidths.every((width, index) => width === presets[index]));
const columnWidths = ref<number[]>(
    headers.map((header, index) => {
        const width = Number.isFinite(header.width) ? header.width : 150;

        return usesDefaultWidths && headers.length === columnPresets.length ? (columnPresets[index] ?? width) : width;
    }),
);
const tableMinWidth = computed(() => 40 + columnWidths.value.reduce((total, width) => total + width, 0));
const priorityOptions = ['High Priority', 'Medium Priority', 'Low Priority'];
const cellRefs = new Map<string, HTMLElement | FocusableCell>();
const richEditors = new Map<string, RichCellHandle>();
const activeCell = ref<ActiveCell | null>(null);
const formatState = ref<SheetFormatState>(defaultSheetFormatState());
const rowCountInput = ref(1);

function setCellRef(el: HTMLElement | FocusableCell | null, rowIndex: number, colIndex: number) {
    if (el) {
        cellRefs.set(`${rowIndex}:${colIndex}`, el);
    } else {
        cellRefs.delete(`${rowIndex}:${colIndex}`);
    }
}

function setRichEditorRef(rowIndex: number, colIndex: number, el: RichCellHandle | null) {
    const key = `${rowIndex}:${colIndex}`;

    if (el) {
        richEditors.set(key, el as unknown as RichCellHandle);
    } else {
        richEditors.delete(key);
    }
}

function focusCell(rowIndex: number, colIndex: number) {
    const target = cellRefs.get(`${rowIndex}:${colIndex}`);

    if (target instanceof HTMLElement) {
        target.focus();
    } else {
        target?.focus();
    }
}

function isActiveCell(rowIndex: number, colIndex: number): boolean {
    return activeCell.value?.row === rowIndex && activeCell.value?.col === colIndex;
}

function activateRichCell(rowIndex: number, colIndex: number) {
    if (isActiveCell(rowIndex, colIndex)) {
        return;
    }

    activeCell.value = { row: rowIndex, col: colIndex };
    formatState.value = defaultSheetFormatState();
}

function clearActiveCell() {
    if (!activeCell.value) {
        return;
    }

    activeCell.value = null;
    formatState.value = defaultSheetFormatState();
}

function activeRichEditor(): RichCellHandle | null {
    if (!activeCell.value) {
        return null;
    }

    return richEditors.get(`${activeCell.value.row}:${activeCell.value.col}`) ?? null;
}

function runFormatCommand(command: FormatCommand) {
    activeRichEditor()?.[command]();
}

function onCellFormatState(state: SheetFormatState) {
    formatState.value = state;
}

function moveCell(rowIndex: number, colIndex: number, direction: 1 | -1) {
    const columnCount = headers.length;

    if (columnCount === 0) {
        return;
    }

    const nextIndex = rowIndex * columnCount + colIndex + direction;
    const totalCells = rows.value.length * columnCount;

    if (nextIndex < 0 || nextIndex >= totalCells) {
        return;
    }

    const nextRow = Math.floor(nextIndex / columnCount);
    const nextCol = nextIndex % columnCount;

    if (isRichSheetColumn(nextCol)) {
        activateRichCell(nextRow, nextCol);

        return;
    }

    clearActiveCell();
    nextTick(() => focusCell(nextRow, nextCol));
}

function onInactiveRichKeydown(event: KeyboardEvent, rowIndex: number, colIndex: number) {
    if (event.key === 'Tab') {
        event.preventDefault();
        moveCell(rowIndex, colIndex, event.shiftKey ? -1 : 1);

        return;
    }

    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        activateRichCell(rowIndex, colIndex);
    }
}

function cellBlocks(rowIndex: number, colIndex: number): SheetCellBlocks {
    return rows.value[rowIndex]?.[colIndex] ?? [emptyParagraph()];
}

function cellText(rowIndex: number, colIndex: number): string {
    return blocksToPlainText(cellBlocks(rowIndex, colIndex));
}

function cellSingleLine(rowIndex: number, colIndex: number): string {
    return cellText(rowIndex, colIndex)
        .replace(/\s*\n+\s*/g, ' ')
        .trim();
}

function updateCellBlocks(rowIndex: number, colIndex: number, blocks: SheetCellBlocks) {
    rows.value[rowIndex][colIndex] = normalizeCellBlocks(blocks);
    syncContent();
}

function updateCellValue(rowIndex: number, colIndex: number, value: string) {
    updateCellBlocks(rowIndex, colIndex, plainTextToBlocks(value));
}

function onCellKeydown(event: KeyboardEvent, rowIndex: number, colIndex: number) {
    if (event.key !== 'Enter' || event.shiftKey) {
        return;
    }

    event.preventDefault();

    if (rowIndex + 1 >= rows.value.length) {
        addRow();
    }

    nextTick(() => focusCell(rowIndex + 1, colIndex));
}

function headerRowNode(): TableRowNode {
    if (existingHeaderRow) {
        return JSON.parse(JSON.stringify(existingHeaderRow)) as TableRowNode;
    }

    return {
        type: 'tableRow',
        content: defaultHeaders.value.map((header) => ({
            type: 'tableHeader',
            attrs: { colwidth: [header.width] },
            content: [
                { type: 'paragraph', content: [{ type: 'text', text: header.title }] },
                ...(header.guidance
                    ? [
                          {
                              type: 'paragraph',
                              content: [{ type: 'text', marks: [{ type: 'italic' }], text: header.guidance }],
                          },
                      ]
                    : []),
            ],
        })),
    };
}

function syncContent() {
    const content = JSON.parse(JSON.stringify(props.modelValue)) as JSONContent & { content?: JSONContent[] };
    const header = headerRowNode();
    header.content = header.content?.map((cell, index) => ({
        ...cell,
        attrs: { ...(cell.attrs ?? {}), colwidth: [columnWidths.value[index] ?? 150] },
    }));

    const dataRows: TableRowNode[] = rows.value.map((row, rowIndex) => ({
        type: 'tableRow',
        attrs: { blockId: rowBlockIds.value[rowIndex] ?? newBlockId() },
        content: row.map((blocks, index) => ({
            type: 'tableCell',
            attrs: { colwidth: [columnWidths.value[index] ?? 150] },
            content: normalizeCellBlocks(blocks),
        })),
    }));

    const tableNode: TableNode = {
        type: 'table',
        content: [header, ...dataRows],
    };

    const tableIndex = (content.content ?? []).findIndex((node) => node.type === 'table');

    if (tableIndex >= 0) {
        content.content![tableIndex] = tableNode as unknown as JSONContent;
    } else {
        content.content = [...(content.content ?? []), tableNode as unknown as JSONContent];
    }

    emit('update:modelValue', content);
}

let resizeStartX = 0;
let resizeStartWidth = 0;
let resizeIndex = 0;

function startResize(index: number, event: MouseEvent) {
    resizeIndex = index;
    resizeStartX = event.clientX;
    resizeStartWidth = columnWidths.value[index] ?? 150;

    window.addEventListener('mousemove', onResizeMove);
    window.addEventListener('mouseup', onResizeEnd);
    event.preventDefault();
}

function onResizeMove(event: MouseEvent) {
    columnWidths.value = columnWidths.value.map((width, index) =>
        index === resizeIndex ? Math.max(100, resizeStartWidth + event.clientX - resizeStartX) : width,
    );
}

function onResizeEnd() {
    window.removeEventListener('mousemove', onResizeMove);
    window.removeEventListener('mouseup', onResizeEnd);
    syncContent();
}

function addRow(count = 1): number {
    const normalizedCount = Math.min(50, Math.max(1, Math.floor(Number(count) || 1)));
    const firstNewRow = rows.value.length;

    rows.value = [...rows.value, ...Array.from({ length: normalizedCount }, () => headers.map(() => [emptyParagraph()]))];
    rowBlockIds.value = [...rowBlockIds.value, ...Array.from({ length: normalizedCount }, () => newBlockId())];
    syncContent();

    return firstNewRow;
}

function addRowsFromInput(): void {
    addRow(rowCountInput.value);
    rowCountInput.value = 1;
}

function addRowAndFocus(): void {
    const newRowIndex = addRow(1);

    nextTick(() => focusCell(newRowIndex, 0));
}

function removeRow() {
    if (rows.value.length <= 1) {
        return;
    }

    rows.value = rows.value.slice(0, -1);
    rowBlockIds.value = rowBlockIds.value.slice(0, -1);
    clearActiveCell();
    syncContent();
}

function columnLetter(index: number): string {
    return String.fromCharCode(65 + index);
}
</script>

<template>
    <div class="bg-card text-foreground">
        <div class="flex flex-wrap items-center justify-between gap-2 border-y border-border bg-muted/50 px-3 py-2">
            <p class="text-xs text-muted-foreground">{{ t('minutes.sheetHint') }} · {{ t('minutes.sheetPicHint') }}</p>
            <div class="flex items-center gap-2">
                <span class="text-xs tabular-nums text-muted-foreground">{{ t('minutes.rows', { n: rowsCount }) }}</span>
                <label for="sheet-row-count" class="sr-only">{{ t('minutes.rowCountAria') }}</label>
                <input
                    id="sheet-row-count"
                    v-model.number="rowCountInput"
                    type="number"
                    min="1"
                    max="50"
                    inputmode="numeric"
                    class="h-8 w-16 rounded-md border border-input bg-card px-2 text-center text-xs text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-label="t('minutes.rowCountAria')"
                />
                <Button type="button" size="sm" variant="outline" @click="addRowsFromInput">
                    <Plus class="size-3.5" />
                    {{ t('minutes.addRows') }}
                </Button>
                <Button type="button" size="sm" variant="ghost" :disabled="rowsCount <= 1" @click="removeRow">
                    <Minus class="size-3.5" />
                    {{ t('minutes.removeRow') }}
                </Button>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-1 border-b border-border bg-card px-3 py-1.5"
            role="toolbar"
            :aria-label="t('minutes.sheetFormatAria')"
        >
            <span class="mr-1 text-[11px] font-medium text-muted-foreground">{{ t('minutes.sheetFormatLabel') }}</span>
            <Button
                type="button"
                :variant="formatState.bold ? 'secondary' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.bold')"
                :aria-pressed="formatState.bold"
                :disabled="!activeCell"
                @mousedown.prevent
                @click="runFormatCommand('toggleBold')"
            >
                <Bold />
            </Button>
            <Button
                type="button"
                :variant="formatState.italic ? 'secondary' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.italic')"
                :aria-pressed="formatState.italic"
                :disabled="!activeCell"
                @mousedown.prevent
                @click="runFormatCommand('toggleItalic')"
            >
                <Italic />
            </Button>
            <Button
                type="button"
                :variant="formatState.bulletList ? 'secondary' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.bulletList')"
                :aria-pressed="formatState.bulletList"
                :disabled="!activeCell"
                @mousedown.prevent
                @click="runFormatCommand('toggleBulletList')"
            >
                <List />
            </Button>
            <Button
                type="button"
                :variant="formatState.orderedList ? 'secondary' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.orderedList')"
                :aria-pressed="formatState.orderedList"
                :disabled="!activeCell"
                @mousedown.prevent
                @click="runFormatCommand('toggleOrderedList')"
            >
                <ListOrdered />
            </Button>
            <Button
                type="button"
                :variant="formatState.taskList ? 'secondary' : 'ghost'"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.taskList')"
                :aria-pressed="formatState.taskList"
                :disabled="!activeCell"
                @mousedown.prevent
                @click="runFormatCommand('toggleTaskList')"
            >
                <ListTodo />
            </Button>
            <span class="mx-1 h-5 w-px bg-border" aria-hidden="true"></span>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.undo')"
                :disabled="!activeCell || !formatState.canUndo"
                @mousedown.prevent
                @click="runFormatCommand('undo')"
            >
                <Undo2 />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-8"
                :aria-label="t('editor.toolbar.redo')"
                :disabled="!activeCell || !formatState.canRedo"
                @mousedown.prevent
                @click="runFormatCommand('redo')"
            >
                <Redo2 />
            </Button>
            <span class="ml-auto hidden text-[11px] text-muted-foreground md:inline">{{ t('minutes.sheetFormatHint') }}</span>
        </div>

        <div class="overflow-auto">
            <table class="w-full table-fixed border-collapse text-sm" :style="{ minWidth: `${tableMinWidth}px` }">
                <colgroup>
                    <col style="width: 40px" />
                    <col v-for="(_header, index) in headers" :key="`col-${index}`" :style="{ width: `${columnWidths[index] ?? 150}px` }" />
                </colgroup>
                <thead class="sticky top-0 z-10">
                    <tr>
                        <th class="w-10 border border-border bg-muted p-1 text-[10px] font-medium text-muted-foreground"></th>
                        <th
                            v-for="(_header, index) in headers"
                            :key="`letter-${index}`"
                            class="relative border border-border bg-muted px-2 py-1 text-center text-[11px] font-medium text-muted-foreground"
                        >
                            {{ columnLetter(index) }}
                            <span
                                class="absolute right-0 top-0 z-20 h-full w-1.5 cursor-col-resize select-none hover:bg-primary/30"
                                aria-hidden="true"
                                @mousedown.prevent="startResize(index, $event)"
                            ></span>
                        </th>
                    </tr>
                    <tr>
                        <th class="border border-border bg-muted px-1 py-2 text-center text-[11px] font-medium text-muted-foreground">1</th>
                        <th
                            v-for="(header, index) in headers"
                            :key="`header-${index}`"
                            class="border border-border bg-warning-soft/70 p-2 text-center align-top"
                        >
                            <p class="text-xs font-semibold leading-4 text-foreground">{{ header.title }}</p>
                            <p v-if="header.guidance" class="mt-1 text-[11px] font-normal italic leading-4 text-muted-foreground">
                                {{ header.guidance }}
                            </p>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, rowIndex) in rows" :key="`row-${rowIndex}`">
                        <th class="border border-border bg-muted px-1 py-2 text-center text-[11px] font-medium text-muted-foreground">
                            {{ rowIndex + 2 }}
                        </th>
                        <td v-for="(cell, colIndex) in row" :key="`cell-${rowIndex}-${colIndex}`" class="border border-border p-0 align-top">
                            <select
                                v-if="colIndex === 3"
                                :value="cellSingleLine(rowIndex, colIndex)"
                                class="block min-h-20 w-full border-0 bg-transparent p-2 text-sm leading-6 text-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary"
                                :aria-label="t('minutes.priorityAria')"
                                @focus="clearActiveCell"
                                @change="updateCellValue(rowIndex, colIndex, ($event.target as HTMLSelectElement).value)"
                            >
                                <option value="">—</option>
                                <option v-for="option in priorityOptions" :key="option" :value="option">{{ option }}</option>
                                <option
                                    v-if="cellSingleLine(rowIndex, colIndex) && !priorityOptions.includes(cellSingleLine(rowIndex, colIndex))"
                                    :value="cellSingleLine(rowIndex, colIndex)"
                                >
                                    {{ cellSingleLine(rowIndex, colIndex) }}
                                </option>
                            </select>
                            <SheetDivisionCell
                                v-else-if="colIndex === 4"
                                :ref="(el) => setCellRef(el as unknown as FocusableCell | null, rowIndex, colIndex)"
                                :model-value="cellSingleLine(rowIndex, colIndex)"
                                :divisions="props.divisions"
                                :placeholder="t('minutes.divisionPlaceholder')"
                                :aria-label="headers[colIndex]?.title ?? 'Divisi'"
                                @focus="clearActiveCell"
                                @update:model-value="updateCellValue(rowIndex, colIndex, $event)"
                            />
                            <input
                                v-else-if="colIndex === 6"
                                :ref="(el) => setCellRef(el as HTMLElement | null, rowIndex, colIndex)"
                                type="date"
                                :value="cellSingleLine(rowIndex, colIndex)"
                                class="block min-h-20 w-full border-0 bg-transparent p-2 text-sm leading-6 text-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary"
                                :aria-label="headers[colIndex]?.title ?? 'Deadline'"
                                @focus="clearActiveCell"
                                @input="updateCellValue(rowIndex, colIndex, ($event.target as HTMLInputElement).value)"
                            />
                            <SheetPicCell
                                v-else-if="colIndex === 5"
                                :ref="(el) => setCellRef(el as unknown as FocusableCell | null, rowIndex, colIndex)"
                                :model-value="cellSingleLine(rowIndex, colIndex)"
                                :users="props.users"
                                :placeholder="t('minutes.picPlaceholder')"
                                :aria-label="headers[colIndex]?.title ?? 'PIC'"
                                @focus="clearActiveCell"
                                @update:model-value="updateCellValue(rowIndex, colIndex, $event)"
                            />
                            <SheetRichTextCell
                                v-else-if="isRichSheetColumn(colIndex) && isActiveCell(rowIndex, colIndex)"
                                :ref="(el) => setRichEditorRef(rowIndex, colIndex, el as RichCellHandle | null)"
                                :model-value="cell"
                                :aria-label="headers[colIndex]?.title"
                                :placeholder="t('minutes.cellPlaceholder', { column: headers[colIndex]?.title ?? '' })"
                                @update:model-value="updateCellBlocks(rowIndex, colIndex, $event)"
                                @state="onCellFormatState"
                                @navigate="(direction) => moveCell(rowIndex, colIndex, direction)"
                            />
                            <div
                                v-else-if="isRichSheetColumn(colIndex)"
                                :ref="(el) => setCellRef(el as HTMLElement | null, rowIndex, colIndex)"
                                tabindex="0"
                                role="textbox"
                                aria-multiline="true"
                                :aria-label="headers[colIndex]?.title"
                                class="min-h-20 w-full cursor-text p-2 text-sm leading-6 text-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary"
                                @focus="activateRichCell(rowIndex, colIndex)"
                                @click="activateRichCell(rowIndex, colIndex)"
                                @keydown="onInactiveRichKeydown($event, rowIndex, colIndex)"
                            >
                                <div v-if="hasCellContent(cell)" class="sheet-rich-content" v-html="renderCellHtml(cell)"></div>
                                <span v-else class="text-subtle-foreground">{{
                                    t('minutes.cellPlaceholder', { column: headers[colIndex]?.title ?? '' })
                                }}</span>
                            </div>
                            <textarea
                                v-else
                                :ref="(el) => setCellRef(el as HTMLElement | null, rowIndex, colIndex)"
                                :value="cellText(rowIndex, colIndex)"
                                rows="2"
                                class="block min-h-20 w-full resize-none border-0 bg-transparent p-2 text-sm leading-6 text-foreground placeholder:text-subtle-foreground focus:bg-primary/5 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary"
                                :aria-label="headers[colIndex]?.title"
                                @focus="clearActiveCell"
                                @input="updateCellValue(rowIndex, colIndex, ($event.target as HTMLTextAreaElement).value)"
                                @keydown="onCellKeydown($event, rowIndex, colIndex)"
                            />
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th class="border border-border bg-muted px-1 py-2" aria-hidden="true"></th>
                        <td :colspan="headers.length" class="border border-border bg-muted/30 p-1">
                            <div class="flex justify-end">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="t('minutes.addOneRowAria')"
                                    :title="t('minutes.addOneRowAria')"
                                    @click="addRowAndFocus"
                                >
                                    <Plus class="size-4" aria-hidden="true" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</template>
