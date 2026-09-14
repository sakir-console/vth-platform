<script setup lang="ts">
/**
 * Visual fixtures for the login interface (local and testing environments
 * only; the server returns 404 elsewhere and the client does not register the
 * route). Renders each approved login state with sample data for visual and
 * component tests. No codes are generated or accepted and no session exists.
 */
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import LoginSteps, { type LoginStep } from '@/components/auth/LoginSteps.vue';
import OtpStep from '@/components/auth/OtpStep.vue';
import PhoneStep from '@/components/auth/PhoneStep.vue';
import ProfileStep, { type LearnerProfileOption } from '@/components/auth/ProfileStep.vue';
import WelcomeStep from '@/components/auth/WelcomeStep.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { FIXTURE_PHONE, fixtureProfiles, isLoginFixtureState } from '@/fixtures/login';
import AuthLayout from '@/layouts/AuthLayout.vue';
import NotFoundPage from '@/pages/NotFoundPage.vue';

const props = defineProps<{ state: string }>();

const { t } = useI18n();
const { locale } = useLocaleFormat();

const pending = ref(false);
const selected = ref<LearnerProfileOption | null>(null);

const profiles = computed(() => fixtureProfiles(locale.value));
const known = computed(() => isLoginFixtureState(props.state));

const step = computed<LoginStep>(() => {
    if (props.state.startsWith('otp')) {
        return 'otp';
    }

    if (props.state === 'profile') {
        return 'profile';
    }

    return props.state === 'welcome' ? 'done' : 'phone';
});

const welcomeName = computed(() => selected.value?.name ?? profiles.value[0]?.name ?? '');
</script>

<template>
    <NotFoundPage v-if="!known" />
    <AuthLayout v-else>
        <LoginSteps :current="step" />

        <PhoneStep
            v-if="state === 'phone'"
            :notice="pending ? t('auth.phone.pending') : ''"
            @submit="pending = true"
            @edit="pending = false"
        />
        <PhoneStep v-else-if="state === 'phone-error'" initial-error="required" />
        <PhoneStep v-else-if="state === 'loading'" :initial-value="FIXTURE_PHONE" busy :autofocus="false" />
        <OtpStep v-else-if="state === 'otp'" :phone="FIXTURE_PHONE" />
        <OtpStep v-else-if="state === 'otp-error'" :phone="FIXTURE_PHONE" initial-error />
        <ProfileStep
            v-else-if="state === 'profile' && selected === null"
            :profiles="profiles"
            @select="selected = $event"
        />
        <WelcomeStep v-else :name="welcomeName" />
    </AuthLayout>
</template>
