<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { setLocale, supportedLocales, type Locale } from '@/i18n';
import { can } from '@/lib/permissions';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Building2,
    FileStack,
    Hash,
    Inbox,
    Languages,
    MapPin,
    Monitor,
    Moon,
    ScrollText,
    Settings,
    ShieldCheck,
    Sun,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    'update:open': [open: boolean];
}>();

const page = usePage<SharedData>();
const { t, locale } = useI18n();
const { appearance, updateAppearance } = useAppearance();

const user = computed(() => page.props.auth.user);
const unread = computed(() => page.props.notifications?.unread ?? 0);
const permissions = computed(() => user.value?.permissions);

const mainItems = computed(() => [
    { title: t('nav.related'), url: route('related.index'), icon: Inbox },
    { title: t('nav.topics'), url: route('topics.index'), icon: Hash },
    { title: t('nav.notifications'), url: route('notifications.index'), icon: Bell, badge: unread.value },
    { title: t('nav.settings'), url: route('profile.edit'), icon: Settings },
]);

const adminItems = computed(() => [
    ...(user.value?.is_super_admin ? [{ title: t('nav.branches'), url: route('admin.branches.index'), icon: Building2 }] : []),
    ...(can(permissions.value, 'admin.manage')
        ? [
              { title: t('nav.locations'), url: route('admin.locations.index'), icon: MapPin },
              { title: t('nav.divisions'), url: route('admin.divisions.index'), icon: Building2 },
              { title: t('nav.people'), url: route('admin.users.index'), icon: Users },
              { title: t('nav.manageTopics'), url: route('admin.topics.index'), icon: Hash },
              { title: t('nav.templates'), url: route('admin.templates.index'), icon: FileStack },
          ]
        : []),
    ...(can(permissions.value, 'admin.roles') ? [{ title: t('nav.roles'), url: route('admin.roles.index'), icon: ShieldCheck }] : []),
    ...(can(permissions.value, 'admin.audit') ? [{ title: t('nav.audit'), url: route('admin.system-logs.index'), icon: ScrollText }] : []),
]);

const isAdmin = computed(() => adminItems.value.length > 0);

const themes = computed(() => [
    { value: 'light' as const, label: t('theme.light'), icon: Sun },
    { value: 'dark' as const, label: t('theme.dark'), icon: Moon },
    { value: 'system' as const, label: t('theme.system'), icon: Monitor },
]);

function close() {
    emit('update:open', false);
}

async function changeLocale(value: Locale) {
    if (value === locale.value) {
        return;
    }

    await setLocale(value);

    if (page.props.auth?.user) {
        router.put(
            route('interface-preferences.update'),
            { locale: value },
            { preserveScroll: true, preserveState: false, onSuccess: () => window.location.reload() },
        );

        return;
    }

    window.location.reload();
}
</script>

<template>
    <Sheet :open="props.open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="bottom"
            class="max-h-[90dvh] rounded-t-3xl border-border/80 p-0 pb-[env(safe-area-inset-bottom)] sm:max-w-lg sm:rounded-t-3xl"
        >
            <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-border" aria-hidden="true" />

            <SheetHeader class="px-5 pb-1 pt-3 text-left">
                <SheetTitle>{{ t('nav.more') }}</SheetTitle>
                <SheetDescription class="sr-only">{{ t('nav.workspace') }}</SheetDescription>
            </SheetHeader>

            <div class="max-h-[calc(90dvh-8rem)] overflow-y-auto px-3 pb-5">
                <Link
                    :href="route('profile.edit')"
                    class="flex items-center gap-3 rounded-2xl bg-muted/55 px-3 py-3 transition-colors duration-fast active:bg-muted"
                    @click="close"
                >
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-secondary text-sm font-semibold text-secondary-foreground"
                    >
                        {{ getInitials(user?.name) }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ user?.name }}</span>
                        <span class="block truncate text-xs text-muted-foreground">
                            {{ user?.role_label }}<template v-if="user?.division"> · {{ user.division.name }}</template>
                        </span>
                    </span>
                </Link>

                <nav class="mt-3 space-y-0.5" :aria-label="t('nav.workspace')">
                    <Link
                        v-for="item in mainItems"
                        :key="item.url"
                        :href="item.url"
                        class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors duration-fast active:bg-accent"
                        @click="close"
                    >
                        <component :is="item.icon" class="size-5 text-muted-foreground" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ item.title }}</span>
                        <span
                            v-if="item.badge"
                            class="min-w-5 rounded-full bg-primary px-1.5 py-0.5 text-center text-[11px] font-semibold leading-4 text-primary-foreground"
                        >
                            {{ item.badge }}
                        </span>
                    </Link>
                </nav>

                <template v-if="isAdmin">
                    <p class="mt-4 px-3 pb-1 text-[11px] font-semibold text-muted-foreground">{{ t('nav.administration') }}</p>
                    <nav class="space-y-0.5" :aria-label="t('nav.administration')">
                        <Link
                            v-for="item in adminItems"
                            :key="item.url"
                            :href="item.url"
                            class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors duration-fast active:bg-accent"
                            @click="close"
                        >
                            <component :is="item.icon" class="size-5 text-muted-foreground" aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate">{{ item.title }}</span>
                        </Link>
                    </nav>
                </template>

                <p class="mt-4 px-3 pb-1 text-[11px] font-semibold text-muted-foreground">{{ t('nav.preferences') }}</p>

                <div class="rounded-xl border border-border/70 p-3">
                    <div class="flex items-center gap-2 text-sm font-medium">
                        <Sun class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ t('common.theme') }}
                    </div>
                    <div class="mt-2 grid grid-cols-3 gap-1.5" role="group" :aria-label="t('common.theme')">
                        <button
                            v-for="theme in themes"
                            :key="theme.value"
                            type="button"
                            class="flex min-h-11 items-center justify-center gap-1.5 rounded-lg text-xs font-medium transition-colors duration-fast"
                            :class="
                                appearance === theme.value ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground active:bg-accent'
                            "
                            :aria-pressed="appearance === theme.value"
                            @click="updateAppearance(theme.value)"
                        >
                            <component :is="theme.icon" class="size-4" aria-hidden="true" />
                            {{ theme.label }}
                        </button>
                    </div>

                    <div class="mt-3 flex items-center gap-2 text-sm font-medium">
                        <Languages class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ t('common.language') }}
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-1.5" role="group" :aria-label="t('common.language')">
                        <button
                            v-for="item in supportedLocales"
                            :key="item"
                            type="button"
                            class="min-h-11 rounded-lg text-xs font-semibold uppercase transition-colors duration-fast"
                            :class="locale === item ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground active:bg-accent'"
                            :aria-pressed="locale === item"
                            @click="changeLocale(item)"
                        >
                            {{ item }}
                        </button>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
