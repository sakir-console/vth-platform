<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ApplicationFieldName, ApplicationFields } from '@/api/institutes';

const props = defineProps<{ fields: ApplicationFields }>();

const { t } = useI18n();

interface Row {
    key: ApplicationFieldName;
    value: string;
    meta?: string;
    ltr?: boolean;
}

const rows = computed<Row[]>(() => {
    const fields = props.fields;
    const label = (group: string, value: string | null) => (value ? t(`${group}.${value}`) : '');

    return [
        { key: 'institute_name', value: fields.institute_name ?? '' },
        { key: 'institute_name_en', value: fields.institute_name_en ?? '' },
        { key: 'institute_type', value: label('panel.instituteTypes', fields.institute_type) },
        {
            key: 'eiin',
            value: fields.has_eiin === false ? t('applications.summary.noEiin') : (fields.eiin ?? ''),
            meta: fields.has_eiin !== false && fields.eiin ? t('applications.summary.eiinNotVerified') : undefined,
            ltr: true,
        },
        { key: 'address_line', value: fields.address_line ?? '' },
        { key: 'division', value: label('panel.locations.divisions', fields.division) },
        { key: 'district', value: label('panel.locations.districts', fields.district) },
        { key: 'upazila', value: fields.upazila ?? '' },
        { key: 'union_name', value: fields.union_name ?? '' },
        { key: 'contact_phone', value: fields.contact_phone ?? '', meta: t('panel.hints.notVerified'), ltr: true },
        { key: 'contact_email', value: fields.contact_email ?? '', ltr: true },
        { key: 'head_name', value: fields.head_name ?? '' },
        { key: 'head_designation', value: fields.head_designation ?? '' },
    ];
});
</script>

<template>
    <dl class="p-facts">
        <div v-for="row in rows" :key="row.key">
            <dt>{{ t(`panel.fields.${row.key}`) }}</dt>
            <dd>
                <span :dir="row.ltr && row.value ? 'ltr' : undefined">{{
                    row.value || t('panel.common.notProvided')
                }}</span>
                <span v-if="row.meta && row.value" class="p-facts__meta">{{ row.meta }}</span>
            </dd>
        </div>
    </dl>
</template>
