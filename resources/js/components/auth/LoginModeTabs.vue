<script setup lang="ts">
/**
 * Guardian / Student choice on /login. It only changes the identifier field's
 * label, input type and help text; it is never sent as a role.
 */
import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

export type LearnerAudience = 'guardian' | 'student';

const audience = defineModel<LearnerAudience>({ required: true });

const { t } = useI18n();
const name = useId();

const OPTIONS: LearnerAudience[] = ['guardian', 'student'];
</script>

<template>
    <fieldset class="login-modes">
        <legend class="sr-only">{{ t('auth.login.modesLabel') }}</legend>
        <label v-for="option in OPTIONS" :key="option" class="login-modes__option">
            <input v-model="audience" type="radio" :name="name" :value="option" />
            <span>{{ t(`auth.login.modes.${option}`) }}</span>
        </label>
    </fieldset>
</template>
