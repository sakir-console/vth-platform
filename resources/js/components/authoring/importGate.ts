/**
 * What the lesson page and the editor under it need to know about PowerPoint files being prepared (owner decision
 * O-16), shared through provide/inject like the media index.
 *
 * A conversion takes a minute on a large deck, and its result goes into the draft only when it is finished. A save
 * or a workflow action replaces the whole draft with the server's answer, and that would throw a file in the
 * middle of its conversion away without a word. So:
 *
 * - an importer counts itself in `working` while it converts or uploads, and the page keeps Save, the workflow
 *   actions and leaving the page waiting for it (with the reason in words);
 * - the page sets `locked` while it saves or runs a workflow action, and no importer starts a file then;
 * - an importer that still has to leave the page while it works (its row was removed, the way of explaining was
 *   switched, the page was reloaded after a conflict) counts itself in `dropped`, so that the page says it was
 *   stopped. A dropped import is never silent.
 */
import { type InjectionKey, reactive } from 'vue';

export interface ImportGate {
    /** How many importers are converting or uploading right now. */
    working: number;
    /** True while the page saves or runs a workflow action: the draft is about to be replaced. */
    locked: boolean;
    /** How many imports were stopped because their place on the page went away (the page resets it). */
    dropped: number;
}

export const IMPORT_GATE: InjectionKey<ImportGate> = Symbol('authoring-import-gate');

export function createImportGate(): ImportGate {
    return reactive<ImportGate>({ working: 0, locked: false, dropped: 0 });
}
