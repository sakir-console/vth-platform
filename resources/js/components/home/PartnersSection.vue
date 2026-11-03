<script setup lang="ts">
/**
 * The homepage's credit strip (owner request 2026-10-27): who gave technical
 * support and who is the patron, each with a logo, just above the footer. The
 * same markup and CSS are in tests/e2e/parity/reference (owner-approved
 * exception to the design copy, CLAUDE.md rules 1 and 11).
 */
import '@css/home/partners.css';

import { useI18n } from 'vue-i18n';

import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import type { ImageName } from '@/content/images';

const { t } = useI18n();

const PARTNERS: readonly { key: 'technical' | 'patron'; image: ImageName }[] = [
    { key: 'technical', image: 'partner-diu-ice' },
    { key: 'patron', image: 'partner-cab' },
];
</script>

<template>
    <section class="partners">
        <div class="container">
            <ul class="partners__list">
                <li v-for="partner in PARTNERS" :key="partner.key" class="partner">
                    <span class="partner__logo">
                        <ResponsiveImage
                            :image="partner.image"
                            :alt="t(`home.partners.${partner.key}.logoAlt`)"
                            sizes="76px"
                        />
                    </span>
                    <p class="partner__text">
                        <span class="partner__role">{{ t(`home.partners.${partner.key}.role`) }}</span>
                        <span class="partner__name">{{ t(`home.partners.${partner.key}.name`) }}</span>
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
