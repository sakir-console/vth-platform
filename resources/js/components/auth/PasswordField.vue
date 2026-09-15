<script setup lang="ts">
import { ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{
        label: string;
        autocomplete: 'current-password' | 'new-password';
        error?: string;
        hintId?: string;
        name?: string;
    }>(),
    { error: '', hintId: undefined, name: 'password' },
);

const model = defineModel<string>({ required: true });

const { t } = useI18n();

const inputId = useId();
const errorId = useId();
const input = ref<HTMLInputElement | null>(null);
const visible = ref(false);

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="field" :class="{ 'is-invalid': props.error }">
        <label class="field__label" :for="inputId">{{ props.label }}</label>
        <span class="field__box">
            <input
                :id="inputId"
                ref="input"
                v-model="model"
                :name="props.name"
                :type="visible ? 'text' : 'password'"
                :autocomplete="props.autocomplete"
                autocapitalize="none"
                spellcheck="false"
                :aria-invalid="props.error ? 'true' : undefined"
                :aria-describedby="[errorId, props.hintId].filter(Boolean).join(' ')"
                required
            />
            <button
                type="button"
                class="field__toggle"
                :aria-pressed="visible ? 'true' : 'false'"
                :aria-controls="inputId"
                :aria-label="visible ? t('auth.password.hide') : t('auth.password.show')"
                @click="visible = !visible"
            >
                {{ visible ? t('auth.password.hideShort') : t('auth.password.showShort') }}
            </button>
        </span>
        <span :id="errorId" class="field__err">{{ props.error }}</span>
    </div>
</template>
