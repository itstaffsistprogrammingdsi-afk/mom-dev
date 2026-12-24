import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const unread = ref(0);
let initialized = false;
let mountedConsumers = 0;
let refreshTimer: ReturnType<typeof setInterval> | null = null;
let removeRouterListener: (() => void) | null = null;
let visibilityListenerAttached = false;

function isVisible(): boolean {
    return typeof document !== 'undefined' && document.visibilityState === 'visible';
}

async function refresh(): Promise<void> {
    if (!isVisible()) {
        return;
    }

    try {
        const response = await fetch(route('notifications.unread-count'), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return;
        }

        const data = (await response.json()) as { unread?: number };
        unread.value = Math.max(0, Number(data.unread ?? 0));
    } catch {
        // Keep the last known count while the browser is offline.
    }
}

function handleVisibilityChange(): void {
    if (isVisible()) {
        startPolling();
        void refresh();
    } else {
        stopPollingTimer();
    }
}

function startPolling(): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (!visibilityListenerAttached) {
        document.addEventListener('visibilitychange', handleVisibilityChange);
        visibilityListenerAttached = true;
    }

    if (refreshTimer !== null || !isVisible()) {
        return;
    }

    refreshTimer = window.setInterval(() => void refresh(), 10_000);
    void refresh();
    removeRouterListener = router.on('finish', () => void refresh());
}

function stopPollingTimer(): void {
    if (refreshTimer !== null) {
        window.clearInterval(refreshTimer);
        refreshTimer = null;
    }

    removeRouterListener?.();
    removeRouterListener = null;
}

function stopPolling(): void {
    if (mountedConsumers > 0) {
        return;
    }

    stopPollingTimer();

    if (visibilityListenerAttached) {
        document.removeEventListener('visibilitychange', handleVisibilityChange);
        visibilityListenerAttached = false;
    }
}

export function useUnreadNotifications() {
    const page = usePage<SharedData>();

    if (!initialized) {
        unread.value = Number(page.props.notifications?.unread ?? 0);
        initialized = true;
    }

    onMounted(() => {
        mountedConsumers += 1;
        startPolling();
    });

    onBeforeUnmount(() => {
        mountedConsumers = Math.max(0, mountedConsumers - 1);
        stopPolling();
    });

    return { unread, refresh };
}
