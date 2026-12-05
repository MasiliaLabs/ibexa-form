import type { FontChoice } from '../types/look';
import type { HeroSource } from '../types/site';

/** The fonts offered: each ends with fonts that every system has, since a mail client shows only the ones it has. */
export const FONTS: readonly FontChoice[] = [
    { id: 'system', stack: "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'inter', stack: "Inter, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'source', stack: "'Source Sans 3', -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'georgia', stack: "Georgia, 'Times New Roman', serif" },
    { id: 'playfair', stack: "'Playfair Display', Georgia, 'Times New Roman', serif" },
];

/** The font offered with this name, or null */
export function fontById(id: string): FontChoice | null {
    return FONTS.find((font) => font.id === id) ?? null;
}

/** The choice whose stack is this one (spaces and quotes aside), or null: a stack of the person's own */
export function fontOf(stack: string): FontChoice | null {
    const normal = (text: string): string => text.replace(/["']/g, '').replace(/\s+/g, ' ').trim().toLowerCase();

    return FONTS.find((font) => normal(font.stack) === normal(stack)) ?? null;
}

export const RADII = [
    { id: 'square', value: '0px' },
    { id: 'slight', value: '8px' },
    { id: 'round', value: '16px' },
    { id: 'full', value: '24px' },
] as const;

/** The first value that says where the image of the band comes from, for the segmented choice (null is "as the config") */
export const HERO_CHOICES: ReadonlyArray<HeroSource | 'default'> = ['default', 'none', 'rings', 'content'];
