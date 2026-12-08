<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { decryptContent, isCryptoAvailable, notifyEncryptionUnlocked, unwrapDek } from '@/lib/e2e';
import { setDek } from '@/lib/e2e-key-store';
import { sanitizeE2eContent } from '@/lib/tiptap';
import type { E2eKeyMaterial, E2eWrapper, SharedData } from '@/types';
import type { JSONContent } from '@tiptap/core';
import { usePage } from '@inertiajs/vue3';
import { Loader2, LockKeyhole } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    open: boolean;
    meetingId: number;
    encryption: E2eKeyMaterial;
    wrapper: E2eWrapper;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    unlocked: [content: JSONContent];
}>();

const page = usePage<SharedData>();
const { t } = useI18n();
const password = ref('');
const error = ref('');
const submitting = ref(false);

watch(
    () => props.open,
    (open) => {
        if (open) {
            password.value = '';
            error.value = '';
        }
    },
);

async function submit() {
    error.value = '';

    if (!isCryptoAvailable()) {
        error.value = t('encryption.browserUnsupported');

        return;
    }

    if (password.value === '') {
        error.value = t('encryption.wrongPassword');

        return;
    }

    submitting.value = true;

    try {
        const dek = await unwrapDek(props.encryption, password.value);
        const content = sanitizeE2eContent(await decryptContent(dek, props.wrapper));

        setDek(page.props.auth.user.id, props.meetingId, dek);
        void notifyEncryptionUnlocked(props.meetingId);

        emit('unlocked', content);
        emit('update:open', false);
    } catch {
        error.value = t('encryption.wrongPassword');
    } finally {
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
                        <LockKeyhole class="size-4 text-muted-foreground" aria-hidden="true" />
                        {{ t('encryption.lockedTitle') }}
                    </DialogTitle>
                    <DialogDescription>{{ t('encryption.lockedBody') }}</DialogDescription>
                </DialogHeader>

                <div class="space-y-1.5">
                    <Label for="e2e-unlock-password">{{ t('encryption.password') }}</Label>
                    <Input
                        id="e2e-unlock-password"
                        v-model="password"
                        type="password"
                        autocomplete="current-password"
                        :aria-invalid="Boolean(error)"
                        aria-describedby="e2e-unlock-error"
                    />
                    <p class="text-xs leading-5 text-muted-foreground">{{ t('encryption.noRecovery') }}</p>
                    <p v-if="error" id="e2e-unlock-error" data-testid="e2e-unlock-error" role="alert" class="text-xs font-medium text-destructive">
                        {{ error }}
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="emit('update:open', false)">{{ t('meetings.show.cancel') }}</Button>
                    <Button type="submit" data-testid="e2e-unlock-submit" :disabled="submitting">
                        <Loader2 v-if="submitting" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                        {{ submitting ? t('encryption.unlocking') : t('encryption.unlock') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
