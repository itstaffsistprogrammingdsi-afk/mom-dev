<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MailCheck } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

defineProps<{
    status?: string;
}>();

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};
</script>

<template>
    <AuthLayout :title="t('auth.verifyTitle')" :description="t('auth.verifyDescription')">
        <Head :title="t('auth.verifyHead')" />

        <div
            v-if="status === 'verification-link-sent'"
            class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-center text-xs font-medium text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ t('auth.verifySent') }}
        </div>

        <form class="login-form" @submit.prevent="submit">
            <button type="submit" class="primary-button" :class="{ 'is-loading': form.processing }" :disabled="form.processing">
                <span class="button-label">{{ t('auth.resendVerification') }}</span>
                <MailCheck class="button-arrow" aria-hidden="true" />
                <span class="button-spinner" aria-hidden="true"></span>
            </button>
        </form>

        <p class="signup-note">
            {{ t('auth.wantLogout') }}
            <Link :href="route('logout')" method="post" as="button" class="text-link">{{ t('auth.logout') }}</Link>
        </p>
    </AuthLayout>
</template>
