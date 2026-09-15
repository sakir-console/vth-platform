<script setup lang="ts">
/** An existing account starts a draft; no second account is created. */
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import { type ApplicationFields, emptyApplicationFields } from '@/api/institutes';
import InstituteFieldsForm from '@/components/panel/InstituteFieldsForm.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const api = useInstituteApi();

const form = ref<HTMLFormElement | null>(null);
const fields = ref<ApplicationFields>(emptyApplicationFields());
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);

async function submit(): Promise<void> {
    busy.value = true;
    alert.value = '';
    errors.value = {};

    try {
        const application = await api.createApplication(fields.value);
        await auth.bootstrap(true);
        await router.replace({ name: 'application-edit', params: { applicationId: application.id } });
    } catch (error) {
        errors.value = fieldErrorsOf(error);
        alert.value = errorMessageOf(error, t);
        await nextTick();
        form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout :title="t('applications.new.title')" :lede="t('applications.new.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'applications' }">{{
                t('applications.detail.back')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="panel-card p-form" novalidate @submit.prevent="submit">
            <InstituteFieldsForm v-model="fields" :errors="errors" />
            <div class="p-actions">
                <button type="submit" class="btn btn--brand" :disabled="busy" :aria-busy="busy ? 'true' : undefined">
                    {{ busy ? t('panel.common.saving') : t('applications.new.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
