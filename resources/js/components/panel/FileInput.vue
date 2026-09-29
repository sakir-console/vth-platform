<script setup lang="ts">
/**
 * A file control in the interface language. The browser's own control shows
 * "Choose File / No file chosen" in the browser's language, so the native
 * input is visually hidden (still focusable, still named by the field label
 * and still what keyboard and screen-reader users operate), and a styled
 * button and the chosen file name are drawn beside it. The button only
 * forwards a mouse click; it is hidden from assistive technology.
 */
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{
        id: string;
        name: string;
        accept: string;
        describedBy?: string;
        invalid?: boolean;
        dataPath?: string;
        /** Several files at once (their names are listed). */
        multiple?: boolean;
        disabled?: boolean;
        /** A test id for the native input. */
        testid?: string;
    }>(),
    { describedBy: '', invalid: false, dataPath: undefined, multiple: false, disabled: false, testid: undefined },
);

const emit = defineEmits<{ change: [file: File | null, event: Event] }>();

const { t } = useI18n();
const nameId = useId();
const input = ref<HTMLInputElement | null>(null);
const chosen = ref('');

const describedBy = computed(() => [nameId, props.describedBy].filter(Boolean).join(' '));

function change(event: Event): void {
    const files = [...((event.target as HTMLInputElement).files ?? [])];
    const file = files[0] ?? null;
    chosen.value = files.map((entry) => entry.name).join(', ');
    emit('change', file, event);
}

function open(): void {
    input.value?.click();
}

/** Clears the chosen file, for example after an upload. */
function clear(): void {
    chosen.value = '';

    if (input.value !== null) {
        input.value.value = '';
    }
}

defineExpose({ clear, focus: () => input.value?.focus() });
</script>

<template>
    <div class="p-file" :class="{ 'is-invalid': invalid }">
        <input
            :id="id"
            ref="input"
            class="p-file__input"
            type="file"
            :name="name"
            :data-path="dataPath"
            :accept="accept"
            :multiple="multiple"
            :disabled="disabled"
            :data-testid="testid"
            :aria-describedby="describedBy"
            :aria-invalid="invalid ? 'true' : undefined"
            @change="change"
        />
        <button
            type="button"
            class="btn btn--ghost btn--sm p-file__button"
            tabindex="-1"
            aria-hidden="true"
            :disabled="disabled"
            @click="open"
        >
            {{ t('panel.common.chooseFile') }}
        </button>
        <span :id="nameId" class="p-file__name" :class="{ 'is-empty': chosen === '' }" data-testid="file-name">{{
            chosen || t('panel.common.noFileChosen')
        }}</span>
    </div>
</template>
