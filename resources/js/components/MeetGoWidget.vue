<script setup lang="ts">
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const page = usePage<SharedData>();
const { t } = useI18n();

const widget = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);
const isOpen = ref(false);
let focusTimer: number | undefined;

const canCreateMeeting = computed(() => page.props.auth.user?.can_write_minutes === true);

function openPanel() {
    isOpen.value = true;

    // Tunggu transisi visibility selesai sebelum memindahkan fokus.
    window.clearTimeout(focusTimer);
    focusTimer = window.setTimeout(() => {
        if (isOpen.value) {
            closeButton.value?.focus();
        }
    }, 200);
}

function closePanel(restoreFocus = true) {
    isOpen.value = false;
    window.clearTimeout(focusTimer);

    if (restoreFocus) {
        void nextTick(() => trigger.value?.focus());
    }
}

function togglePanel() {
    if (isOpen.value) {
        closePanel();

        return;
    }

    openPanel();
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && isOpen.value) {
        const focusInside = widget.value?.contains(document.activeElement) ?? false;

        closePanel(focusInside);
    }
}

function onDocumentClick(event: MouseEvent) {
    if (isOpen.value && widget.value && !widget.value.contains(event.target as Node)) {
        closePanel(false);
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onDocumentClick);
});

onBeforeUnmount(() => {
    window.clearTimeout(focusTimer);
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onDocumentClick);
});
</script>

<template>
    <div ref="widget" class="meetgo-widget" :class="{ 'is-open': isOpen }" data-meetgo-widget>
        <section id="meetgo-panel" class="meetgo-widget__panel" role="dialog" :aria-label="t('assistant.aria')" :aria-hidden="!isOpen">
            <header class="meetgo-widget__header">
                <div class="meetgo-widget__brand">
                    <span class="meetgo-widget__brand-mark" aria-hidden="true">M</span>
                    <div class="meetgo-widget__brand-copy">
                        <strong>{{ t('assistant.brand') }}</strong>
                        <span>{{ t('assistant.tagline') }}</span>
                    </div>
                </div>
                <button
                    ref="closeButton"
                    class="meetgo-widget__close"
                    type="button"
                    data-meetgo-close
                    :aria-label="t('assistant.close')"
                    @click="closePanel()"
                >
                    ×
                </button>
            </header>

            <div class="meetgo-widget__content">
                <div class="meetgo-widget__mascot">
                    <picture>
                        <source srcset="/images/meet-go-mascot-transparent.webp" type="image/webp" />
                        <img src="/images/meet-go-mascot-transparent.png" :alt="t('assistant.mascotAlt')" width="617" height="990" />
                    </picture>
                </div>
                <div class="meetgo-widget__message">
                    <span class="meetgo-widget__eyebrow">{{ t('assistant.eyebrow') }}</span>
                    <h3>{{ t('assistant.title') }}</h3>
                    <p>{{ t('assistant.description') }}</p>
                </div>
            </div>

            <nav class="meetgo-widget__actions" :aria-label="t('assistant.actionsLabel')">
                <Link v-if="canCreateMeeting" class="meetgo-widget__action" :href="route('meetings.create')" @click="closePanel(false)">
                    {{ t('assistant.createMeeting') }}
                </Link>
                <Link v-else class="meetgo-widget__action" :href="route('meetings.index')" @click="closePanel(false)">
                    {{ t('assistant.viewMeetings') }}
                </Link>
                <Link class="meetgo-widget__action" :href="route('quick-notes.index')" @click="closePanel(false)">
                    {{ t('assistant.quickNotes') }}
                </Link>
            </nav>

            <div class="meetgo-widget__footer">{{ t('assistant.footer') }}</div>
        </section>

        <span class="meetgo-widget__hint" aria-hidden="true">{{ t('assistant.hint') }}</span>
        <button
            ref="trigger"
            class="meetgo-widget__trigger"
            type="button"
            data-meetgo-toggle
            :aria-label="t('assistant.open')"
            aria-controls="meetgo-panel"
            :aria-expanded="isOpen"
            @click="togglePanel"
        >
            <picture>
                <source srcset="/images/meet-go-mascot-transparent.webp" type="image/webp" />
                <img src="/images/meet-go-mascot-transparent.png" alt="" width="617" height="990" />
            </picture>
            <span class="meetgo-widget__pulse" aria-hidden="true"></span>
        </button>
    </div>
</template>
