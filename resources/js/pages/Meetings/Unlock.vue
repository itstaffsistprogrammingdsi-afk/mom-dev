<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/labels';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { CalendarClock, Eye, EyeOff, LockKeyhole, UserRound } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

interface UnlockMeeting {
    id: number;
    title: string;
    nomor_notulensi: string | null;
    confidentiality: string;
    scheduled_at: string | null;
    division?: { id: number; name: string } | null;
    creator?: { id: number; name: string } | null;
}

const props = defineProps<{
    meeting: UnlockMeeting;
}>();

const { t } = useI18n();
const showPassword = ref(false);
const form = useForm({
    password: '',
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('nav.documents'), href: '/notulen' },
    { title: props.meeting.title, href: route('meetings.share-unlock', props.meeting.id) },
]);

function submit() {
    form.post(route('meetings.share-unlock.store', props.meeting.id), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="t('meetings.unlock.title')" />

        <div class="mx-auto flex w-full max-w-xl flex-col gap-6 py-4 sm:py-10">
            <Card>
                <CardHeader class="items-center gap-3 text-center">
                    <div class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <LockKeyhole class="size-6" aria-hidden="true" />
                    </div>
                    <div class="space-y-1.5">
                        <CardTitle class="text-xl">{{ t('meetings.unlock.title') }}</CardTitle>
                        <CardDescription>{{ t('meetings.unlock.description') }}</CardDescription>
                    </div>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="space-y-3 rounded-lg border border-border/80 bg-muted/30 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold leading-6">{{ props.meeting.title }}</p>
                                <p v-if="props.meeting.nomor_notulensi" class="text-xs text-muted-foreground">
                                    {{ props.meeting.nomor_notulensi }}
                                </p>
                            </div>
                            <StatusBadge kind="confidentiality" :value="props.meeting.confidentiality" />
                        </div>
                        <div class="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                            <p class="flex items-center gap-2">
                                <CalendarClock class="size-3.5 shrink-0" aria-hidden="true" />
                                {{ formatDateTime(props.meeting.scheduled_at) }}
                            </p>
                            <p class="flex items-center gap-2">
                                <UserRound class="size-3.5 shrink-0" aria-hidden="true" />
                                {{ props.meeting.creator?.name ?? '-' }}
                            </p>
                        </div>
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <div class="space-y-1.5">
                            <Label for="share-password">{{ t('meetings.unlock.password') }}</Label>
                            <div class="relative">
                                <Input
                                    id="share-password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autofocus
                                    autocomplete="current-password"
                                    class="pr-11"
                                    :aria-invalid="!!form.errors.password"
                                    aria-describedby="share-password-help share-password-error"
                                />
                                <button
                                    type="button"
                                    class="absolute right-1 top-1/2 flex size-9 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    :aria-label="showPassword ? t('meetings.unlock.hidePassword') : t('meetings.unlock.showPassword')"
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff v-if="showPassword" class="size-4" aria-hidden="true" />
                                    <Eye v-else class="size-4" aria-hidden="true" />
                                </button>
                            </div>
                            <p id="share-password-help" class="text-xs text-muted-foreground">{{ t('meetings.unlock.hint') }}</p>
                            <p v-if="form.errors.password" id="share-password-error" class="text-sm font-medium text-destructive">
                                {{ form.errors.password }}
                            </p>
                        </div>

                        <Button type="submit" class="w-full" :loading="form.processing">
                            <LockKeyhole class="size-4" />
                            {{ t('meetings.unlock.submit') }}
                        </Button>
                    </form>

                    <p class="text-center text-xs leading-5 text-muted-foreground">{{ t('meetings.unlock.contactHint') }}</p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
