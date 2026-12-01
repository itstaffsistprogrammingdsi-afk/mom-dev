<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { useToast } from '@/composables/useToast';
import { flattenTrackoBoards, type TrackoBoard } from '@/lib/tracko';
import { type ActionItem } from '@/types';
import { router } from '@inertiajs/vue3';
import { Check, ExternalLink, Loader2, Send } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface TrackoResponse {
    message?: string;
    data?: {
        tracko_board_name?: string | null;
        assignee_matched?: boolean;
    };
}

const { t } = useI18n();

const props = withDefaults(
    defineProps<{
        task: ActionItem;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const open = ref(false);
const loaded = ref(false);
const loading = ref(false);
const submitting = ref(false);
const error = ref<string | null>(null);
const boards = ref<TrackoBoard[]>([]);
const search = ref('');
const selectedBoardId = ref('');
const assignPic = ref(true);
const toast = useToast();

const canAssignPic = computed(() => Boolean(props.task.pic));
const hasTrackoLink = computed(() => Boolean(props.task.tracko_card_id));

const filteredBoards = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();

    if (!term) {
        return boards.value;
    }

    return boards.value.filter((board) => `${board.workspace_name} ${board.campaign_name} ${board.board_name}`.toLocaleLowerCase().includes(term));
});

watch(open, (value) => {
    if (value && !loaded.value) {
        void loadBoards();
    }
});

watch(filteredBoards, (value) => {
    if (value.length === 0) {
        selectedBoardId.value = '';
        return;
    }

    if (!value.some((board) => board.board_id === selectedBoardId.value)) {
        selectedBoardId.value = value[0].board_id;
    }
});

async function loadBoards() {
    loading.value = true;
    error.value = null;

    try {
        const response = await fetch(route('tracko.boards'), {
            headers: {
                Accept: 'application/json',
            },
        });
        const payload = (await response.json().catch(() => ({}))) as { data?: unknown; message?: string };

        if (!response.ok) {
            throw new Error(payload.message ?? t('tracko.loadFailed'));
        }

        boards.value = flattenTrackoBoards(payload.data);
        loaded.value = true;
        assignPic.value = canAssignPic.value;

        const remembered = window.localStorage.getItem('mom.tracko.board');
        selectedBoardId.value =
            remembered && boards.value.some((board) => board.board_id === remembered) ? remembered : (boards.value[0]?.board_id ?? '');
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Daftar board Tracko gagal dimuat.';
    } finally {
        loading.value = false;
    }
}

async function submit() {
    if (!selectedBoardId.value || submitting.value) {
        return;
    }

    submitting.value = true;
    error.value = null;

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    try {
        const response = await fetch(route('action-items.tracko.store', props.task.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                board_id: selectedBoardId.value,
                assign_pic: assignPic.value,
            }),
        });
        const payload = (await response.json().catch(() => ({}))) as TrackoResponse;

        if (!response.ok) {
            throw new Error(payload.message ?? t('tracko.sendItemFailed'));
        }

        window.localStorage.setItem('mom.tracko.board', selectedBoardId.value);
        open.value = false;

        const boardName = payload.data?.tracko_board_name;
        const assigneeMissing = canAssignPic.value && assignPic.value && payload.data?.assignee_matched === false;

        toast.success(
            t('tracko.sent'),
            [
                boardName ? t('tracko.cardCreated', { board: boardName }) : t('tracko.cardCreatedPlain'),
                assigneeMissing ? t('tracko.assigneeMissing') : null,
            ]
                .filter(Boolean)
                .join(' '),
        );

        router.reload();
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : t('tracko.sendItemFailed');
        toast.error(t('tracko.sendFailed'), error.value);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Button v-if="props.task.tracko_card_url" as-child variant="outline" size="sm" class="h-8">
        <a :href="props.task.tracko_card_url" target="_blank" rel="noopener noreferrer" :title="props.task.tracko_board_name ?? t('tracko.open')">
            <ExternalLink class="size-3.5" aria-hidden="true" />
            {{ t('tracko.inTracko') }}
        </a>
    </Button>
    <span
        v-else-if="hasTrackoLink"
        class="inline-flex h-8 items-center gap-1.5 rounded-md border border-border bg-muted px-3 text-xs font-medium text-muted-foreground"
    >
        <Check class="size-3.5" aria-hidden="true" />
        {{ t('tracko.inTracko') }}
    </span>
    <Button v-else variant="outline" size="sm" class="h-8" :aria-label="props.compact ? t('tracko.assignAria') : undefined" @click="open = true">
        <Send class="size-3.5" aria-hidden="true" />
        {{ props.compact ? t('tracko.tracko') : t('tracko.assignTitle') }}
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ t('tracko.assignTitle') }}</DialogTitle>
                <DialogDescription>{{ props.task.title }}</DialogDescription>
            </DialogHeader>

            <div v-if="loading" class="flex items-center gap-2 py-4 text-sm text-muted-foreground">
                <Loader2 class="size-4 animate-spin" aria-hidden="true" />
                {{ t('tracko.loading') }}
            </div>

            <div v-else class="space-y-4">
                <div
                    v-if="error"
                    class="space-y-2 rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-sm text-destructive-strong"
                >
                    <p>{{ error }}</p>
                    <Button variant="outline" size="sm" type="button" @click="loadBoards">{{ t('tracko.retry') }}</Button>
                </div>

                <template v-if="boards.length > 0">
                    <div class="space-y-1.5">
                        <label for="tracko-board-search" class="text-sm font-medium">{{ t('tracko.searchBoard') }}</label>
                        <Input id="tracko-board-search" v-model="search" :placeholder="t('tracko.searchPlaceholder')" />
                    </div>

                    <div class="space-y-1.5">
                        <label for="tracko-board" class="text-sm font-medium">{{ t('tracko.targetBoard') }}</label>
                        <Select id="tracko-board" v-model="selectedBoardId">
                            <option value="" disabled>{{ t('tracko.chooseBoard') }}</option>
                            <option v-for="board in filteredBoards" :key="board.board_id" :value="board.board_id">
                                {{ board.workspace_name }} · {{ board.campaign_name }} · {{ board.board_name }}
                            </option>
                        </Select>
                        <p v-if="filteredBoards.length === 0" class="text-xs text-muted-foreground">{{ t('tracko.noBoardMatch') }}</p>
                    </div>

                    <label class="flex items-start gap-2 rounded-md border border-border bg-muted/20 px-3 py-2.5 text-sm">
                        <input
                            v-model="assignPic"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-input accent-primary"
                            :disabled="!canAssignPic"
                        />
                        <span>
                            {{ t('tracko.assignPic') }}
                            <span class="block text-xs text-muted-foreground">
                                {{ props.task.pic?.name ?? t('tracko.noPic') }}
                            </span>
                        </span>
                    </label>
                </template>

                <p v-else-if="!error" class="rounded-md border border-dashed border-border p-4 text-sm text-muted-foreground">
                    {{ t('tracko.noBoards') }}
                </p>
            </div>

            <DialogFooter>
                <Button variant="ghost" type="button" @click="open = false">{{ t('tracko.cancel') }}</Button>
                <Button type="button" :disabled="!selectedBoardId || submitting" :loading="submitting" @click="submit">
                    <Send v-if="!submitting" class="size-4" aria-hidden="true" />
                    {{ t('tracko.assign') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
