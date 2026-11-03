import type { RouteLocationNamedRaw } from 'vue-router';

/** Sprite icons a sidebar item may use (IconSprite.vue and PanelIcons.vue). */
export type PanelIcon =
    | 'book'
    | 'building'
    | 'calendar'
    | 'cap'
    | 'chart'
    | 'clipboard'
    | 'file'
    | 'home'
    | 'image'
    | 'inbox'
    | 'layers'
    | 'link'
    | 'plus'
    | 'star'
    | 'user'
    | 'user-plus'
    | 'users';

export interface PanelNavItem {
    to: RouteLocationNamedRaw & { name: string };
    label: string;
    icon: PanelIcon;
    /** A short label for the phone tab bar; only learner and guardian items have one. */
    short?: string;
    /** Deeper pages that belong to this item, so it stays highlighted on them. */
    match?: readonly string[];
}

/** Whose panel this is: it names the account's role in the sidebar card and picks the matching guide. */
export type PanelRole = 'platform' | 'content' | 'institute' | 'instructor' | 'student' | 'guardian';

export interface PanelNav {
    role: PanelRole;
    /** The institute the panel belongs to, for its name in the sidebar card. */
    instituteId?: string;
    items: PanelNavItem[];
}
