<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    enabled: boolean;
    secret: string | null;
    otpauthUrl: string | null;
    recoveryCodes: string[];
}>();

const { t } = useI18n();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('settings.twoFactor.breadcrumb'), href: '/settings/two-factor' }]);

const confirmForm = useForm({ code: '' });
const disableForm = useForm({ password: '' });

function confirm() {
    confirmForm.post(route('two-factor.confirm'), {
        preserveScroll: true,
        onSuccess: () => confirmForm.reset('code'),
    });
}

function disable() {
    disableForm.delete(route('two-factor.disable'), {
        preserveScroll: true,
        onSuccess: () => disableForm.reset('password'),
    });
}
</script>

<template>
    <Head :title="t('settings.twoFactor.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall :title="t('settings.twoFactor.title')" :description="t('settings.twoFactor.description')" />

                <div v-if="props.enabled" class="rounded-lg border border-success/30 bg-success/10 p-4 text-sm text-success-strong">
                    {{ t('settings.twoFactor.enabled') }}
                </div>

                <div v-else class="space-y-4 rounded-lg border border-border bg-card p-4">
                    <p class="text-sm text-muted-foreground">
                        {{ t('settings.twoFactor.scan') }}
                    </p>

                    <div class="space-y-1">
                        <p class="text-xs font-medium text-muted-foreground">{{ t('settings.twoFactor.secret') }}</p>
                        <code class="block break-all rounded-md bg-muted px-3 py-2 text-sm">{{ props.secret }}</code>
                    </div>

                    <a v-if="props.otpauthUrl" :href="props.otpauthUrl" class="break-all text-xs text-primary underline">
                        {{ t('settings.twoFactor.openLink') }}
                    </a>

                    <form class="space-y-2" @submit.prevent="confirm">
                        <Label for="two-factor-code">{{ t('settings.twoFactor.code') }}</Label>
                        <Input
                            id="two-factor-code"
                            v-model="confirmForm.code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            required
                        />
                        <InputError :message="confirmForm.errors.code" />
                        <Button type="submit" :loading="confirmForm.processing">{{ t('settings.twoFactor.enable') }}</Button>
                    </form>
                </div>

                <div v-if="props.recoveryCodes.length" class="space-y-2 rounded-lg border border-warning/30 bg-warning/10 p-4">
                    <p class="text-sm font-medium text-warning-strong">{{ t('settings.twoFactor.saveCodes') }}</p>
                    <p class="text-xs text-muted-foreground">{{ t('settings.twoFactor.once') }}</p>
                    <div class="grid gap-1 font-mono text-sm sm:grid-cols-2">
                        <span v-for="code in props.recoveryCodes" :key="code">{{ code }}</span>
                    </div>
                </div>

                <form v-if="props.enabled" class="space-y-3 rounded-lg border border-destructive/30 p-4" @submit.prevent="disable">
                    <p class="text-sm font-medium">{{ t('settings.twoFactor.disableTitle') }}</p>
                    <p class="text-xs text-muted-foreground">{{ t('settings.twoFactor.disableHint') }}</p>
                    <Input v-model="disableForm.password" type="password" autocomplete="current-password" required />
                    <InputError :message="disableForm.errors.password" />
                    <Button type="submit" variant="destructive" :loading="disableForm.processing">{{ t('settings.twoFactor.disable') }}</Button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
