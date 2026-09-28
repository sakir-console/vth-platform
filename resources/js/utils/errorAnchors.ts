/**
 * Server field errors address list items by index, for example
 * `variants.primary.3.translations.bn.alt` or `chapters.1.topics.0.title.bn`.
 * While the errors are shown, the author may move, add or remove items, so
 * an index soon points at another item. Errors are therefore anchored to the
 * stable `uid` of every draft item on their path when they arrive, and placed
 * again at the items' current indexes whenever they are shown. An error whose
 * item was removed is dropped.
 */

type Step = { key: string } | { uid: string };

export interface AnchoredError {
    steps: Step[];
    message: string;
}

export interface AnchorOptions {
    /** Path segments that name no draft property (the draft keeps their children on the item itself). */
    transparent?: readonly string[];
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null;
}

function uidOf(value: unknown): string | null {
    return isRecord(value) && typeof value.uid === 'string' ? value.uid : null;
}

/** Anchors index-based error paths to the uids of the draft items they pass through. */
export function anchorErrors(
    errors: Record<string, string>,
    draft: unknown,
    options: AnchorOptions = {},
): AnchoredError[] {
    const transparent = new Set(options.transparent ?? []);

    return Object.entries(errors).map(([path, message]) => {
        const steps: Step[] = [];
        let node: unknown = draft;

        for (const segment of path.split('.')) {
            if (Array.isArray(node) && /^\d+$/.test(segment)) {
                const item: unknown = node[Number(segment)];
                const uid = uidOf(item);
                steps.push(uid === null ? { key: segment } : { uid });
                node = item;
            } else if (transparent.has(segment) && isRecord(node) && !(segment in node)) {
                steps.push({ key: segment });
            } else {
                steps.push({ key: segment });
                node = isRecord(node) ? node[segment] : undefined;
            }
        }

        return { steps, message };
    });
}

/** The anchored errors at the current indexes of their items, by path. */
export function placeErrors(
    anchored: readonly AnchoredError[],
    draft: unknown,
    options: AnchorOptions = {},
): Record<string, string> {
    const transparent = new Set(options.transparent ?? []);
    const placed: Record<string, string> = {};

    for (const error of anchored) {
        const segments: string[] = [];
        let node: unknown = draft;
        let gone = false;
        // Past the last item on the path nothing moves: the rest is copied without reading the draft,
        // so typing in a field never recomputes the placement.
        const last = error.steps.reduce((found, step, position) => ('uid' in step ? position : found), -1);

        for (const [position, step] of error.steps.entries()) {
            if (position > last) {
                segments.push('key' in step ? step.key : step.uid);
            } else if ('uid' in step) {
                const index = Array.isArray(node) ? node.findIndex((item) => uidOf(item) === step.uid) : -1;

                if (index < 0) {
                    gone = true;
                    break;
                }

                segments.push(String(index));
                node = (node as unknown[])[index];
            } else if (transparent.has(step.key) && isRecord(node) && !(step.key in node)) {
                segments.push(step.key);
            } else {
                segments.push(step.key);
                node = isRecord(node) ? node[step.key] : undefined;
            }
        }

        if (!gone) {
            placed[segments.join('.')] = error.message;
        }
    }

    return placed;
}
