<script setup lang="ts">
import CommandPalette from '@/components/CommandPalette.vue';
import KeyboardShortcutsDialog from '@/components/KeyboardShortcutsDialog.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useUnreadNotifications } from '@/composables/useUnreadNotifications';
import type { BreadcrumbItemType, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, ChevronLeft, Keyboard, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItemType[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage<SharedData>();
const { t } = useI18n();
const { unread } = useUnreadNotifications();
const shortcutsOpen = ref(false);
const paletteOpen = ref(false);

const rootPaths = ['/dashboard', '/notulen', '/tugas', '/quick-notes'];
const currentPath = computed(() => page.url.split('?')[0]);
const showBack = computed(() => !rootPaths.includes(currentPath.value));
const title = computed(() => props.breadcrumbs.at(-1)?.title ?? 'Meet-Go');
const backHref = computed(() => {
    const parent = props.breadcrumbs.at(-2);

    return parent?.href ?? route('dashboard');
});

function goBack() {
    router.visit(backHref.value);
}
</script>

<template>
    <header
        class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-3 border-b border-border/70 bg-background/95 px-4 backdrop-blur-md md:h-16 md:px-6"
    >
        <div class="flex min-w-0 items-center gap-1.5 md:gap-3">
            <SidebarTrigger class="-ml-1 hidden size-9 rounded-md md:inline-flex" />

            <button
                v-if="showBack"
                type="button"
                class="-ml-1 inline-flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast active:bg-accent md:hidden"
                :aria-label="t('common.back')"
                @click="goBack"
            >
                <ChevronLeft class="size-5" aria-hidden="true" />
            </button>

            <span class="min-w-0 flex-1 truncate text-sm font-semibold md:hidden">{{ title }}</span>

            <template v-if="breadcrumbs.length > 0">
                <Breadcrumb class="hidden min-w-0 overflow-hidden md:block">
                    <BreadcrumbList class="flex-nowrap">
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem class="min-w-0">
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="max-w-[42vw] truncate lg:max-w-md">{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href" class="max-w-40 truncate">{{ item.title }}</BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>

        <div class="ml-auto flex items-center gap-1">
            <button
                type="button"
                class="hidden h-9 items-center gap-2 rounded-md border border-border/70 bg-card/60 px-3 text-xs text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 md:inline-flex"
                :aria-label="t('common.globalSearch')"
                @click="paletteOpen = true"
            >
                <Search class="size-3.5" aria-hidden="true" />
                <span>{{ t('common.search') }}</span>
                <kbd class="rounded border border-border bg-muted px-1 font-mono text-[10px]">Ctrl K</kbd>
            </button>

            <button
                type="button"
                class="inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 max-sm:size-11 md:hidden"
                :aria-label="t('common.globalSearch')"
                @click="paletteOpen = true"
            >
                <Search class="size-4" aria-hidden="true" />
            </button>

            <button
                type="button"
                class="hidden size-9 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 md:inline-flex"
                :aria-label="t('common.shortcuts')"
                @click="shortcutsOpen = true"
            >
                <Keyboard class="size-4" aria-hidden="true" />
            </button>

            <Link
                :href="route('notifications.index')"
                class="relative inline-flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors duration-fast ease-ui hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/40 max-sm:size-11"
                :aria-label="unread > 0 ? t('notifications.ariaUnread', { n: unread }) : t('nav.notifications')"
            >
                <Bell class="size-4" aria-hidden="true" />
                <span
                    v-if="unread > 0"
                    class="absolute -right-1 -top-1 min-w-4 rounded-full bg-primary px-1 text-center text-[10px] font-semibold leading-4 text-primary-foreground ring-2 ring-background"
                    aria-hidden="true"
                >
                    {{ unread > 99 ? '99+' : unread }}
                </span>
            </Link>

            <div class="hidden items-center gap-1 md:flex">
                <LocaleSwitcher />
                <ThemeToggle />
            </div>
        </div>

        <KeyboardShortcutsDialog v-model:open="shortcutsOpen" />
        <CommandPalette v-model:open="paletteOpen" />
    </header>
</template>
