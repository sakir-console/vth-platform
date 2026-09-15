<script setup lang="ts">
/**
 * Editing a draft or an application waiting for more information: institute
 * details, documents and (re)submission. Saving is pinned to the version the
 * page loaded; a newer version asks the applicant to reload.
 */
import { computed, onMounted, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { ApiError } from '@/api';
import {
    APPLICATION_FIELD_NAMES,
    type ApplicationDocument,
    type ApplicationFields,
    emptyApplicationFields,
} from '@/api/institutes';
import DocumentList from '@/components/panel/DocumentList.vue';
import DocumentUploader from '@/components/panel/DocumentUploader.vue';
import FormField from '@/components/panel/FormField.vue';
import InstituteFieldsForm from '@/components/panel/InstituteFieldsForm.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useInstituteApi();

const id = computed(() => String(route.params.applicationId));
const {
    data: application,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.getApplication(id.value, signal), {
    scope: useRouteScope('applicationId'),
    reset: () => {
        fields.value = emptyApplicationFields();
        savedFields.value = '';
        errors.value = {};
        alert.value = '';
        conflict.value = false;
        notice.value = '';
        uploadError.value = '';
        declaration.value = false;
        responseNote.value = '';
    },
    reload: load,
});

const fields = ref<ApplicationFields>(emptyApplicationFields());
const savedFields = ref('');
const errors = ref<Record<string, string>>({});
const alert = ref('');
const conflict = ref(false);
const notice = ref('');
const saving = ref(false);
const uploading = ref(false);
const uploadError = ref('');
const deletingId = ref<string | null>(null);
const submitting = ref(false);
const declaration = ref(false);
const responseNote = ref('');
const uploader = ref<InstanceType<typeof DocumentUploader> | null>(null);
const declarationErrorId = useId();

const dirty = computed(() => JSON.stringify(fields.value) !== savedFields.value);

function pick(source: ApplicationFields): ApplicationFields {
    return Object.fromEntries(
        APPLICATION_FIELD_NAMES.map((name) => [name, source[name]]),
    ) as unknown as ApplicationFields;
}

function remember(source: ApplicationFields): void {
    fields.value = pick(source);
    savedFields.value = JSON.stringify(fields.value);
}

function fail(failure: unknown): void {
    errors.value = fieldErrorsOf(failure);
    alert.value = errorMessageOf(failure, t);
    conflict.value = failure instanceof ApiError && failure.code === 'resource.conflict';
}

async function load(): Promise<void> {
    alert.value = '';
    conflict.value = false;
    await run();

    const loaded = application.value;

    if (loaded === null) {
        return;
    }

    if (!loaded.allowed_actions.update) {
        await router.replace({ name: 'application', params: { applicationId: loaded.id } });

        return;
    }

    remember(loaded.fields);
}

async function save(): Promise<void> {
    const stillCurrent = sameScope();
    if (application.value === null) {
        return;
    }

    saving.value = true;
    alert.value = '';
    notice.value = '';
    errors.value = {};

    try {
        const updated = await api.updateApplication(application.value.id, application.value.version, fields.value);
        if (!stillCurrent()) {
            return;
        }
        application.value = updated;
        remember(updated.fields);
        notice.value = t('panel.common.saved');
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        fail(failure);
    } finally {
        saving.value = false;
    }
}

async function refreshDocuments(): Promise<void> {
    const stillCurrent = sameScope();
    const fresh = await api.getApplication(id.value);
    if (!stillCurrent()) {
        return;
    }

    if (application.value !== null) {
        application.value = {
            ...fresh,
            version: application.value.version === fresh.version ? fresh.version : fresh.version,
        };
    }
}

async function upload(file: File): Promise<void> {
    const stillCurrent = sameScope();
    if (application.value === null) {
        return;
    }

    uploading.value = true;
    uploadError.value = '';
    notice.value = '';

    try {
        await api.uploadDocument(application.value.id, file);
        if (!stillCurrent()) {
            return;
        }
        uploader.value?.reset();
        await refreshDocuments();
        notice.value = t('applications.documents.uploaded');
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        uploadError.value = fieldErrorsOf(failure).file ?? errorMessageOf(failure, t);
    } finally {
        uploading.value = false;
    }
}

async function remove(document: ApplicationDocument): Promise<void> {
    const stillCurrent = sameScope();
    if (application.value === null) {
        return;
    }

    deletingId.value = document.id;
    alert.value = '';

    try {
        await api.deleteDocument(application.value.id, document.id);
        if (!stillCurrent()) {
            return;
        }
        await refreshDocuments();
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        fail(failure);
    } finally {
        deletingId.value = null;
    }
}

async function submit(): Promise<void> {
    const stillCurrent = sameScope();
    if (application.value === null) {
        return;
    }

    alert.value = '';
    errors.value = {};

    if (dirty.value) {
        alert.value = t('applications.edit.unsaved');

        return;
    }

    if (!declaration.value) {
        errors.value = { declaration_accepted: t('applications.edit.declarationRequired') };

        return;
    }

    submitting.value = true;

    try {
        await api.submitApplication(application.value.id, application.value.version, responseNote.value.trim() || null);
        if (!stillCurrent()) {
            return;
        }
        await auth.bootstrap(true);
        await router.push({ name: 'application', params: { applicationId: application.value.id } });
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        fail(failure);
    } finally {
        submitting.value = false;
    }
}

onMounted(load);
</script>

<template>
    <PanelLayout :title="t('applications.edit.title')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'application', params: { applicationId: id } }">{{
                t('applications.edit.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="load">
            <template v-if="application">
                <PanelAlert
                    v-if="application.feedback && application.status === 'more_information_required'"
                    tone="warning"
                    :title="t('applications.detail.feedbackHeading')"
                    :message="application.feedback.note"
                />
                <PanelAlert v-if="alert" :message="alert">
                    <div v-if="conflict" class="p-actions">
                        <button type="button" class="btn btn--ghost btn--sm" @click="load">
                            {{ t('panel.common.reload') }}
                        </button>
                    </div>
                </PanelAlert>
                <PanelAlert v-if="notice" tone="success" :message="notice" />

                <section class="panel-card" aria-labelledby="edit-details">
                    <h2 id="edit-details" class="panel-card__title">{{ t('applications.edit.detailsHeading') }}</h2>
                    <form class="p-form" novalidate @submit.prevent="save">
                        <InstituteFieldsForm v-model="fields" :errors="errors" />
                        <div class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand"
                                :disabled="saving || !dirty"
                                :aria-busy="saving ? 'true' : undefined"
                            >
                                {{ saving ? t('panel.common.saving') : t('panel.common.save') }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="panel-card" aria-labelledby="edit-documents">
                    <h2 id="edit-documents" class="panel-card__title">{{ t('applications.edit.documentsHeading') }}</h2>
                    <p class="panel-card__lede">
                        {{
                            t('applications.edit.documentsLede', {
                                max: formatNumber(application.limits.max_documents),
                            })
                        }}
                    </p>
                    <PanelAlert v-if="errors.documents" :message="errors.documents" />
                    <DocumentList
                        :documents="application.documents"
                        :href-for="(document) => api.documentUrl(application!.id, document.id)"
                        deletable
                        :busy-id="deletingId"
                        @delete="remove"
                    />
                    <p v-if="application.status === 'more_information_required'" class="p-note">
                        {{ t('applications.documents.removeNote') }}
                    </p>
                    <DocumentUploader
                        ref="uploader"
                        :limits="application.limits"
                        :count="application.documents.length + application.uploads_in_progress"
                        :busy="uploading"
                        :error="uploadError"
                        @upload="upload"
                    />
                </section>

                <section class="panel-card" aria-labelledby="edit-submit">
                    <h2 id="edit-submit" class="panel-card__title">{{ t('applications.edit.submitHeading') }}</h2>
                    <p class="panel-card__lede">{{ t('applications.edit.submitLede') }}</p>
                    <form class="p-form" novalidate @submit.prevent="submit">
                        <FormField
                            v-if="application.status === 'more_information_required'"
                            v-slot="{ id: noteId, describedBy }"
                            :label="t('applications.edit.responseNote')"
                            optional
                        >
                            <textarea
                                :id="noteId"
                                v-model="responseNote"
                                class="p-field__control"
                                name="response_note"
                                maxlength="2000"
                                :aria-describedby="describedBy"
                            ></textarea>
                        </FormField>

                        <div class="p-field" :class="{ 'is-invalid': errors.declaration_accepted }">
                            <label class="p-check">
                                <input
                                    v-model="declaration"
                                    type="checkbox"
                                    name="declaration_accepted"
                                    :aria-invalid="errors.declaration_accepted ? 'true' : undefined"
                                    :aria-describedby="declarationErrorId"
                                />
                                <span>{{ t('applications.edit.declaration') }}</span>
                            </label>
                            <span :id="declarationErrorId" class="p-field__error">{{
                                errors.declaration_accepted
                            }}</span>
                        </div>

                        <div class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand btn--lg"
                                :disabled="submitting"
                                :aria-busy="submitting ? 'true' : undefined"
                            >
                                {{
                                    submitting
                                        ? t('applications.edit.submitting')
                                        : application.submission_count > 0
                                          ? t('applications.edit.resubmit')
                                          : t('applications.edit.submit')
                                }}
                            </button>
                        </div>
                    </form>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
