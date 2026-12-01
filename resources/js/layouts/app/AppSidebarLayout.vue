<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import MeetGoWidget from '@/components/MeetGoWidget.vue';
import MobileBottomNav from '@/components/MobileBottomNav.vue';
import MobileFab from '@/components/MobileFab.vue';
import PwaInstallPrompt from '@/components/PwaInstallPrompt.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[110] focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-foreground focus:shadow-popover focus:outline-none focus:ring-2 focus:ring-ring"
        >
            Lewati ke konten utama
        </a>
        <AppSidebar />
        <AppContent variant="sidebar">
            <AppSidebarHeader :breadcrumbs="props.breadcrumbs" />
            <div class="page-enter pb-20 md:pb-0">
                <slot />
            </div>
        </AppContent>
        <MobileFab />
        <MobileBottomNav />
        <PwaInstallPrompt />
        <MeetGoWidget />
    </AppShell>
</template>
