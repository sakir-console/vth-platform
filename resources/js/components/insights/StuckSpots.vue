<script setup lang="ts">
/**
 * "যে পাঠে বেশি ‘বুঝিনি’" (§9.3, section 4): up to five lessons with how many
 * children tapped and how often — never names (only spots with at least
 * `min` children arrive, the server's configured minimum, D-215). A lesson or refresher links to the Phase 3 lesson
 * page of the class; a practice set shows its title without a link (that page
 * places lessons and refreshers only).
 */
import '@css/panel/insights.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { StuckSpot } from '@/api/insights';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';

defineProps<{ spots: StuckSpot[]; days: number; min: number; instituteId: string; assignmentId: string }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
</script>

<template>
    <div class="insight-section" data-testid="stuck-spots">
        <p v-if="spots.length === 0" class="p-empty">
            {{ t('insights.class.stuckSpotsNone', { min: formatInteger(min), days: formatInteger(days) }) }}
        </p>
        <div v-else v-scroll-region class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">
                    {{
                        t('insights.class.stuckSpots')
                    }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('insights.class.columns.lesson') }}</th>
                        <th scope="col">{{ t('insights.class.columns.taps') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="spot in spots" :key="spot.content_id" data-testid="stuck-spot">
                        <th scope="row">
                            <RouterLink
                                v-if="spot.kind !== 'practice'"
                                :to="{
                                    name: 'instructor-class-lesson',
                                    params: { instituteId, assignmentId, contentId: spot.content_id },
                                }"
                                :lang="spot.lang"
                                >{{ spot.title }}</RouterLink
                            >
                            <span v-else :lang="spot.lang">{{ spot.title }}</span>
                            <span class="data-table__meta">{{ t(`insights.class.stuckSpotKinds.${spot.kind}`) }}</span>
                        </th>
                        <td>
                            {{
                                t('insights.class.stuckSpotLine', {
                                    students: formatInteger(spot.students),
                                    taps: formatInteger(spot.taps),
                                })
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
