<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import StoreBadge from '@/components/ui/StoreBadge.vue';
import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { FOOTER_COLUMNS, SOCIALS } from '@/content/home';

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const year = computed(() => formatInteger(new Date().getFullYear()));

function scrollToTop(event: MouseEvent): void {
    event.preventDefault();
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
}
</script>

<template>
    <footer class="footer">
        <div class="container">
            <div class="footer__grid">
                <div class="footer__brand">
                    <a class="logo" href="/" :aria-label="t('app.homeLink')" @click="scrollToTop">
                        <ResponsiveImage
                            image="vth-logo"
                            class="logo__img logo__img--footer"
                            :alt="t('app.logoAlt')"
                            sizes="108px"
                        />
                    </a>
                    <p class="footer__about">{{ t('home.footer.about') }}</p>
                    <div class="footer__stores">
                        <StoreBadge store="googlePlay" />
                        <StoreBadge store="appStore" short />
                    </div>
                </div>

                <div v-for="column in FOOTER_COLUMNS" :key="column.key" class="footer__col">
                    <h5>{{ t(`home.footer.columns.${column.key}.title`) }}</h5>
                    <ul>
                        <li v-for="link in column.links" :key="link.key">
                            <a v-if="link.href" :href="link.href">{{
                                t(`home.footer.columns.${column.key}.${link.key}`)
                            }}</a>
                            <ComingSoonLink v-else>{{
                                t(`home.footer.columns.${column.key}.${link.key}`)
                            }}</ComingSoonLink>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="footer__news">
                <p>
                    <b>{{ t('home.footer.newsletter.title') }}</b>
                    {{ t('home.footer.newsletter.text') }}
                </p>
                <!-- Newsletter sign-up is not available yet: visible but disabled, no submission. -->
                <form class="news-form" novalidate @submit.prevent>
                    <input
                        type="email"
                        :placeholder="t('home.footer.newsletter.placeholder')"
                        :aria-label="t('home.footer.newsletter.emailLabel')"
                        disabled
                    />
                    <button class="btn btn--accent" type="submit" disabled>
                        {{ t('home.footer.newsletter.comingSoon') }}
                    </button>
                </form>
            </div>

            <div class="footer__bottom">
                <p>{{ t('home.footer.copyright', { year }) }}</p>
                <div class="socials">
                    <ComingSoonLink v-for="social in SOCIALS" :key="social.key" :label="t(`social.${social.key}`)">
                        <AppIcon :name="social.icon" />
                    </ComingSoonLink>
                </div>
            </div>
        </div>
    </footer>
</template>
