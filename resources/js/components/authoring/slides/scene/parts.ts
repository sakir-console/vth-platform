/**
 * Reads the XML parts of a `.pptx` as text, and their relationships, for the scene converter (owner decision
 * O-16): the slides' own XML (timing, links, descriptions) that the renderer does not hand over. It uses the
 * same bounded ZIP reader and the same limits as the text importer (`pptxPackage.ts`: 4000 entries, 4 MiB per
 * part, 64 MiB for all parts together, each checked while decompressing), reads only XML, never media, and
 * never runs or follows anything it reads.
 */
import { MAX_ENTRIES, PART_MAX_BYTES, PARTS_MAX_BYTES, relsPathOf } from '../pptxPackage';
import { extract, type InflateRaw, readEntries, type ZipEntry } from '../zipReader';

export interface PartRelationship {
    type: string;
    target: string;
    /** The target lies outside the file (`TargetMode="External"`). */
    external: boolean;
}

export class Parts {
    private readonly byName = new Map<string, ZipEntry>();
    private readonly text = new Map<string, string | null>();
    private budget = PARTS_MAX_BYTES;

    constructor(
        private readonly bytes: Uint8Array,
        private readonly inflateRaw: InflateRaw,
    ) {
        for (const entry of readEntries(bytes, MAX_ENTRIES)) {
            this.byName.set(entry.name.replace(/^\/+/, '').toLowerCase(), entry);
        }
    }

    /** The names of every part of the package (as written). */
    names(): string[] {
        return [...this.byName.values()].map((entry) => entry.name);
    }

    has(path: string): boolean {
        return this.byName.has(path.toLowerCase());
    }

    /** A part's text, or null when the package has no such part. */
    async read(path: string): Promise<string | null> {
        if (this.text.has(path)) {
            return this.text.get(path) ?? null;
        }

        const entry = this.byName.get(path.toLowerCase());
        let result: string | null = null;

        if (entry !== undefined) {
            const data = await extract(this.bytes, entry, Math.min(PART_MAX_BYTES, this.budget), this.inflateRaw);
            this.budget -= data.byteLength;
            result = new TextDecoder().decode(data);
        }

        this.text.set(path, result);

        return result;
    }

    /** The relationships of a part by id (empty when it has none, or they do not parse). */
    async relationships(path: string): Promise<Map<string, PartRelationship>> {
        const map = new Map<string, PartRelationship>();
        const xml = await this.read(relsPathOf(path));

        if (xml === null) {
            return map;
        }

        const document = new DOMParser().parseFromString(xml, 'application/xml');

        if (document.getElementsByTagName('parsererror').length > 0) {
            return map;
        }

        for (const element of Array.from(document.getElementsByTagNameNS('*', 'Relationship'))) {
            const id = element.getAttribute('Id');
            const target = element.getAttribute('Target');

            if (id !== null && target !== null) {
                map.set(id, {
                    type: element.getAttribute('Type') ?? '',
                    target,
                    external: (element.getAttribute('TargetMode') ?? '').trim().toLowerCase() === 'external',
                });
            }
        }

        return map;
    }
}
