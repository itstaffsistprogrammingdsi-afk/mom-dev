import { router } from '@inertiajs/vue3';
import { Capacitor, registerPlugin } from '@capacitor/core';

interface MediaStoreSaveResult {
    uri?: string;
    path?: string;
    location?: string;
    displayName?: string;
    mediaType?: string;
    album?: string;
}

interface MediaStoreSaverPlugin {
    downloadAndSave(options: {
        url: string;
        fileName: string;
        mimeType?: string | null;
        category?: string;
        album?: string;
    }): Promise<MediaStoreSaveResult>;
    saveBase64(options: {
        fileName: string;
        base64: string;
        mimeType?: string | null;
        category?: string;
        album?: string;
    }): Promise<MediaStoreSaveResult>;
}

const mediaStoreSaver = registerPlugin<MediaStoreSaverPlugin>('MediaStoreSaver');

function isNative(): boolean {
    return typeof window !== 'undefined' && Capacitor.isNativePlatform();
}

function mediaCategory(mimeType: string | null | undefined, category?: string): 'image' | 'audio' | 'download' {
    const normalized = (category ?? '').toLowerCase();

    if (normalized === 'image' || normalized === 'audio') {
        return normalized;
    }

    if ((mimeType ?? '').toLowerCase().startsWith('image/')) {
        return 'image';
    }

    if ((mimeType ?? '').toLowerCase().startsWith('audio/')) {
        return 'audio';
    }

    return 'download';
}

function fileToBase64(blob: Blob): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(reader.error ?? new Error('read failed'));
        reader.onload = () => {
            const result = typeof reader.result === 'string' ? reader.result : '';
            const comma = result.indexOf(',');

            resolve(comma >= 0 ? result.slice(comma + 1) : result);
        };
        reader.readAsDataURL(blob);
    });
}

/**
 * Save a captured/picked media file to Android MediaStore so it appears in Gallery/Music/Downloads.
 * No-op on the web; callers can ignore the boolean result.
 */
export async function saveFileToDevice(file: File): Promise<boolean> {
    if (!isNative()) {
        return false;
    }

    try {
        const base64 = await fileToBase64(file);
        await mediaStoreSaver.saveBase64({
            fileName: file.name || 'media',
            base64,
            mimeType: file.type || 'application/octet-stream',
            category: mediaCategory(file.type),
        });

        return true;
    } catch (error) {
        console.warn('MediaStoreSaver.saveBase64 failed', error);

        return false;
    }
}

/**
 * Download an authenticated attachment through the native bridge and store it in MediaStore.
 * Returns null on the web so callers can fall back to a normal anchor navigation.
 */
export async function saveAttachmentToDevice(options: {
    url: string;
    fileName: string;
    mimeType?: string | null;
    category?: string;
}): Promise<MediaStoreSaveResult | null> {
    if (!isNative()) {
        return null;
    }

    const absoluteUrl = new URL(options.url, window.location.origin).toString();

    return mediaStoreSaver.downloadAndSave({
        url: absoluteUrl,
        fileName: options.fileName,
        mimeType: options.mimeType,
        category: mediaCategory(options.mimeType, options.category),
    });
}

function pathFromUrl(url: string): string | null {
    try {
        const parsed = new URL(url);

        if (parsed.protocol === 'mom:') {
            return `/${parsed.host}${parsed.pathname}`.replace(/\/+/g, '/');
        }

        if (['http:', 'https:'].includes(parsed.protocol)) {
            return `${parsed.pathname}${parsed.search}${parsed.hash}`;
        }
    } catch {
        return null;
    }

    return null;
}

async function registerPushToken(token: string): Promise<void> {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    try {
        await fetch('/perangkat', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                token,
                platform: Capacitor.getPlatform() === 'ios' ? 'ios' : 'android',
                device_name: 'Meet-Go APK',
            }),
        });
    } catch (error) {
        console.warn('Push token registration failed', error);
    }
}

async function initializePushNotifications(): Promise<void> {
    if (!isNative() || !Capacitor.isPluginAvailable('PushNotifications')) {
        return;
    }

    const pushEnabled = document.querySelector('meta[name="push-enabled"]')?.getAttribute('content') === '1';

    if (!pushEnabled) {
        return;
    }

    try {
        const { PushNotifications } = await import('@capacitor/push-notifications');
        const permission = await PushNotifications.requestPermissions();

        if (permission.receive !== 'granted') {
            return;
        }

        await PushNotifications.addListener('registration', (token) => {
            void registerPushToken(token.value);
        });

        await PushNotifications.addListener('registrationError', (error) => {
            console.warn('Push registration error', error);
        });

        await PushNotifications.addListener('pushNotificationActionPerformed', (action) => {
            const data = action.notification.data as Record<string, unknown> | undefined;
            const rawUrl = typeof data?.url === 'string' ? data.url : null;

            if (!rawUrl) {
                return;
            }

            try {
                const parsed = new URL(rawUrl, window.location.origin);

                if (parsed.origin === window.location.origin) {
                    router.visit(`${parsed.pathname}${parsed.search}${parsed.hash}`);
                }
            } catch {
                // Ignore malformed notification URLs.
            }
        });

        await PushNotifications.register();
    } catch (error) {
        console.warn('Push notifications unavailable', error);
    }
}

export async function initializeNativeShell(): Promise<void> {
    if (!isNative()) {
        return;
    }

    const [{ App }, { StatusBar, Style }] = await Promise.all([import('@capacitor/app'), import('@capacitor/status-bar')]);

    await App.addListener('appUrlOpen', ({ url }) => {
        const path = pathFromUrl(url);

        if (path) {
            router.visit(path);
        }
    });

    await App.addListener('backButton', ({ canGoBack }) => {
        if (window.location.pathname === '/dashboard' || !canGoBack) {
            void App.exitApp();

            return;
        }

        window.history.back();
    });

    const isDark = document.documentElement.classList.contains('dark');
    await StatusBar.setStyle({ style: isDark ? Style.Light : Style.Dark });
    await StatusBar.setBackgroundColor({ color: isDark ? '#12100e' : '#f7f2ea' });

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        const dark = document.documentElement.classList.contains('dark');
        void StatusBar.setStyle({ style: dark ? Style.Light : Style.Dark });
        void StatusBar.setBackgroundColor({ color: dark ? '#12100e' : '#f7f2ea' });
    });

    void initializePushNotifications();
}

export function isNativePlatform(): boolean {
    return isNative();
}

export async function shareDocument(title: string, url: string): Promise<void> {
    if (isNative()) {
        const { Share } = await import('@capacitor/share');
        await Share.share({ title, text: title, url, dialogTitle: title });

        return;
    }

    if (navigator.share) {
        await navigator.share({ title, text: title, url });

        return;
    }

    await navigator.clipboard.writeText(url);
}
