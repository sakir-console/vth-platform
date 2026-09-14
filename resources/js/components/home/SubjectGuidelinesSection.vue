<script setup lang="ts">
/**
 * Subject guideline tabs (WAI-ARIA tabs pattern, automatic activation):
 * Left/Right arrows, Home and End move between tabs and select them; only the
 * selected tab is in the tab order.
 */
import '@css/home/guidelines.css';

import { nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { GUIDELINE_SUBJECTS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();

const baseId = useId();
const active = ref(GUIDELINE_SUBJECTS[0]?.key ?? 'bangla');
const tablist = ref<HTMLElement | null>(null);

const tabId = (key: string) => `${baseId}-tab-${key}`;
const panelId = (key: string) => `${baseId}-panel-${key}`;

async function select(key: string, focus = false): Promise<void> {
    active.value = key;

    if (focus) {
        await nextTick();
        document.getElementById(tabId(key))?.focus();
    }
}

function onKeydown(event: KeyboardEvent): void {
    const keys = GUIDELINE_SUBJECTS.map((subject) => subject.key);
    const current = keys.indexOf(active.value);
    let next: number | null = null;

    switch (event.key) {
        case 'ArrowRight':
            next = (current + 1) % keys.length;
            break;
        case 'ArrowLeft':
            next = (current - 1 + keys.length) % keys.length;
            break;
        case 'Home':
            next = 0;
            break;
        case 'End':
            next = keys.length - 1;
            break;
    }

    const key = next === null ? undefined : keys[next];

    if (key !== undefined) {
        event.preventDefault();
        void select(key, true);
    }
}
</script>

<template>
    <section id="guideline" class="section section--alt">
        <div class="container">
            <SectionHeading
                eyebrow="home.guidelines.eyebrow"
                eyebrow-class="eyebrow--gold"
                title="home.guidelines.title"
                highlight="home.guidelines.titleHighlight"
                lede="home.guidelines.lede"
            />

            <div
                ref="tablist"
                v-reveal
                class="tabs reveal"
                role="tablist"
                :aria-label="t('home.guidelines.tablistLabel')"
                @keydown="onKeydown"
            >
                <button
                    v-for="subject in GUIDELINE_SUBJECTS"
                    :id="tabId(subject.key)"
                    :key="subject.key"
                    type="button"
                    role="tab"
                    class="tab"
                    :class="{ 'is-active': active === subject.key }"
                    :aria-selected="active === subject.key"
                    :aria-controls="panelId(subject.key)"
                    :tabindex="active === subject.key ? 0 : -1"
                    @click="select(subject.key)"
                >
                    {{ t(`home.guidelines.subjects.${subject.key}.tab`) }}
                </button>
            </div>

            <div
                v-for="subject in GUIDELINE_SUBJECTS"
                :id="panelId(subject.key)"
                :key="subject.key"
                v-reveal
                class="guide reveal"
                :class="{ 'is-active': active === subject.key }"
                role="tabpanel"
                :aria-labelledby="tabId(subject.key)"
                :data-panel="subject.key"
            >
                <div>
                    <span class="eyebrow">{{ t(`home.guidelines.subjects.${subject.key}.book`) }}</span>
                    <h3>{{ t(`home.guidelines.subjects.${subject.key}.title`) }}</h3>
                    <p>{{ t(`home.guidelines.subjects.${subject.key}.text`) }}</p>
                    <a class="btn btn--brand" href="#download"
                        >{{ t('home.guidelines.cta') }} <AppIcon name="arrow-right"
                    /></a>
                </div>
                <div class="guide__points">
                    <span v-for="point in subject.points" :key="point.key" class="guide__point"
                        ><span class="icon-tile" :class="`tone-${point.tone}`"><AppIcon :name="point.icon" /></span>
                        {{ t(`home.guidelines.subjects.${subject.key}.points.${point.key}`) }}</span
                    >
                </div>
            </div>
        </div>
    </section>
</template>
