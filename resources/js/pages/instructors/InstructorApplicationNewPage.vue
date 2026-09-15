<script setup lang="ts">
/**
 * A signed-in account applies to teach at an institute. The account's
 * password and identifiers are never part of the request.
 */
import { nextTick, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import type { InstructorApplicationDraft } from '@/api/instructors';
import InstructorApplicationForm from '@/components/panel/InstructorApplicationForm.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useInstructorApi } from '@/composables/useInstructorApi';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { emptyInstructorDraft, instructorDraftErrors, instructorDraftPayload } from '@/utils/instructors';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const api = useInstructorApi();

const form = ref<HTMLFormElement | null>(null);
const draft = reactive<InstructorApplicationDraft>(emptyInstructorDraft());
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    errors.value = instructorDraftErrors(draft, t);

    if (Object.keys(errors.value).length > 0) {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        const application = await api.apply(instructorDraftPayload(draft));

        await auth.bootstrap(true);
        await router.replace({ name: 'instructor-application', params: { applicationId: application.id } });
    } catch (error) {
        errors.value = fieldErrorsOf(error);
        alert.value = errorMessageOf(error, t);
        await focusFirstError();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout :title="t('instructors.new.title')" :lede="t('instructors.new.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-applications' }">{{
                t('instructors.new.back')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="instructor-new-application">
                <h2 id="instructor-new-application" class="panel-card__title">
                    {{ t('instructors.registration.applicationHeading') }}
                </h2>
                <InstructorApplicationForm :draft="draft" :errors="errors" />
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('instructors.new.submitting') : t('instructors.new.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
