<script setup lang="ts">
/**
 * Global Admin feature settings for one institute. Each change is pinned to
 * the version last read; a conflict reloads the latest settings. The dialogs
 * say what happens to paused work and to saved Instructor permissions.
 */
import { computed, onMounted, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import { ApiError } from '@/api';
import type { PlatformFeature } from '@/api/features';
import { useDateFormat } from '@/composables/useDateFormat';
import { useFeatureApi } from '@/composables/useFeatureApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

import ConfirmDialog from './ConfirmDialog.vue';
import FormField from './FormField.vue';
import LoadState from './LoadState.vue';
import PanelAlert from './PanelAlert.vue';

const MIN_LENGTH = 10;

const props = defineProps<{ instituteId: string }>();

const { t } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const api = useFeatureApi();
const headingId = useId();

const { data: features, loading, error, run } = useLoader(() => api.platformFeatures(props.instituteId));

const target = ref<PlatformFeature | null>(null);
const reason = ref('');
const busy = ref(false);
const dialogError = ref('');
const notice = ref('');
const noticeTone = ref<'success' | 'warning'>('success');

const disabling = computed(() => target.value?.enabled === true);
const targetName = computed(() => (target.value ? t(`features.names.${target.value.key}`) : ''));

function open(feature: PlatformFeature): void {
    target.value = feature;
    reason.value = '';
    dialogError.value = '';
    notice.value = '';
}

async function confirm(): Promise<void> {
    const current = target.value;

    if (current === null) {
        return;
    }

    if (disabling.value && reason.value.trim().length < MIN_LENGTH) {
        dialogError.value = t('features.admin.dialogs.minLength', { min: formatNumber(MIN_LENGTH) });

        return;
    }

    busy.value = true;
    dialogError.value = '';

    try {
        features.value = await api.updateFeature(
            props.instituteId,
            current.key,
            !current.enabled,
            current.version,
            current.enabled ? reason.value.trim() : null,
        );
        noticeTone.value = 'success';
        notice.value = t(current.enabled ? 'features.admin.disabled' : 'features.admin.enabled', {
            feature: t(`features.names.${current.key}`),
        });
        target.value = null;
    } catch (failure) {
        if (failure instanceof ApiError && failure.code === 'resource.conflict') {
            target.value = null;
            noticeTone.value = 'warning';
            notice.value = t('features.admin.conflict');
            await run();
        } else {
            dialogError.value = Object.values(fieldErrorsOf(failure))[0] ?? errorMessageOf(failure, t);
        }
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <section class="panel-card" :aria-labelledby="headingId">
        <h2 :id="headingId" class="panel-card__title">{{ t('features.admin.heading') }}</h2>
        <p class="panel-card__lede">{{ t('features.admin.lede') }}</p>
        <PanelAlert v-if="notice" :tone="noticeTone" :message="notice" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="features" v-scroll-region class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">
                        {{
                            t('features.admin.heading')
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('features.admin.columns.feature') }}</th>
                            <th scope="col">{{ t('features.admin.columns.status') }}</th>
                            <th scope="col">{{ t('features.admin.columns.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="feature in features" :key="feature.key">
                            <td>
                                {{ t(`features.names.${feature.key}`) }}
                                <span class="data-table__meta">{{ t(`features.descriptions.${feature.key}`) }}</span>
                            </td>
                            <td>
                                <span
                                    class="status-badge"
                                    :class="feature.enabled ? 'status-badge--success' : 'status-badge--warning'"
                                    >{{ t(feature.enabled ? 'features.admin.on' : 'features.admin.off') }}</span
                                >
                                <span v-if="feature.changed_at" class="data-table__meta">{{
                                    t('features.admin.changed', {
                                        name: feature.changed_by?.display_name ?? t('institute.members.unnamed'),
                                        date: formatDateTime(feature.changed_at),
                                    })
                                }}</span>
                                <span v-if="!feature.enabled && feature.reason" class="data-table__meta">{{
                                    t('features.admin.reason', { reason: feature.reason })
                                }}</span>
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="btn btn--ghost btn--sm"
                                    :aria-label="
                                        t(feature.enabled ? 'features.admin.disableFor' : 'features.admin.enableFor', {
                                            feature: t(`features.names.${feature.key}`),
                                        })
                                    "
                                    @click="open(feature)"
                                >
                                    {{ t(feature.enabled ? 'features.admin.disable' : 'features.admin.enable') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </LoadState>

        <ConfirmDialog
            :open="target !== null"
            :title="
                t(disabling ? 'features.admin.dialogs.disableTitle' : 'features.admin.dialogs.enableTitle', {
                    feature: targetName,
                })
            "
            :text="t(disabling ? 'features.admin.dialogs.disableText' : 'features.admin.dialogs.enableText')"
            :confirm-label="
                t(disabling ? 'features.admin.dialogs.confirmDisable' : 'features.admin.dialogs.confirmEnable')
            "
            :busy="busy"
            :danger="disabling"
            :error="dialogError"
            @close="target = null"
            @confirm="confirm"
        >
            <FormField
                v-if="disabling"
                v-slot="{ id: fieldId, describedBy }"
                :label="t('features.admin.dialogs.reason')"
                :hint="t('features.admin.dialogs.reasonHint', { min: formatNumber(MIN_LENGTH) })"
            >
                <textarea
                    :id="fieldId"
                    v-model="reason"
                    class="p-field__control"
                    name="reason"
                    maxlength="500"
                    required
                    :aria-describedby="describedBy"
                ></textarea>
            </FormField>
        </ConfirmDialog>
    </section>
</template>
