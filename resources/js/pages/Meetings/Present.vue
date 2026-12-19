<script setup lang="ts">
import { formatDateTime } from '@/lib/labels';
import { Head, Link } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    Clock3,
    Expand,
    Minimize,
    Monitor,
    Moon,
    Sun,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

interface PresentSlide {
    id: string;
    type: string;
    title?: string;
    subtitle?: string | null;
    meta?: Record<string, unknown> | null;
    html?: string;
    items?: {
        text?: string;
        title?: string;
        meta?: string | null;
        pic?: string | null;
        division?: string | null;
        due_date?: string | null;
        status?: string | null;
        priority?: string | null;
    }[];
    columns?: { header: string; value: string }[];
    summary?: string;
    points?: string[];
    decisions?: string[];
    edited?: boolean;
}

interface PresentationPayload {
    revision: number;
    updated_at?: string | null;
    title: string;
    encrypted: boolean;
    meta: {
        number?: string | null;
        date?: string | null;
        division?: string | null;
        location?: string | null;
        status?: string | null;
        confidentiality?: string | null;
    };
    slides: PresentSlide[];
}

type PresentTheme = 'light' | 'dark' | 'system';

const props = defineProps<{
    meeting: { id: number; title: string; is_e2e_encrypted: boolean };
    presentation: PresentationPayload;
}>();

const { t } = useI18n();

const data = ref<PresentationPayload>({ ...props.presentation });
const currentIndex = ref(0);
const shellRef = ref<HTMLElement | null>(null);
const isFullscreen = ref(false);
const theme = ref<PresentTheme>(loadTheme());
const systemDark = ref(typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)').matches : false);
const liveConnected = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;
let presentChannel: BroadcastChannel | null = null;
let mediaQuery: MediaQueryList | null = null;
let touchStartX: number | null = null;

function loadTheme(): PresentTheme {
    if (typeof window === 'undefined') {
        return 'system';
    }

    const stored = window.localStorage.getItem('meeting-present-theme');

    return stored === 'light' || stored === 'dark' || stored === 'system' ? stored : 'system';
}

const isDark = computed(() => (theme.value === 'dark' ? true : theme.value === 'light' ? false : systemDark.value));

const slides = computed(() => data.value.slides);
const currentSlide = computed<PresentSlide | null>(() => slides.value[currentIndex.value] ?? null);
const totalSlides = computed(() => slides.value.length);
const progress = computed(() => (totalSlides.value > 0 ? ((currentIndex.value + 1) / totalSlides.value) * 100 : 0));

function applyPresentation(next: PresentationPayload) {
    const currentId = currentSlide.value?.id;
    data.value = next;

    if (next.slides.length === 0) {
        currentIndex.value = 0;
        return;
    }

    if (currentId) {
        const nextIndex = next.slides.findIndex((slide) => slide.id === currentId);

        if (nextIndex >= 0) {
            currentIndex.value = nextIndex;

            return;
        }
    }

    currentIndex.value = Math.min(currentIndex.value, next.slides.length - 1);
}

function slideTitle(slide: PresentSlide): string {
    if (slide.id === 'title') {
        return slide.title ?? data.value.title;
    }

    if (slide.id === 'agenda') {
        return t('present.agenda');
    }

    if (slide.id === 'decisions') {
        return t('present.decisions');
    }

    if (slide.id === 'action-items') {
        return t('present.actionItems');
    }

    if (slide.id.startsWith('ai-summary')) {
        return t('present.aiSummary');
    }

    return slide.title ?? '';
}

function goTo(index: number) {
    if (slides.value.length === 0) {
        return;
    }

    currentIndex.value = Math.max(0, Math.min(index, slides.value.length - 1));
}

function nextSlide() {
    goTo(currentIndex.value + 1);
}

function previousSlide() {
    goTo(currentIndex.value - 1);
}

function setTheme(value: PresentTheme) {
    theme.value = value;

    if (typeof window !== 'undefined') {
        window.localStorage.setItem('meeting-present-theme', value);
    }
}

async function toggleFullscreen() {
    try {
        if (!document.fullscreenElement) {
            await (shellRef.value ?? document.documentElement).requestFullscreen();
        } else {
            await document.exitFullscreen();
        }
    } catch {
        // Fullscreen may be blocked by the browser.
    }
}

function onFullscreenChange() {
    isFullscreen.value = Boolean(document.fullscreenElement);
}

