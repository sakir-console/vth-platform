<script setup lang="ts">
/**
 * A badge's name. A topic badge is named by its topic's reviewed title, which
 * keeps its own language (D-194).
 */
import { useI18n } from 'vue-i18n';

import type { BadgeKey, BadgeView } from '@/api/learning';

defineProps<{ badge: { key: BadgeKey; topic: BadgeView['topic'] } }>();

const { t } = useI18n();
</script>

<template>
    <i18n-t
        v-if="badge.key === 'topic_mastered' && badge.topic"
        keypath="learning.rewards.badges.topic_mastered.title"
        tag="span"
        scope="global"
    >
        <template #topic>
            <span :lang="badge.topic.lang">{{ badge.topic.title }}</span>
        </template>
    </i18n-t>
    <span v-else-if="badge.key === 'topic_mastered'">{{ t('learning.rewards.topicAny') }}</span>
    <span v-else>{{ t(`learning.rewards.badges.${badge.key}.title`) }}</span>
</template>
