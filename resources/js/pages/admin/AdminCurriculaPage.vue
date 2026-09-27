<script setup lang="ts">
/**
 * Every catalog offering (class × subject) and its curriculum: the current
 * published version and any open draft or review. An author starts the
 * curriculum of an offering here; the API decides who may.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import { ApiError } from '@/api/errors';
import type { CurriculumOffering } from '@/api/curriculum';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StudioStatusBadge from '@/components/studio/StudioStatusBadge.vue';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';
import { studioErrorMessage } from '@/utils/studio';

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const router = useRouter();
const api = useCurriculumApi();
const nav = useAdminNav();

const { data, loading, error, run } = useLoader((signal) => api.offerings(signal));

const level = ref('');
const starting = ref('');
const failure = ref('');

const levels = computed(() => {
    const seen = new Map<string, CurriculumOffering['level']>();

    for (const offering of data.value ?? []) {
        seen.set(offering.level.id, offering.level);
    }

    return [...seen.values()].sort((a, b) => a.level_number - b.level_number);
});

const rows = computed(() =>
    (data.value ?? []).filter((offering) => level.value === '' || offering.level.id === level.value),
);

function nameOf(offering: CurriculumOffering): string {
    return `${localizedName(locale.value, offering.subject.name, offering.subject.name_en)} — ${localizedName(locale.value, offering.level.name, offering.level.name_en)}`;
}

async function start(offering: CurriculumOffering): Promise<void> {
    starting.value = `${offering.level.id}:${offering.subject.id}`;
    failure.value = '';

    try {
        const curriculum = await api.createCurriculum(offering.level.id, offering.subject.id);
        await router.push({ name: 'admin-curriculum', params: { curriculumId: curriculum.id } });
    } catch (reason) {
        // Another author started it meanwhile: open the existing curriculum instead.
        const existing = reason instanceof ApiError ? reason.details.curriculum_id : undefined;

        if (reason instanceof ApiError && reason.code === 'curriculum.duplicate' && typeof existing === 'string') {
            await router.push({ name: 'admin-curriculum', params: { curriculumId: existing } });

            return;
        }

        failure.value = studioErrorMessage(reason, t);
    } finally {
        starting.value = '';
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('curriculum.list.title')"
        :lede="t('curriculum.list.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <PanelAlert v-if="failure" :message="failure" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <form v-if="levels.length > 1" class="panel-card" role="search" novalidate @submit.prevent>
                    <div class="p-filters">
                        <FormField v-slot="{ id }" :label="t('curriculum.list.filterClass')">
                            <select :id="id" v-model="level" class="p-field__control" name="level">
                                <option value="">{{ t('panel.common.all') }}</option>
                                <option v-for="entry in levels" :key="entry.id" :value="entry.id">
                                    {{ localizedName(locale, entry.name, entry.name_en) }}
                                </option>
                            </select>
                        </FormField>
                    </div>
                </form>

                <p v-if="rows.length === 0" class="p-empty">{{ t('curriculum.list.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('curriculum.list.title')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('curriculum.list.columns.offering') }}</th>
                                <th scope="col">{{ t('curriculum.list.columns.current') }}</th>
                                <th scope="col">{{ t('curriculum.list.columns.open') }}</th>
                                <th scope="col">{{ t('curriculum.list.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="offering in rows" :key="`${offering.level.id}:${offering.subject.id}`">
                                <td>
                                    <RouterLink
                                        v-if="offering.curriculum"
                                        :to="{
                                            name: 'admin-curriculum',
                                            params: { curriculumId: offering.curriculum.id },
                                        }"
                                        >{{ nameOf(offering) }}</RouterLink
                                    >
                                    <span v-else>{{ nameOf(offering) }}</span>
                                </td>
                                <td>
                                    <template v-if="offering.curriculum?.current_version">
                                        {{
                                            t('curriculum.versionNumber', {
                                                number: formatInteger(
                                                    offering.curriculum.current_version.version_number,
                                                ),
                                            })
                                        }}
                                        <span class="data-table__meta">{{
                                            offering.curriculum.current_version.textbook_edition
                                        }}</span>
                                    </template>
                                    <span v-else class="p-note">{{ t('curriculum.list.nonePublished') }}</span>
                                </td>
                                <td>
                                    <template v-if="offering.curriculum?.open_version">
                                        <RouterLink
                                            :to="{
                                                name: 'admin-curriculum-version',
                                                params: { curriculumVersionId: offering.curriculum.open_version.id },
                                            }"
                                            >{{
                                                t('curriculum.versionNumber', {
                                                    number: formatInteger(
                                                        offering.curriculum.open_version.version_number,
                                                    ),
                                                })
                                            }}</RouterLink
                                        >
                                        <StudioStatusBadge :status="offering.curriculum.open_version.status" />
                                    </template>
                                    <span v-else class="p-note">—</span>
                                </td>
                                <td>
                                    <button
                                        v-if="offering.allowed_actions.create_curriculum"
                                        type="button"
                                        class="btn btn--brand btn--sm"
                                        :disabled="starting !== ''"
                                        :aria-label="t('curriculum.list.startFor', { name: nameOf(offering) })"
                                        @click="start(offering)"
                                    >
                                        {{ t('curriculum.list.start') }}
                                    </button>
                                    <RouterLink
                                        v-else-if="offering.curriculum"
                                        class="btn btn--ghost btn--sm"
                                        :to="{
                                            name: 'admin-curriculum',
                                            params: { curriculumId: offering.curriculum.id },
                                        }"
                                        :aria-label="t('curriculum.list.openFor', { name: nameOf(offering) })"
                                        >{{ t('curriculum.list.open') }}</RouterLink
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </LoadState>
    </PanelLayout>
</template>
