<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { E2eDraft } from '@/types';
import { LockKeyhole } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    error?: string;
}>();

const draft = defineModel<E2eDraft>({ required: true });
const { t } = useI18n();

const localError = computed(() => {
    if (props.error) {
        return props.error;
    }

    if (!draft.value.enabled) {
        return '';
    }

    if (draft.value.password.length < 12) {
        return t('encryption.passwordMin');
    }

    if (draft.value.password !== draft.value.confirm) {
        return t('encryption.passwordMismatch');
    }

    return '';
});

function update(patch: Partial<E2eDraft>) {
    draft.value = { ...draft.value, ...patch };
}
</script>

<template>
    <section class="rounded-lg border border-border bg-card p-5 md:p-6">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground ring-1 ring-border">
                <LockKeyhole class="size-5" aria-hidden="true" />
            </span>
            <div class="min-w-0">
                <h2 class="text-sm font-semibold">{{ t('encryption.createTitle') }}</h2>
                <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ t('encryption.createHint') }}</p>
            </div>
        </div>

        <label class="mt-4 flex items-start gap-2 text-sm">
            <input
                id="e2e-enabled"
                :checked="draft.enabled"
                type="checkbox"
                class="mt-0.5 size-4 rounded border-input accent-primary"
                @change="update({ enabled: ($event.target as HTMLInputElement).checked })"
            />
            <span>{{ t('encryption.enable') }}</span>
        </label>

        <div v-if="draft.enabled" class="mt-4 grid gap-4 sm:grid-cols-2">
            <div class="space-y-1.5">
                <Label for="e2e-password">{{ t('encryption.password') }}</Label>
                <Input
                    id="e2e-password"
                    :model-value="draft.password"
                    type="password"
                    autocomplete="new-password"
                    minlength="12"
                    :aria-invalid="Boolean(localError)"
                    aria-describedby="e2e-password-hint e2e-password-error"
                    @update:model-value="update({ password: String($event) })"
                />
                <p id="e2e-password-hint" class="text-xs text-muted-foreground">{{ t('encryption.passwordMin') }}</p>
            </div>

            <div class="space-y-1.5">
                <Label for="e2e-confirm">{{ t('encryption.confirmPassword') }}</Label>
                <Input
                    id="e2e-confirm"
                    :model-value="draft.confirm"
                    type="password"
                    autocomplete="new-password"
                    minlength="12"
                    :aria-invalid="Boolean(localError)"
                    aria-describedby="e2e-confirm-error"
                    @update:model-value="update({ confirm: String($event) })"
                />
            </div>

            <p class="text-xs leading-5 text-warning-strong sm:col-span-2">{{ t('encryption.warning') }}</p>
            <p v-if="localError" id="e2e-password-error" role="alert" class="text-xs font-medium text-destructive sm:col-span-2">
                {{ localError }}
            </p>
        </div>

        <p v-else-if="localError" id="e2e-confirm-error" role="alert" class="mt-2 text-xs font-medium text-destructive">{{ localError }}</p>
    </section>
</template>
