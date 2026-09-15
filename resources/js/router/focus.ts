import { nextTick } from 'vue';
import { type Router, START_LOCATION } from 'vue-router';

/**
 * After in-app navigation to another page, moves focus to the panel's main
 * region, which is named by the page title, so keyboard and screen-reader
 * users start on the new page. The first page load, query or hash changes on
 * the same page (such as filters), pages without a panel and open dialogs
 * are left alone.
 */
export function installPanelFocus(router: Router, target: Document = document): void {
    router.afterEach(async (to, from, failure) => {
        if (failure || from === START_LOCATION || to.path === from.path) {
            return;
        }

        // Wait for the new page to render.
        await nextTick();

        const main = target.getElementById('panel-main');
        const active = target.activeElement;

        if (
            main === null ||
            target.querySelector('[aria-modal="true"]') !== null ||
            (active instanceof HTMLElement && active.closest('[role="dialog"]') !== null)
        ) {
            return;
        }

        main.focus({ preventScroll: true });
    });
}