function onKeydown(event: KeyboardEvent) {
    const target = event.target as HTMLElement | null;

    if (target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
        return;
    }

    if (event.key === 'ArrowRight' || event.key === 'PageDown' || event.key === ' ') {
        event.preventDefault();
        nextSlide();
    } else if (event.key === 'ArrowLeft' || event.key === 'PageUp') {
        event.preventDefault();
        previousSlide();
    } else if (event.key === 'Home') {
        event.preventDefault();
        goTo(0);
    } else if (event.key === 'End') {
        event.preventDefault();
        goTo(slides.value.length - 1);
    } else if (event.key.toLowerCase() === 'f') {
        event.preventDefault();
        void toggleFullscreen();
    }
}

function onTouchStart(event: TouchEvent) {
    touchStartX = event.changedTouches[0]?.clientX ?? null;
}

function onTouchEnd(event: TouchEvent) {
    if (touchStartX === null) {
        return;
    }

    const endX = event.changedTouches[0]?.clientX ?? touchStartX;
    const delta = endX - touchStartX;
    touchStartX = null;

    if (Math.abs(delta) < 60) {
        return;
    }

    if (delta < 0) {
        nextSlide();
    } else {
        previousSlide();
    }
}

async function refreshPresentation() {
    if (props.meeting.is_e2e_encrypted || document.visibilityState !== 'visible') {
        return;
    }

    try {
        const response = await fetch(route('meetings.present.data', props.meeting.id), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as { presentation?: PresentationPayload };

        if (payload.presentation && payload.presentation.revision !== data.value.revision) {
            applyPresentation(payload.presentation);
        }
    } catch {
        // Polling is best-effort; keep the current slide visible.
    }
}

function handleVisibility() {
    if (document.visibilityState === 'visible') {
        void refreshPresentation();
    }
}

watch(
    () => props.presentation,
    (next) => {
        if (next) {
            applyPresentation(next);
        }
    },
    { deep: true },
);

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    document.addEventListener('fullscreenchange', onFullscreenChange);
    document.addEventListener('visibilitychange', handleVisibility);

    mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    const onSchemeChange = (event: MediaQueryListEvent) => {
        systemDark.value = event.matches;
    };
    mediaQuery.addEventListener('change', onSchemeChange);

    if (!props.meeting.is_e2e_encrypted) {
        pollTimer = setInterval(() => void refreshPresentation(), 2500);
        liveConnected.value = true;

        if (typeof BroadcastChannel !== 'undefined') {
            presentChannel = new BroadcastChannel(`meeting-present-${props.meeting.id}`);
            presentChannel.onmessage = () => void refreshPresentation();
        }
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    document.removeEventListener('visibilitychange', handleVisibility);

    if (pollTimer) {
        clearInterval(pollTimer);
    }

    presentChannel?.close();
});
</script>

