<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { useToast } from '@/composables/useToast';
import { flattenTrackoBoards, type TrackoBoard } from '@/lib/tracko';
import { type ActionItem, type Meeting } from '@/types';
import { router } from '@inertiajs/vue3';
import { AlertTriangle, Loader2, Send } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface TrackoAttachment {
    id: number;
    original_name: string;
    kind: string;
    size: number | null;
    url: string | null;
}

type TrackoMeeting = Meeting & {
    attachments: TrackoAttachment[];
    action_items: ActionItem[];
};

const props = defineProps<{
    meeting: TrackoMeeting;
    open: boolean;
}>();

const emit = defineEmits<{
    (event: 'update:open', value: boolean): void;
}>();

const MAX_ATTACHMENT_BYTES = 11254 * 1024;

const loaded = ref(false);
const loading = ref(false);
const submitting = ref(false);
const error = ref<string | null>(null);
const boards = ref<TrackoBoard[]>([]);
const search = ref('');
const selectedBoardId = ref('');
const acknowledge = ref(false);
const toast = useToast();

const isRestricted = computed(() => props.meeting.confidentiality === 'restricted');

const actionItems = computed(() => props.meeting.action_items.filter((item) => ['new', 'in_progress'].includes(item.status)));

const attachments = computed(() => props.meeting.attachments);

const oversizedAttachments = computed(() =>
    attachments.value.filter((attachment) => attachment.kind !== 'link' && (attachment.size ?? 0) > MAX_ATTACHMENT_BYTES),
);

const filteredBoards = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();

    if (!term) {
        return boards.value;
    }

    return boards.value.filter((board) => `${board.workspace_name} ${board.campaign_name} ${board.board_name}`.toLocaleLowerCase().includes(term));
});

const canSubmit = computed(() => Boolean(selectedBoardId.value) && !loading.value && !submitting.value && (!isRestricted.value || acknowledge.value));

watch(
    () => props.open,
    (value) => {
        if (!value) {
            acknowledge.value = false;
            return;
        }

        error.value = null;

        if (!loaded.value) {
            void loadBoards();
        }
    },
);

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
            throw new Error(payload.message ?? 'Daftar board Tracko gagal dimuat.');
        }

        boards.value = flattenTrackoBoards(payload.data);
        loaded.value = true;

        const remembered = window.localStorage.getItem('mom.tracko.meeting.board');
        selectedBoardId.value =
            remembered && boards.value.some((board) => board.board_id === remembered) ? remembered : (boards.value[0]?.board_id ?? '');
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Daftar board Tracko gagal dimuat.';
    } finally {
        loading.value = false;
    }
}

async function submit() {
    if (!canSubmit.value) {
        return;
    }

    submitting.value = true;
    error.value = null;

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    try {
        const response = await fetch(route('meetings.tracko.store', props.meeting.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                board_id: selectedBoardId.value,
                acknowledge_confidentiality: acknowledge.value,
            }),
        });
        const payload = (await response.json().catch(() => ({}))) as { message?: string };

        if (!response.ok) {
            throw new Error(payload.message ?? 'Notulen gagal dikirim ke Tracko.');
        }

        window.localStorage.setItem('mom.tracko.meeting.board', selectedBoardId.value);
        emit('update:open', false);

        toast.success('Card dibuat di Tracko', 'Checklist dan lampiran sedang dikirim. Pantau statusnya di halaman notulen.');

        router.reload();
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : 'Notulen gagal dikirim ke Tracko.';
        toast.error('Gagal mengirim ke Tracko', error.value);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-xl">
            <DialogHeader>
                <DialogTitle>Jadikan task di Tracko</DialogTitle>
                <DialogDescription>{{ meeting.title }}</DialogDescription>
            </DialogHeader>

            <div v-if="loading" class="flex items-center gap-2 py-4 text-sm text-muted-foreground">
                <Loader2 class="size-4 animate-spin" aria-hidden="true" />
                Memuat board Tracko...
            </div>

            <div v-else class="space-y-4">
                <div
                    v-if="error"
                    class="space-y-2 rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-sm text-destructive-strong"
                >
                    <p>{{ error }}</p>
                    <Button variant="outline" size="sm" type="button" @click="loadBoards">Coba lagi</Button>
                </div>

                <template v-if="boards.length > 0">
                    <div class="space-y-1.5">
                        <label for="tracko-meeting-board-search" class="text-sm font-medium">Cari board</label>
                        <Input id="tracko-meeting-board-search" v-model="search" placeholder="Workspace, campaign, atau board" />
                    </div>

                    <div class="space-y-1.5">
                        <label for="tracko-meeting-board" class="text-sm font-medium">Board tujuan</label>
                        <Select id="tracko-meeting-board" v-model="selectedBoardId">
                            <option value="" disabled>Pilih board</option>
                            <option v-for="board in filteredBoards" :key="board.board_id" :value="board.board_id">
                                {{ board.workspace_name }} · {{ board.campaign_name }} · {{ board.board_name }}
                            </option>
                        </Select>
                        <p v-if="filteredBoards.length === 0" class="text-xs text-muted-foreground">Tidak ada board yang cocok dengan pencarian.</p>
                    </div>

                    <div class="space-y-2 rounded-md border border-border bg-muted/20 px-3 py-2.5 text-sm">
                        <p>
                            <span class="font-medium">{{ actionItems.length }}</span> action item aktif akan dibuat sebagai checklist.
                        </p>
                        <p>
                            <span class="font-medium">{{ attachments.length }}</span> lampiran akan dikirim sebagai brief attachment.
                        </p>
                        <p v-if="oversizedAttachments.length > 0" class="flex items-start gap-2 text-destructive-strong">
                            <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <span>
                                {{ oversizedAttachments.length }} file melebihi 11 MB dan akan dilewati:
                                {{ oversizedAttachments.map((attachment) => attachment.original_name).join(', ') }}
                            </span>
                        </p>
                    </div>

                    <label
                        v-if="isRestricted"
                        class="flex items-start gap-2 rounded-md border border-warning/30 bg-warning-soft px-3 py-2.5 text-sm text-warning-strong"
                    >
                        <input v-model="acknowledge" type="checkbox" class="mt-0.5 size-4 rounded border-input accent-primary" />
                        <span> Notulen ini bersifat terbatas. Saya memahami isi notulen dan lampiran akan dikirim ke Tracko. </span>
                    </label>
                </template>

                <p v-else-if="!error" class="rounded-md border border-dashed border-border p-4 text-sm text-muted-foreground">
                    Tidak ada board Tracko yang dapat Anda akses. Pastikan email akun Meet-Go sama dengan akun Tracko.
                </p>
            </div>

            <DialogFooter>
                <Button variant="ghost" type="button" @click="emit('update:open', false)">Batal</Button>
                <Button type="button" :disabled="!canSubmit" :loading="submitting" @click="submit">
                    <Send v-if="!submitting" class="size-4" aria-hidden="true" />
                    Jadikan task
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
