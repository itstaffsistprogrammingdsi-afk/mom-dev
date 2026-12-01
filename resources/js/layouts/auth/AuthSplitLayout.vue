<script setup lang="ts">
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{
    title?: string;
    description?: string;
    kicker?: string;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="mom-auth">
        <main class="page-shell">
            <section class="login-card" :aria-label="`Halaman masuk ${t('app.name')}`">
                <aside class="visual-panel" :aria-label="t('assistant.mascotAlt')">
                    <div class="mascot-stage">
                        <picture class="mascot-frame">
                            <source srcset="/images/meet-go-mascot-transparent.webp" type="image/webp" />
                            <img src="/images/meet-go-mascot-transparent.png" :alt="t('assistant.mascotAlt')" width="617" height="990" />
                        </picture>
                        <p class="mascot-tagline">{{ t('auth.mascotTagline') }}</p>
                    </div>
                </aside>

                <section class="form-panel">
                    <div class="form-content">
                        <div class="theme-corner flex items-center gap-1">
                            <LocaleSwitcher />
                            <ThemeToggle />
                        </div>

                        <Link :href="route('home')" class="brand" :aria-label="`${t('app.name')} beranda`">
                            <span class="brand-mark" aria-hidden="true"><i></i><i></i></span>
                            <span>{{ t('app.name') }}<span class="brand-period">.</span></span>
                        </Link>

                        <div class="welcome-block">
                            <div class="welcome-kicker">{{ kicker ?? 'Sistem notulensi' }}</div>
                            <h1>{{ title }}</h1>
                            <p>{{ description }}</p>
                        </div>

                        <slot />
                    </div>
                </section>
            </section>
        </main>
    </div>
</template>
