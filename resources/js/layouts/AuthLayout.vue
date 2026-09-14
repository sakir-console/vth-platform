<script setup lang="ts">
import '@css/auth/login.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';

const { t } = useI18n();

const POINTS = [
    { key: 'siblings', icon: 'users' },
    { key: 'offline', icon: 'download' },
    { key: 'privacy', icon: 'shield' },
] as const;
</script>

<template>
    <a class="skip-link" href="#auth-card">{{ t('auth.skipToForm') }}</a>

    <main class="auth">
        <aside class="auth__brand">
            <div class="auth__brand-inner">
                <RouterLink class="auth__logo" to="/" :aria-label="t('auth.homeLink')">
                    <ResponsiveImage image="vth-logo" :alt="t('app.logoAlt')" sizes="108px" priority />
                </RouterLink>

                <i18n-t keypath="auth.brand.title" tag="h1" class="auth__brand-title" scope="global">
                    <template #highlight>
                        <span>{{ t('auth.brand.titleHighlight') }}</span>
                    </template>
                </i18n-t>
                <p class="auth__brand-lede">{{ t('auth.brand.lede') }}</p>

                <ul class="auth__points">
                    <li v-for="point in POINTS" :key="point.key">
                        <span class="auth__point-ico"><AppIcon :name="point.icon" /></span>
                        <span
                            ><b>{{ t(`auth.brand.points.${point.key}.title`) }}</b
                            >{{ t(`auth.brand.points.${point.key}.text`) }}</span
                        >
                    </li>
                </ul>
            </div>

            <figure class="auth__art">
                <ResponsiveImage
                    image="siblings-shared-phone"
                    :alt="t('auth.brand.imageAlt')"
                    sizes="(max-width: 980px) 100vw, 50vw"
                />
            </figure>
        </aside>

        <section class="auth__panel">
            <div class="auth__top">
                <RouterLink class="auth__back" to="/"
                    ><AppIcon name="arrow-left" /> {{ t('auth.backToSite') }}</RouterLink
                >
                <div class="auth__top-tools">
                    <LanguageSwitcher surface />
                    <ThemeToggle surface />
                </div>
            </div>

            <div id="auth-card" class="auth__card">
                <slot />
            </div>

            <i18n-t keypath="auth.help.text" tag="p" class="auth__help" scope="global">
                <template #support>
                    <ComingSoonLink><AppIcon name="headset" /> {{ t('auth.help.support') }}</ComingSoonLink>
                </template>
                <template #faq>
                    <RouterLink :to="{ path: '/', hash: '#faq' }">{{ t('auth.help.faq') }}</RouterLink>
                </template>
            </i18n-t>
        </section>
    </main>
</template>
