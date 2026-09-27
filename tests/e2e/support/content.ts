import type { APIResponse, Page } from '@playwright/test';

import { BROWSER } from './full-stack';

/**
 * A first-party GET of a media stream with a byte range, sent with the same
 * headers and session cookie as the SPA (`call()` in full-stack.ts takes no
 * extra headers and stays unchanged).
 */
export function rangeGet(page: Page, path: string, range: string): Promise<APIResponse> {
    return page.request.get(path, { headers: { ...BROWSER, Range: range } });
}
