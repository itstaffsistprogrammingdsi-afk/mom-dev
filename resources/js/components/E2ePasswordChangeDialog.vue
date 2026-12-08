<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isCryptoAvailable, rewrapDek, unwrapDek } from '@/lib/e2e';
import { getDek, setDek } from '@/lib/e2e-key-store';
import type { E2eKeyMaterial, SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';
import { KeyRound, Loader2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    open: boolean;
    meetingId: number;
    encryption: E2eKeyMaterial;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const page = usePage<SharedData>();
const { t } = useI18n();

const currentPassword = ref('');
const newPassword = ref('');
const confirm = ref('');
const error = ref('');
const submitting = ref(false);
const hasCachedKey = ref(false);

const form = useForm({
    current_wrapped_key: '',
    wrapped_key: '',
    kdf_salt: '',
    kdf_iterations: 310000,
    version: 1,
});

const serverError = computed(() => Object.values(form.errors)[0] ?? '');

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        currentPassword.value = '';
        newPassword.value = '';
        confirm.value = '';
        error.value = '';
        hasCachedKey.value = getDek(page.props.auth.user.id, props.meetingId) !== null;
        form.current_wrapped_key = props.encryption.wrapped_key;
        form.clearErrors();
    },
);

async function submit() {
    error.value = '';

    if (!isCryptoAvailable()) {
        error.value = t('encryption.browserUnsupported');

        return;
    }

    if (newPassword.value.length < 12) {
        error.value = t('encryption.passwordMin');

        return;
    }

    if (newPassword.value !== confirm.value) {
        error.value = t('encryption.passwordMismatch');

        return;
    }

    submitting.value = true;

    try {
        let dek = getDek(page.props.auth.user.id, props.meetingId);

        if (!dek) {
            if (currentPassword.value === '') {
                error.value = t('encryption.wrongPassword');
                submitting.value = false;

                return;
            }

            dek = await unwrapDek(props.encryption, currentPassword.value);
        }

        const material = await rewrapDek(dek, newPassword.value);

        form.wrapped_key = material.wrapped_key;
        form.kdf_salt = material.kdf_salt;
        form.kdf_iterations = material.kdf_iterations;
        form.version = material.version;

        const activeDek = dek;

        form.patch(route('meetings.encryption.password', props.meetingId), {
            preserveScroll: true,
            onSuccess: () => {
                setDek(page.props.auth.user.id, props.meetingId, activeDek);
                emit('update:open', false);
            },
            onFinish: () => {
                submitting.value = false;
            },
        });
    } catch {
        error.value = hasCachedKey.value
            ? t('encryption.browserUnsupported')
            : t('encryption.wrongPassword');
        submitting.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2">
                        <KeyRound class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ t('encryption.changeTitle') }}
                    </DialogTitle>
                    <DialogDescription>{{ t('encryption.noRecovery') }}</DialogDescription>
                </DialogHeader>

                <div v-if="!hasCachedKey" class="space-y-1.5">
                    <Label for="e2e-current-password">{{ t('encryption.currentPassword') }}</Label>
                    <Input
                        id="e2e-current-password"
                        v-model="currentPassword"
                        type="password"
                        autocomplete="current-password"
                    />
                </div>

                <div class="space-y-1.5">
                    <Label for="e2e-new-password">{{ t('encryption.newPassword') }}</Label>
                    <Input
                        id="e2e-new-password"
                        v-model="newPassword"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                    />
                    <p class="text-xs text-muted-foreground">{{ t('encryption.passwordMin') }}</p>
                </div>

                <div class="space-y-1.5">
                    <Label for="e2e-confirm-new-password">{{ t('encryption.confirmNewPassword') }}</Label>
                    <Input
                        id="e2e-confirm-new-password"
                        v-model="confirm"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                    />
                </div>

                <p v-if="error || serverError" role="alert" class="text-xs font-medium text-destructive">
                    {{ error || serverError }}
                </p>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="emit('update:open', false)">{{ t('meetings.show.cancel') }}</Button>
                    <Button type="submit" data-testid="e2e-change-password-submit" :disabled="submitting || form.processing">
                        <Loader2 v-if="submitting || form.processing" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                        {{ t('encryption.change') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
