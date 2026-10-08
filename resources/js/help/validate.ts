import { type HelpBlockType, HELP_ID_PATTERN } from './types';

/**
 * Element ids the public layout (header, drawer, search, footer, icon
 * sprite) already uses, and the homepage anchors its header and drawer link
 * to (#features, #faq, #packages, #download); the help pages name their own
 * elements "help-…". A section id must not take any of them: ids stay unique
 * on the page, in-page links land on the section, and a header link never
 * jumps into a guide.
 */
const RESERVED_IDS = new Set(['main', 'header', 'site-drawer', 'asg', 'features', 'faq', 'packages', 'download']);

const RESERVED_PREFIXES = ['i-', 'drawer-group-', 'help-'];

const BLOCK_KEYS: Record<HelpBlockType, string[]> = {
    p: ['text'],
    steps: ['items'],
    bullets: ['items'],
    note: ['text'],
    shot: ['id', 'alt', 'caption'],
    table: ['head', 'rows'],
};

/** Markup or markdown that has no place in plain guide text. */
const MARKUP: [string, RegExp][] = [
    ['an HTML tag', /<\/?[a-z!]/i],
    ['markdown emphasis', /\*\*|__/],
    ['a markdown link', /\]\(/],
    ['a backtick', /`/],
    ['a markdown heading', /^\s*#/],
    ['a line break', /[\r\n]/],
    ['a straight double quote (use “ ”)', /"/],
];

type JsonObject = Record<string, unknown>;

function isRecord(value: unknown): value is JsonObject {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function checkText(value: unknown, path: string, problems: string[]): void {
    if (typeof value !== 'string' || value.trim() === '') {
        problems.push(`${path}: must be a non-empty string`);

        return;
    }

    if (value !== value.trim()) {
        problems.push(`${path}: has leading or trailing spaces`);
    }

    for (const [name, pattern] of MARKUP) {
        if (pattern.test(value)) {
            problems.push(`${path}: contains ${name}`);
        }
    }
}

function checkTextList(value: unknown, path: string, problems: string[]): void {
    if (!Array.isArray(value) || value.length === 0) {
        problems.push(`${path}: must be a non-empty list`);

        return;
    }

    value.forEach((item, index) => checkText(item, `${path}[${index}]`, problems));
}

function checkKeys(value: JsonObject, allowed: string[], path: string, problems: string[]): void {
    for (const key of Object.keys(value)) {
        if (!allowed.includes(key)) {
            problems.push(`${path}: unknown key "${key}"`);
        }
    }
}

function isBlockType(value: unknown): value is HelpBlockType {
    return typeof value === 'string' && Object.hasOwn(BLOCK_KEYS, value);
}

function checkBlock(block: unknown, path: string, problems: string[]): void {
    if (!isRecord(block)) {
        problems.push(`${path}: must be an object`);

        return;
    }

    const type = block.type;

    if (!isBlockType(type)) {
        problems.push(`${path}: unknown block type ${JSON.stringify(type)}`);

        return;
    }

    checkKeys(block, ['type', ...BLOCK_KEYS[type]], path, problems);

    switch (type) {
        case 'p':
        case 'note':
            checkText(block.text, `${path}.text`, problems);
            break;
        case 'steps':
        case 'bullets':
            checkTextList(block.items, `${path}.items`, problems);
            break;
        case 'shot':
            if (typeof block.id !== 'string' || !HELP_ID_PATTERN.test(block.id)) {
                problems.push(`${path}.id: must be a kebab-case id`);
            }
            checkText(block.alt, `${path}.alt`, problems);
            checkText(block.caption, `${path}.caption`, problems);
            break;
        case 'table': {
            checkTextList(block.head, `${path}.head`, problems);
            const columns = Array.isArray(block.head) ? block.head.length : 0;

            if (!Array.isArray(block.rows) || block.rows.length === 0) {
                problems.push(`${path}.rows: must be a non-empty list`);
                break;
            }

            block.rows.forEach((row: unknown, index: number) => {
                checkTextList(row, `${path}.rows[${index}]`, problems);

                if (Array.isArray(row) && row.length !== columns) {
                    problems.push(`${path}.rows[${index}]: has ${row.length} cells, the head has ${columns}`);
                }
            });
            break;
        }
    }
}

/**
 * Every way a guide breaks the schema in resources/js/help/types.ts, as
 * readable paths ("sections[2].blocks[0].text: …"). An empty list means the
 * guide is valid. Used by the content validation spec.
 */
export function helpGuideProblems(guide: unknown): string[] {
    const problems: string[] = [];

    if (!isRecord(guide)) {
        return ['guide: must be an object'];
    }

    checkKeys(guide, ['title', 'intro', 'sections'], 'guide', problems);
    checkText(guide.title, 'title', problems);
    checkText(guide.intro, 'intro', problems);

    if (!Array.isArray(guide.sections) || guide.sections.length === 0) {
        problems.push('sections: must be a non-empty list');

        return problems;
    }

    const seen = new Set<string>();

    guide.sections.forEach((section: unknown, index: number) => {
        const path = `sections[${index}]`;

        if (!isRecord(section)) {
            problems.push(`${path}: must be an object`);

            return;
        }

        checkKeys(section, ['id', 'title', 'blocks'], path, problems);

        const id = section.id;

        if (typeof id !== 'string' || !HELP_ID_PATTERN.test(id)) {
            problems.push(`${path}.id: must be a kebab-case id`);
        } else {
            if (seen.has(id)) {
                problems.push(`${path}.id: "${id}" is used twice`);
            }

            if (RESERVED_IDS.has(id) || RESERVED_PREFIXES.some((prefix) => id.startsWith(prefix))) {
                problems.push(`${path}.id: "${id}" is reserved by the page layout`);
            }

            seen.add(id);
        }

        checkText(section.title, `${path}.title`, problems);

        if (!Array.isArray(section.blocks) || section.blocks.length === 0) {
            problems.push(`${path}.blocks: must be a non-empty list`);

            return;
        }

        section.blocks.forEach((block: unknown, blockIndex: number) =>
            checkBlock(block, `${path}.blocks[${blockIndex}]`, problems),
        );
    });

    return problems;
}

function sectionsOf(guide: unknown): JsonObject[] {
    return isRecord(guide) && Array.isArray(guide.sections) ? guide.sections.filter(isRecord) : [];
}

function blocksOf(section: JsonObject): JsonObject[] {
    return Array.isArray(section.blocks) ? section.blocks.filter(isRecord) : [];
}

/** The guide's section ids, in order. */
export function helpGuideSectionIds(guide: unknown): string[] {
    return sectionsOf(guide).map((section) => String(section.id));
}

/** Every screenshot id the guide uses, in order. */
export function helpGuideShotIds(guide: unknown): string[] {
    return sectionsOf(guide).flatMap((section) =>
        blocksOf(section)
            .filter((block) => block.type === 'shot')
            .map((block) => String(block.id)),
    );
}

/**
 * The guide's structure without its words: per section, its id and its
 * blocks in order (the type, and a screenshot's id). Both languages of a
 * guide have the same outline; only the words differ.
 */
export function helpGuideOutline(guide: unknown): string[] {
    return sectionsOf(guide).map(
        (section) =>
            `${String(section.id)}: ${blocksOf(section)
                .map((block) => (block.type === 'shot' ? `shot ${String(block.id)}` : String(block.type)))
                .join(', ')}`,
    );
}
