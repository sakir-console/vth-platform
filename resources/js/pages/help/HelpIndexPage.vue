<script setup lang="ts">
/** The user guide's start page: pick your role (owner request 2026-10-08). */
import '@css/help/help.css';

import { useI18n } from 'vue-i18n';

import HelpRoleList from '@/components/help/HelpRoleList.vue';
import { HELP_ROLES } from '@/help/types';
import PublicLayout from '@/layouts/PublicLayout.vue';

const { t } = useI18n();
</script>

<template>
    <PublicLayout>
        <div class="help">
            <div class="container">
                <header class="help-head">
                    <p class="eyebrow">{{ t('help.index.eyebrow') }}</p>
                    <h1>{{ t('help.index.title') }}</h1>
                    <p class="help-head__intro">{{ t('help.index.lede') }}</p>
                </header>

                <nav :aria-label="t('help.index.listLabel')">
                    <HelpRoleList :roles="HELP_ROLES" heading="h2" variant="cards" />
                </nav>
            </div>
        </div>
    </PublicLayout>
</template>
