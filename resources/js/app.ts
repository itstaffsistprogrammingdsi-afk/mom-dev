import '@fontsource-variable/plus-jakarta-sans';
import '../css/app.css';
import '../css/auth.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme } from './composables/useAppearance';
import { i18n, i18nReady } from './i18n';
import { clearAllDeks } from './lib/e2e-key-store';
import { initializeNativeShell } from './mobile/native';

router.on('navigate', (event) => {
    const path = new URL(event.detail.page.url, window.location.origin).pathname;

    if (path === '/login' || path === '/') {
        clearAllDeks();
    }
});

const appName = import.meta.env.VITE_APP_NAME || 'Meet-Go';

void i18nReady
    .catch(() => {
        i18n.global.locale.value = 'id';
        document.documentElement.lang = 'id';
    })
    .then(() => {
        createInertiaApp({
            title: (title) => `${title} - ${appName}`,
            resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
            setup({ el, App, props, plugin }) {
                createApp({ render: () => h(App, props) })
                    .use(plugin)
                    .use(ZiggyVue)
                    .use(i18n)
                    .mount(el);
            },
            progress: {
                color: '#4B5563',
            },
        });
    });

// This will set light / dark mode on page load...
initializeTheme();
void initializeNativeShell();

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js', { scope: '/' });
    });
}
