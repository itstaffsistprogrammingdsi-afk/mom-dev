<script setup lang="ts">
import type { MeetingSignature } from '@/types';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t, locale } = useI18n();

const dateLocale = computed(() => (locale.value === 'id' ? 'id-ID' : 'en-US'));

withDefaults(
    defineProps<{
        creatorName: string;
        creatorJobTitle?: string | null;
        approverName: string;
        approverJobTitle?: string | null;
        creatorSignature?: MeetingSignature | null;
        approverSignature?: MeetingSignature | null;
    }>(),
    {
        creatorSignature: null,
        approverSignature: null,
    },
);
</script>

<template>
    <table class="w-full border-collapse text-xs sm:text-sm">
        <tbody>
            <tr>
                <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                    {{ t('minutes.createdBy') }}
                    <span class="block text-[10px] font-normal italic text-muted-foreground">{{ t('minutes.createdHint') }}</span>
                </th>
                <th class="w-1/2 border border-border bg-muted p-2 text-left font-semibold">
                    {{ t('minutes.approvedBy') }}
                    <span class="block text-[10px] font-normal italic text-muted-foreground">{{ t('minutes.approvedHint') }}</span>
                </th>
            </tr>
            <tr>
                <td class="border border-border p-2 align-top">
                    <div class="flex h-20 items-end">
                        <img
                            v-if="creatorSignature"
                            :src="creatorSignature.url"
                            :alt="`${t('minutes.createdBy')} ${creatorSignature.name ?? creatorName}`"
                            class="max-h-20 w-auto max-w-[320px] rounded border border-border bg-white object-contain p-1"
                        />
                    </div>
                    <p class="font-semibold">{{ creatorSignature?.name ?? creatorName }}</p>
                    <p class="text-xs text-muted-foreground">{{ creatorJobTitle || t('minutes.notetaker') }}</p>
                    <p v-if="creatorSignature?.signed_at" class="text-[10px] text-muted-foreground">
                        {{ t('minutes.signedAt', { date: new Date(creatorSignature.signed_at).toLocaleDateString(dateLocale) }) }}
                    </p>
                    <p v-else class="text-[10px] italic text-muted-foreground">{{ t('minutes.creatorNameHint') }}</p>
                </td>
                <td class="border border-border p-2 align-top">
                    <div class="flex h-20 items-end">
                        <img
                            v-if="approverSignature"
                            :src="approverSignature.url"
                            :alt="`${t('minutes.approvedBy')} ${approverSignature.name ?? approverName}`"
                            class="max-h-20 w-auto max-w-[320px] rounded border border-border bg-white object-contain p-1"
                        />
                    </div>
                    <p class="font-semibold">{{ approverSignature?.name ?? approverName }}</p>
                    <p class="text-xs text-muted-foreground">{{ approverJobTitle || t('minutes.approverRole') }}</p>
                    <p v-if="approverSignature?.signed_at" class="text-[10px] text-muted-foreground">
                        {{ t('minutes.signedAt', { date: new Date(approverSignature.signed_at).toLocaleDateString(dateLocale) }) }}
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
</template>
