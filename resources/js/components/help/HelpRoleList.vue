<script setup lang="ts">
/**
 * Links to the role guides: large cards on the help index, a compact list
 * under a guide. Each item's heading holds the link; the link's hit area
 * covers the whole card.
 */
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import { type HelpRole, helpRoleKey } from '@/help/types';

withDefaults(
    defineProps<{
        roles: readonly HelpRole[];
        /** The heading level of each item, under the list's own heading. */
        heading?: 'h2' | 'h3';
        variant?: 'cards' | 'compact';
    }>(),
    { heading: 'h2', variant: 'cards' },
);

const { t } = useI18n();

const ICONS: Record<HelpRole, string> = {
    start: 'compass',
    guardian: 'users',
    student: 'cap',
    instructor: 'book',
    'institute-admin': 'building',
    content: 'pen',
    'global-admin': 'shield',
};
</script>

<template>
    <ul class="help-roles" :class="`help-roles--${variant}`" role="list">
        <li
            v-for="role in roles"
            :key="role"
            class="help-role"
            :class="{ 'help-role--start': role === 'start' && variant === 'cards' }"
            :data-role="role"
        >
            <span class="icon-tile help-role__icon" aria-hidden="true"><AppIcon :name="ICONS[role]" /></span>
            <component :is="heading" class="help-role__name">
                <RouterLink class="help-role__link" :to="{ name: 'help-role', params: { role } }">{{
                    t(`help.roles.${helpRoleKey(role)}.name`)
                }}</RouterLink>
            </component>
            <p class="help-role__text">{{ t(`help.roles.${helpRoleKey(role)}.text`) }}</p>
            <p v-if="role === 'start' && variant === 'cards'" class="help-role__badge">
                <span class="chip">{{ t('help.index.startHere') }}</span>
            </p>
        </li>
    </ul>
</template>
