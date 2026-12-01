<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    preferences: {
        email: boolean;
        in_app: boolean;
        categories: {
            meeting: boolean;
            action_item: boolean;
            quick_note: boolean;
        };
    };
}>();

const { t } = useI18n();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('settings.notifications.breadcrumb'), href: '/settings/notifikasi' }]);

const form = useForm({
    email: props.preferences.email,
    in_app: props.preferences.in_app,
    categories: {
        meeting: props.preferences.categories.meeting,
        action_item: props.preferences.categories.action_item,
        quick_note: props.preferences.categories.quick_note,
    },
});

const categoryLabels = computed(() => [
    {
        key: 'meeting' as const,
        title: t('settings.notifications.meetingTitle'),
        description: t('settings.notifications.meetingBody'),
    },
    {
        key: 'action_item' as const,
        title: t('settings.notifications.actionTitle'),
        description: t('settings.notifications.actionBody'),
    },
    {
        key: 'quick_note' as const,
        title: t('settings.notifications.quickNoteTitle'),
        description: t('settings.notifications.quickNoteBody'),
    },
]);

function submit() {
    form.put(route('notification-preferences.update'), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('settings.notifications.breadcrumb')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <SettingsLayout>
            <form class="space-y-6" @submit.prevent="submit">
                <HeadingSmall :title="t('settings.notifications.title')" :description="t('settings.notifications.description')" />

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ t('settings.notifications.channel') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <label class="flex items-start gap-3">
                            <input v-model="form.in_app" type="checkbox" class="mt-1 size-4 rounded border-input accent-primary" />
                            <span>
                                <span class="block text-sm font-medium">{{ t('settings.notifications.inAppTitle') }}</span>
                                <span class="block text-sm text-muted-foreground">{{ t('settings.notifications.inAppBody') }}</span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3">
                            <input v-model="form.email" type="checkbox" class="mt-1 size-4 rounded border-input accent-primary" />
                            <span>
                                <span class="block text-sm font-medium">{{ t('settings.notifications.emailTitle') }}</span>
                                <span class="block text-sm text-muted-foreground">{{ t('settings.notifications.emailBody') }}</span>
                            </span>
                        </label>

                        <p class="rounded-md border border-border/70 bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                            {{ t('settings.notifications.systemNote') }}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">{{ t('settings.notifications.types') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <label v-for="category in categoryLabels" :key="category.key" class="flex items-start gap-3">
                            <input v-model="form.categories[category.key]" type="checkbox" class="mt-1 size-4 rounded border-input accent-primary" />
                            <span>
                                <span class="block text-sm font-medium">{{ category.title }}</span>
                                <span class="block text-sm text-muted-foreground">{{ category.description }}</span>
                            </span>
                        </label>
                    </CardContent>
                </Card>

                <Button type="submit" :loading="form.processing">{{ t('settings.notifications.save') }}</Button>
            </form>
        </SettingsLayout>
    </AppLayout>
</template>
