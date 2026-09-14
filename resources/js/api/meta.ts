import type { DataResponse } from './client';
import { api } from './index';

export interface ApiLocale {
    code: string;
    name: string;
    native_name: string;
    dir: 'ltr' | 'rtl';
}

export interface ApiMeta {
    api_version: string;
    locale: string;
    default_locale: string;
    supported_locales: ApiLocale[];
}

export async function fetchMeta(signal?: AbortSignal): Promise<ApiMeta> {
    const response = await api.get<DataResponse<ApiMeta>>('meta', { signal });

    return response.data;
}
