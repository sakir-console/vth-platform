<script setup lang="ts">
/** Learner profile picker (visual). Profiles are passed in; nothing is loaded here. */
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import { useStepFocus } from '@/composables/useStepFocus';

export interface LearnerProfileOption {
    id: string;
    name: string;
    initials: string;
    grade: string;
    tone: 'a' | 'b' | 'c';
}

defineProps<{ profiles: LearnerProfileOption[] }>();

const emit = defineEmits<{ select: [profile: LearnerProfileOption] }>();

const { t } = useI18n();

const list = ref<HTMLElement | null>(null);
const addNoteShown = ref(false);

useStepFocus(() => list.value?.querySelector('button'));
</script>

<template>
    <div class="auth-step is-active" data-step="profile">
        <h2 class="auth-step__title">{{ t('auth.profile.title') }}</h2>
        <p class="auth-step__sub">{{ t('auth.profile.subtitle') }}</p>

        <ul ref="list" class="profiles">
            <li v-for="profile in profiles" :key="profile.id">
                <button type="button" :data-profile="profile.id" @click="emit('select', profile)">
                    <span class="profiles__pic" :data-tone="profile.tone" aria-hidden="true">{{
                        profile.initials
                    }}</span>
                    <span class="profiles__name">{{ profile.name }}</span>
                    <span class="profiles__cls">{{ profile.grade }}</span>
                </button>
            </li>
            <li>
                <button type="button" class="profiles__add" @click="addNoteShown = true">
                    <span class="profiles__pic profiles__pic--add" aria-hidden="true">+</span>
                    <span class="profiles__name">{{ t('auth.profile.add') }}</span>
                    <span class="profiles__cls">{{ t('auth.profile.addHint') }}</span>
                </button>
            </li>
        </ul>

        <p class="auth-step__note auth-step__note--center" role="status">
            <template v-if="addNoteShown">{{ t('auth.profile.addNote') }}</template>
            <i18n-t v-else keypath="auth.profile.guardian" scope="global">
                <template #link>
                    <ComingSoonLink>{{ t('auth.profile.guardianLink') }}</ComingSoonLink>
                </template>
            </i18n-t>
        </p>
    </div>
</template>
