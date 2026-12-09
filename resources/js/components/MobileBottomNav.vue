<script setup lang="ts">
import MobileMoreSheet from '@/components/MobileMoreSheet.vue';
import type { SharedData } from '@/types';
import { can } from '@/lib/permissions';
import { Link, usePage } from '@inertiajs/vue3';
import { FileText, LayoutGrid, ListChecks, Menu, StickyNote } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage<SharedData>();
const { t } = useI18n();

const moreOpen = ref(false);
const unread = computed(() => page.props.notifications?.unread ?? 0);
const permissions = computed(() => page.props.auth.user?.permissions);

const items = computed(() => [
    { key: 'dashboard', title: t('nav.dashboard'), url: '/dashboard', icon: LayoutGrid },
    { key: 'documents', title: t('nav.documents'), url: '/notulen', icon: FileText },
    { key: 'tasks', title: t('nav.tasks'), url: '/tugas', icon: ListChecks },
    ...(can(permissions.value, 'quick_notes.create') ? [{ key: 'quickNotes', title: t('nav.shortQuickNotes'), url: '/quick-notes', icon: StickyNote }] : []),
]);

const morePaths = ['/terkait-saya', '/topik', '/notifikasi', '/settings', '/admin'];
const currentPath = computed(() => page.url.split('?')[0]);
const moreActive = computed(() => morePaths.some((path) => currentPath.value === path || currentPath.value.startsWith(`${path}/`)));

function isActive(url: string): boolean {
    const path = currentPath.value;

    return path === url || (url !== '/dashboard' && path.startsWith(`${url}/`));
}
</script>

<template>
    <nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border/80 bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden"
        :aria-label="t('nav.workspace')"
    >
        <div class="mx-auto grid h-16 max-w-lg grid-cols-5 items-center px-1.5">
            <Link
                v-for="item in items"
                :key="item.key"
                :href="item.url"
                class="relative flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-lg px-1 text-[11px] font-medium transition-colors duration-fast active:bg-accent/60"
                :class="isActive(item.url) ? 'text-primary' : 'text-muted-foreground'"
                :aria-current="isActive(item.url) ? 'page' : undefined"
            >
                <span v-if="isActive(item.url)" class="absolute inset-x-3 top-0 h-0.5 rounded-full bg-primary" aria-hidden="true" />
                <component :is="item.icon" class="size-[22px]" aria-hidden="true" />
                <span class="max-w-full truncate">{{ item.title }}</span>
            </Link>

            <button
                type="button"
                class="relative flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-lg px-1 text-[11px] font-medium transition-colors duration-fast active:bg-accent/60"
                :class="moreActive || moreOpen ? 'text-primary' : 'text-muted-foreground'"
                :aria-expanded="moreOpen"
                aria-haspopup="dialog"
                @click="moreOpen = true"
            >
                <span v-if="moreActive" class="absolute inset-x-3 top-0 h-0.5 rounded-full bg-primary" aria-hidden="true" />
                <Menu class="size-[22px]" aria-hidden="true" />
                <span class="max-w-full truncate">{{ t('nav.more') }}</span>
                <span
                    v-if="unread > 0"
                    class="absolute right-2 top-1 min-w-4 rounded-full bg-primary px-1 text-center text-[9px] font-semibold leading-4 text-primary-foreground"
                >
                    {{ unread }}
                </span>
            </button>
        </div>
    </nav>

    <MobileMoreSheet v-model:open="moreOpen" />
</template>
