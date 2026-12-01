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
            <section class="login-card">
                <aside class="visual-panel">
                    <Link :href="route('home')" class="brand" :aria-label="`${t('app.name')} beranda`">
                        <span class="brand-mark" aria-hidden="true"><i></i><i></i></span>
                        <span>{{ t('app.name') }}<span class="brand-period">.</span></span>
                    </Link>

                    <div class="visual-main">
                        <div class="mascot-stage">
                            <picture class="mascot-frame">
                                <source srcset="/images/meet-go-mascot-transparent.webp" type="image/webp" />
                                <img
                                    src="/images/meet-go-mascot-transparent.png"
                                    :alt="t('auth.mascotAlt')"
                                    width="617"
                                    height="990"
                                    loading="eager"
                                    fetchpriority="high"
                                />
                            </picture>
                        </div>

                        <div class="visual-copy">
                            <h2>{{ t('auth.heroTitle') }}</h2>
                            <p>{{ t('auth.heroDescription') }}</p>
                        </div>
                    </div>
                </aside>

                <section class="form-panel">
                    <div class="theme-corner">
                        <LocaleSwitcher />
                        <ThemeToggle />
                    </div>

                    <div class="form-content">
                        <Link :href="route('home')" class="brand brand-mobile" :aria-label="`${t('app.name')} beranda`">
                            <span class="brand-mark" aria-hidden="true"><i></i><i></i></span>
                            <span>{{ t('app.name') }}<span class="brand-period">.</span></span>
                        </Link>

                        <div class="welcome-block">
                            <p v-if="kicker" class="welcome-kicker">{{ kicker }}</p>
                            <h1>{{ title }}</h1>
                            <p v-if="description" class="welcome-desc">{{ description }}</p>
                        </div>

                        <slot />
                    </div>
                </section>
            </section>
        </main>
    </div>
</template>
