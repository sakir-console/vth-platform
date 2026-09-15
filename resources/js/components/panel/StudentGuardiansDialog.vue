<script setup lang="ts">
/**
 * A student member's verified guardians, for Institute Admins who may view
 * guardian links: name, relationship, primary badge and masked mobile number
 * only. The API scopes the list to the institute in the path and never
 * returns notes, pending or revoked links. Focus stays inside while open and
 * returns to the opening button afterwards; Escape closes.
 */
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { StudentGuardians } from '@/api/guardians';
import type { InstituteMember } from '@/api/institutes';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { vScrollRegion } from '@/directives/scrollRegion';

import LoadState from './LoadState.vue';

const props = defineProps<{ instituteId: string; member: InstituteMember | null }>();
const emit = defineEmits<{ close: [] }>();

const { t } = useI18n();
const api = useGuardianApi();

const dialog = ref<HTMLElement | null>(null);
const open = computed(() => props.member !== null);
const titleId = useId();
const loading = ref(false);
const error = shallowRef<unknown>(null);
const result = shallowRef<StudentGuardians | null>(null);
let latest = 0;

const title = computed(() =>
    t('guardians.members.title', {
        name: props.member?.user.display_name ?? t('institute.members.unnamed'),
    }),
);

useFocusTrap(dialog, open);

async function load(): Promise<void> {
    const member = props.member;

    if (member === null) {
        return;
    }

    const request = ++latest;
    loading.value = true;
    error.value = null;
    result.value = null;

    try {
        const guardians = await api.studentGuardians(props.instituteId, member.id);

        if (request === latest) {
            result.value = guardians;
        }
    } catch (failure) {
        if (request === latest) {
            error.value = failure;
        }
    } finally {
        if (request === latest) {
            loading.value = false;
        }
    }
}

watch(
    () => props.member?.id,
    (id) => {
        if (id === undefined) {
            // Ignore any answer still on its way for a closed dialog.
            latest++;
            result.value = null;
            error.value = null;

            return;
        }

        void load();
    },
    { immediate: true },
);

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        emit('close');
    }
}
</script>

<template>
    <div v-if="member" class="p-dialog-backdrop" @keydown="onKeydown">
        <div
            ref="dialog"
            class="p-dialog"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            :aria-busy="loading ? 'true' : undefined"
            data-testid="student-guardians-dialog"
        >
            <h2 :id="titleId" class="p-dialog__title">{{ title }}</h2>

            <LoadState :loading="loading" :error="error" @retry="load">
                <template v-if="result">
                    <p v-if="result.guardians.length === 0" class="p-empty">{{ t('guardians.members.empty') }}</p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    title
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('guardians.members.columns.name') }}</th>
                                    <th scope="col">{{ t('guardians.members.columns.relationship') }}</th>
                                    <th scope="col">{{ t('guardians.members.columns.phone') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="guardian in result.guardians" :key="guardian.link_id">
                                    <td>
                                        {{ guardian.display_name ?? t('institute.members.unnamed') }}
                                        <span v-if="guardian.is_primary" class="status-badge status-badge--success">{{
                                            t('guardians.primary')
                                        }}</span>
                                    </td>
                                    <td>{{ t(`guardians.relationship.${guardian.relationship}`) }}</td>
                                    <td>
                                        <span v-if="guardian.phone" class="data-table__nowrap" dir="ltr">{{
                                            guardian.phone
                                        }}</span>
                                        <template v-else>{{ t('guardians.members.noPhone') }}</template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="p-note">{{ t('guardians.members.privacy') }}</p>
                </template>
            </LoadState>

            <div class="p-actions">
                <button type="button" class="btn btn--ghost" @click="emit('close')">
                    {{ t('panel.common.close') }}
                </button>
            </div>
        </div>
    </div>
</template>
