<script setup lang="ts">
/**
 * The picture of one of the 11 badges (D-194), drawn inline. Always
 * decorative and always beside the badge's text name. A badge not yet
 * earned is drawn as an outline. The number on a count medal is written in
 * the interface language's digits (৫ on a Bangla page, 5 in English).
 */
import { computed } from 'vue';

import type { BadgeKey } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = withDefaults(defineProps<{ badge: BadgeKey; earned?: boolean }>(), { earned: true });

type Glyph = 'book' | 'star' | 'steps' | 'sun' | 'flag';

/** Each badge: its glyph and, for count badges, the number shown on the medal. */
const BADGES: Record<BadgeKey, { glyph: Glyph; count: number | null }> = {
    first_lesson: { glyph: 'book', count: null },
    lessons_5: { glyph: 'book', count: 5 },
    lessons_20: { glyph: 'book', count: 20 },
    first_mastered: { glyph: 'star', count: null },
    mastered_10: { glyph: 'star', count: 10 },
    topic_mastered: { glyph: 'flag', count: null },
    foundation_fixed: { glyph: 'steps', count: null },
    refreshers_5: { glyph: 'star', count: 5 },
    streak_3: { glyph: 'sun', count: 3 },
    streak_7: { glyph: 'sun', count: 7 },
    streak_30: { glyph: 'sun', count: 30 },
};

const { formatInteger } = useLocaleFormat();
const look = computed(() => BADGES[props.badge]);
const count = computed(() => (look.value.count === null ? null : formatInteger(look.value.count)));
</script>

<template>
    <svg
        class="badge-icon"
        :class="[`badge-icon--${badge}`, { 'badge-icon--open': !earned }]"
        viewBox="0 0 48 48"
        aria-hidden="true"
        focusable="false"
        :data-badge="badge"
    >
        <path class="badge-icon__ribbon" d="M16 30l-5 15 7-3 4 5 4-13M32 30l5 15-7-3-4 5-4-13" />
        <circle class="badge-icon__medal" cx="24" cy="21" r="15" />
        <g class="badge-icon__glyph">
            <path
                v-if="look.glyph === 'book'"
                d="M15 15c3-1.5 6-1.5 9 .5 3-2 6-2 9-.5v12c-3-1.5-6-1.5-9 .5-3-2-6-2-9-.5z"
            />
            <path
                v-else-if="look.glyph === 'star'"
                d="M24 11.5l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L24 25.2l-5.4 3 1.1-6.1-4.5-4.2 6.1-.8z"
            />
            <path v-else-if="look.glyph === 'steps'" d="M14 28h7v-5h6v-5h7v-5" fill="none" stroke-width="3" />
            <path
                v-else-if="look.glyph === 'flag'"
                d="M18 30V12M18 13h13l-3 4.5 3 4.5H18"
                fill="none"
                stroke-width="2.6"
            />
            <circle v-else cx="24" cy="20" r="6" />
        </g>
        <text v-if="count" class="badge-icon__count" x="24" y="33" text-anchor="middle">{{ count }}</text>
    </svg>
</template>