<template>
    <Head :title="`${t('present.title')} — ${props.meeting.title}`" />

    <div
        ref="shellRef"
        class="presentation-shell flex h-dvh min-h-[100dvh] w-full flex-col overflow-hidden bg-background text-foreground"
        :class="isDark ? 'dark' : ''"
        @touchstart.passive="onTouchStart"
        @touchend.passive="onTouchEnd"
    >
        <!-- Top controls -->
        <header class="relative z-10 flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <Monitor class="size-4" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="truncate text-xs font-semibold sm:text-sm">{{ props.meeting.title }}</p>
                    <p class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                        <span v-if="liveConnected" class="inline-flex items-center gap-1">
                            <span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>
                            {{ t('present.live') }}
                        </span>
                        <span v-if="totalSlides > 0">{{ t('present.slideCounter', { current: currentIndex + 1, total: totalSlides }) }}</span>
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1.5">
                <div class="hidden items-center gap-0.5 rounded-lg border border-border bg-card/80 p-0.5 sm:flex" role="group" :aria-label="t('present.theme')">
                    <button
                        type="button"
                        class="rounded-md p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="theme === 'light' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        :aria-label="t('present.themeLight')"
                        :aria-pressed="theme === 'light'"
                        @click="setTheme('light')"
                    >
                        <Sun class="size-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="rounded-md p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="theme === 'dark' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        :aria-label="t('present.themeDark')"
                        :aria-pressed="theme === 'dark'"
                        @click="setTheme('dark')"
                    >
                        <Moon class="size-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="rounded-md p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="theme === 'system' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        :aria-label="t('present.themeSystem')"
                        :aria-pressed="theme === 'system'"
                        @click="setTheme('system')"
                    >
                        <Monitor class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-lg border border-border bg-card/80 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-label="isFullscreen ? t('present.exitFullscreen') : t('present.fullscreen')"
                    @click="toggleFullscreen"
                >
                    <Minimize v-if="isFullscreen" class="size-4" aria-hidden="true" />
                    <Expand v-else class="size-4" aria-hidden="true" />
                </button>
                <Link
                    :href="route('meetings.show', props.meeting.id)"
                    class="inline-flex size-9 items-center justify-center rounded-lg border border-border bg-card/80 text-muted-foreground transition-colors hover:bg-destructive-soft hover:text-destructive-strong focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-label="t('present.exit')"
                >
                    <X class="size-4" aria-hidden="true" />
                </Link>
            </div>
        </header>

        <!-- Slide area -->
        <main class="relative z-10 flex min-h-0 flex-1 items-center justify-center px-5 pb-4 sm:px-10">
            <div v-if="data.encrypted" class="mx-auto max-w-lg rounded-2xl border border-border bg-card/90 p-8 text-center shadow-soft-lg">
                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    <Monitor class="size-5" aria-hidden="true" />
                </span>
                <h1 class="mt-4 text-xl font-bold">{{ t('present.encryptedTitle') }}</h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">{{ t('present.encryptedBody') }}</p>
            </div>

            <div v-else-if="!currentSlide" class="mx-auto max-w-lg rounded-2xl border border-border bg-card/90 p-8 text-center shadow-soft-lg">
                <h1 class="text-xl font-bold">{{ t('present.emptyTitle') }}</h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">{{ t('present.emptyBody') }}</p>
            </div>

            <Transition v-else name="present-slide" mode="out-in">
                <section :key="currentSlide.id" class="mx-auto flex w-full max-w-6xl flex-col justify-center">
                    <!-- Title slide -->
                    <div v-if="currentSlide.type === 'title'" class="text-center">
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-primary">{{ t('present.kicker') }}</p>
                        <h1 class="mt-4 text-balance text-4xl font-bold leading-tight tracking-tight sm:text-6xl">
                            {{ currentSlide.title }}
                        </h1>
                        <p v-if="currentSlide.subtitle" class="mt-4 text-lg text-muted-foreground sm:text-xl">{{ currentSlide.subtitle }}</p>
                        <div class="mt-7 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            <span v-if="currentSlide.meta?.number">{{ currentSlide.meta.number }}</span>
                            <span v-if="currentSlide.meta?.date" class="inline-flex items-center gap-1.5">
                                <Clock3 class="size-4" aria-hidden="true" />
                                {{ formatDateTime(String(currentSlide.meta.date)) }}
                            </span>
                        </div>
                    </div>

                    <!-- Content slide -->
                    <div v-else>
                        <h2 class="text-balance text-2xl font-bold leading-tight sm:text-4xl">{{ slideTitle(currentSlide) }}</h2>
                        <div
                            v-if="currentSlide.html"
                            class="presentation-html mt-6 max-h-[62dvh] overflow-y-auto pr-1 text-foreground"
                            v-html="currentSlide.html"
                        ></div>
                    </div>

                    <!-- List slide -->
                    <div v-if="currentSlide.type === 'list'">
                        <h2 class="text-balance text-2xl font-bold leading-tight sm:text-4xl">{{ slideTitle(currentSlide) }}</h2>
                        <ol class="mt-7 space-y-3 sm:space-y-4">
                            <li
                                v-for="(item, index) in currentSlide.items ?? []"
                                :key="index"
                                class="flex items-start gap-4 rounded-xl border border-border/80 bg-card/80 p-4 shadow-soft-xs"
                            >
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                                    {{ index + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-lg leading-7 sm:text-2xl sm:leading-9">{{ item.text }}</p>
                                    <p v-if="item.meta" class="mt-1 text-xs text-muted-foreground sm:text-sm">{{ item.meta }}</p>
                                </div>
                            </li>
                        </ol>
                    </div>

                    <!-- Sheet row / columns slide -->
                    <div v-else-if="currentSlide.type === 'columns'">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">{{ t('present.pointLabel') }}</p>
                        <h2 class="mt-2 text-balance text-2xl font-bold leading-tight sm:text-4xl">{{ slideTitle(currentSlide) }}</h2>
                        <dl class="mt-6 grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="(column, index) in currentSlide.columns ?? []"
                                :key="index"
                                class="rounded-xl border border-border/80 bg-card/80 p-4 shadow-soft-xs"
                                :class="column.value === '' ? 'opacity-50' : ''"
                            >
                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{{ column.header }}</dt>
                                <dd class="mt-1.5 whitespace-pre-line break-words text-base leading-7 sm:text-xl sm:leading-8">
                                    {{ column.value || '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Action items slide -->
                    <div v-else-if="currentSlide.type === 'actions'">
                        <h2 class="text-balance text-2xl font-bold leading-tight sm:text-4xl">{{ slideTitle(currentSlide) }}</h2>
                        <div class="mt-6 grid gap-3 sm:grid-cols-2">
                            <article
                                v-for="(item, index) in currentSlide.items ?? []"
                                :key="index"
                                class="rounded-xl border border-border/80 bg-card/80 p-4 shadow-soft-xs"
                            >
                                <p class="text-base font-semibold leading-6 sm:text-lg">{{ item.title }}</p>
                                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground sm:text-sm">
                                    <span v-if="item.pic">{{ item.pic }}</span>
                                    <span v-if="item.division">{{ item.division }}</span>
                                    <span v-if="item.due_date">{{ item.due_date }}</span>
                                </div>
                            </article>
                        </div>
                    </div>

                    <!-- AI summary slide -->
                    <div v-else-if="currentSlide.type === 'summary'">
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 class="text-balance text-2xl font-bold leading-tight sm:text-4xl">{{ slideTitle(currentSlide) }}</h2>
                            <span v-if="currentSlide.edited" class="rounded-full bg-warning-soft px-2.5 py-1 text-xs font-semibold text-warning-strong">
                                {{ t('ai.manualEdit') }}
                            </span>
                        </div>
                        <p v-if="currentSlide.summary" class="mt-5 text-lg leading-8 sm:text-2xl sm:leading-10">{{ currentSlide.summary }}</p>
                        <div v-if="currentSlide.points?.length" class="mt-5 grid gap-2 sm:grid-cols-2">
                            <p v-for="(point, index) in currentSlide.points" :key="index" class="rounded-lg bg-card/70 px-3.5 py-2.5 text-sm leading-6 sm:text-base">
                                {{ point }}
                            </p>
                        </div>
                    </div>
                </section>
            </Transition>
        </main>

        <!-- Bottom navigation -->
        <footer class="relative z-10 flex items-center justify-between gap-3 px-4 pb-4 pt-1 sm:px-6 sm:pb-5">
            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-full border border-border bg-card/80 text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :disabled="currentIndex <= 0 || totalSlides === 0"
                    :aria-label="t('present.previous')"
                    @click="previousSlide"
                >
                    <ChevronLeft class="size-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-full border border-border bg-card/80 text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :disabled="currentIndex >= totalSlides - 1 || totalSlides === 0"
                    :aria-label="t('present.next')"
                    @click="nextSlide"
                >
                    <ChevronRight class="size-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex min-w-0 flex-1 items-center gap-3">
                <div class="h-1.5 min-w-10 flex-1 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full bg-primary transition-[width] duration-base" :style="{ width: `${progress}%` }"></div>
                </div>
                <span class="shrink-0 text-xs tabular-nums text-muted-foreground">
                    {{ totalSlides > 0 ? `${currentIndex + 1} / ${totalSlides}` : '0 / 0' }}
                </span>
                <div class="flex items-center gap-0.5 rounded-lg border border-border bg-card/80 p-0.5 sm:hidden">
                    <button type="button" class="rounded-md p-1.5" :class="theme === 'light' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground'" :aria-label="t('present.themeLight')" @click="setTheme('light')">
                        <Sun class="size-3.5" aria-hidden="true" />
                    </button>
                    <button type="button" class="rounded-md p-1.5" :class="theme === 'dark' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground'" :aria-label="t('present.themeDark')" @click="setTheme('dark')">
                        <Moon class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.present-slide-enter-active,
.present-slide-leave-active {
    transition:
        opacity 180ms ease,
        transform 180ms ease;
}

.present-slide-enter-from {
    opacity: 0;
    transform: translateY(8px);
}

.present-slide-leave-to {
    opacity: 0;
    transform: translateY(-8px);
}
</style>
