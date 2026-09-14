import { useLocaleStore } from '@/stores/locale';

import { createApiClient } from './client';

export const api = createApiClient({
    baseUrl: '/api/v1',
    getLocale: () => useLocaleStore().locale,
});

export { ApiError, CLIENT_ERROR_CODES } from './errors';
export type { DataResponse } from './client';
