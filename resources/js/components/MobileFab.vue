<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { can } from '@/lib/permissions';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { FileText, Plus, StickyNote } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage<SharedData>();
const { t } = useI18n();

const actionsOpen = ref(false);
const currentPath = computed(() => page.url.split('?')[0]);
const permissions = computed(() => page.props.auth.user?.permissions);
const canCreateMeeting = computed(() => page.props.auth.user?.can_write_minutes === true);
const canCreateQuickNote = computed(() => can(permissions.value, 'quick_notes.create'));

const mode = computed<'dashboard' | 'meetings' | 'quick-notes' | null>(() => {
    if (currentPath.value === '/dashboard') return 'dashboard';
    if (currentPath.value === '/notulen') return 'meetings';
    if (currentPath.value === '/quick-notes') return 'quick-notes';

    return null;
});

const canOpenCreate = computed(() => {
    if (mode.value === 'dashboard') return canCreateMeeting.value || canCreateQuickNote.value;
    if (mode.value === 'meetings') return canCreateMeeting.value;
    if (mode.value === 'quick-notes') return canCreateQuickNote.value;

    return false;
});

const quickNoteHref = computed(() => route('quick-notes.create'));
const meetingHref = computed(() => route('meetings.create'));

function open() {
    if (mode.value === 'dashboard') {
        actionsOpen.value = true;
        return;
    }

    if (mode.value === 'meetings') {
        router.visit(meetingHref.value);
        return;
    }

    if (mode.value === 'quick-notes') {
        router.visit(quickNoteHref.value);
    }
}
</script>

<template>
    <template v-if="mode && canOpenCreate">
        <button
            type="button"
            class="fixed bottom-[calc(4rem+env(safe-area-inset-bottom)+1rem)] right-4 z-30 flex size-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-popover transition-transform duration-fast active:scale-95 md:hidden"
            :aria-label="t('common.create')"
            @click="open"
        >
            <Plus class="size-6" aria-hidden="true" />
        </button>

        <Sheet v-model:open="actionsOpen">
            <SheetContent side="bottom" class="rounded-t-3xl border-border/80 p-0 pb-[calc(1rem+env(safe-area-inset-bottom))] sm:mx-auto sm:max-w-lg">
                <div class="mx-auto mt-2.5 h-1 w-10 rounded-full bg-border" aria-hidden="true" />
                <SheetHeader class="px-5 pb-2 pt-3 text-left">
                    <SheetTitle>{{ t('common.create') }}</SheetTitle>
                    <SheetDescription class="sr-only">{{ t('nav.workspace') }}</SheetDescription>
                </SheetHeader>

                <div class="space-y-1 px-3">
                    <Link
                        v-if="canCreateQuickNote"
                        :href="quickNoteHref"
                        class="flex min-h-14 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors duration-fast active:bg-accent"
                        @click="actionsOpen = false"
                    >
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <StickyNote class="size-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block">{{ t('dashboard.newNote') }}</span>
                            <span class="block text-xs font-normal text-muted-foreground">{{ t('nav.quickNotes') }}</span>
                        </span>
                    </Link>

                    <Link
                        v-if="canCreateMeeting"
                        :href="meetingHref"
                        class="flex min-h-14 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors duration-fast active:bg-accent"
                        @click="actionsOpen = false"
                    >
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <FileText class="size-5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block">{{ t('dashboard.newMeeting') }}</span>
                            <span class="block text-xs font-normal text-muted-foreground">{{ t('nav.documents') }}</span>
                        </span>
                    </Link>
                </div>
            </SheetContent>
        </Sheet>
    </template>
</template>
