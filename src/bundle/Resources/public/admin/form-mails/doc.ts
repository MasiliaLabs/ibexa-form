import { TEXT_KEYS, TOKEN_KEYS } from './types';
import type { HeroSource, SettingsBody, Settings, SiteDocument } from './types';

/** The immutable edits of the settings of a site: what the page keeps while a person types, and what it sends. */

export const emptySettings = (): Settings => ({ tokens: {}, texts: {}, logo: null, hero: { source: null, contentId: null } });

/** The settings that a document holds (what was saved) */
export function fromDocument(doc: SiteDocument): Settings {
    return {
        tokens: { ...doc.tokens },
        texts: Object.fromEntries(Object.entries(doc.texts).map(([language, texts]) => [language, { ...texts }])),
        logo: doc.logo?.contentId ?? null,
        hero: { source: doc.hero.source, contentId: doc.hero.image?.contentId ?? null },
    };
}

/** A token is set, or (empty) not set: the site then has what the config and the package say. */
export function setToken(settings: Settings, key: string, value: string): Settings {
    const tokens = { ...settings.tokens };
    if (value.trim() === '') {
        delete tokens[key];
    } else {
        // as it is typed: a space at the end is the one before the next word (what is sent is trimmed, see toBody)
        tokens[key] = value;
    }

    return { ...settings, tokens };
}

export function setText(settings: Settings, language: string, key: string, value: string): Settings {
    const texts = { ...settings.texts, [language]: { ...(settings.texts[language] ?? {}) } };
    if (value.trim() === '') {
        delete texts[language][key];
        if (Object.keys(texts[language]).length === 0) {
            delete texts[language];
        }
    } else {
        texts[language][key] = value;
    }

    return { ...settings, texts };
}

export function setLogo(settings: Settings, contentId: number | null): Settings {
    return { ...settings, logo: contentId };
}

/** Choosing where the image of the band comes from; the picked image is kept only for the source "content" */
export function setHeroSource(settings: Settings, source: HeroSource | null): Settings {
    return { ...settings, hero: { source, contentId: source === 'content' ? settings.hero.contentId : null } };
}

export function setHeroImage(settings: Settings, contentId: number | null): Settings {
    return { ...settings, hero: { source: 'content', contentId } };
}

/** The image of the band is taken out; the source stays "an image", to choose another */
export function clearHeroImage(settings: Settings): Settings {
    return setHeroImage(settings, null);
}

/** What is sent: nothing empty, and a stable order, so two equal settings are equal as text */
export function toBody(settings: Settings): SettingsBody {
    const tokens: Record<string, string> = {};
    for (const key of TOKEN_KEYS) {
        const value = settings.tokens[key];
        if (value !== undefined && value.trim() !== '') {
            tokens[key] = value.trim();
        }
    }
    const texts: Record<string, Record<string, string>> = {};
    for (const language of Object.keys(settings.texts).sort()) {
        for (const key of TEXT_KEYS) {
            const value = settings.texts[language]?.[key];
            if (value !== undefined && value.trim() !== '') {
                (texts[language] ??= {})[key] = value.trim();
            }
        }
    }

    return {
        tokens,
        texts,
        logo: settings.logo,
        hero: { source: settings.hero.source, contentId: settings.hero.source === 'content' ? settings.hero.contentId : null },
    };
}

/** What the preview is asked for: the same, but "an image" with no image picked yet is drawn as if the source were not said */
export function toPreviewBody(settings: Settings): SettingsBody {
    const body = toBody(settings);

    return body.hero.source === 'content' && body.hero.contentId === null ? { ...body, hero: { source: null, contentId: null } } : body;
}

/**
 * The text a language will have when the site wrote nothing for it: the mail takes it from the other languages of the site in their order,
 * then English (see MailTexts::pick); null when nobody wrote it (the translation of the package is used).
 */
export function fallbackText(settings: Settings, languages: ReadonlyArray<{ code: string }>, language: string, key: string): string | null {
    for (const code of [...languages.map((one) => one.code), 'en']) {
        const text = code === language ? undefined : settings.texts[code]?.[key];
        if (text !== undefined && text.trim() !== '') {
            return text.trim();
        }
    }

    return null;
}

/** Whether what is on the page differs from what was saved (what is written, not how it is kept) */
export function isDirty(saved: Settings | null, current: Settings | null): boolean {
    if (saved === null || current === null) {
        return false;
    }

    return JSON.stringify(toBody(saved)) !== JSON.stringify(toBody(current));
}

/** The value of a token as the mail has it: what the site set, else what the config and the package say */
export function tokenValue(settings: Settings, base: Record<string, string>, key: string): string {
    return settings.tokens[key] ?? base[key] ?? '';
}

// ---- contrast (WCAG): said under a colour, never a reason to refuse it

function channel(value: number): number {
    const v = value / 255;

    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
}

/** The red, green and blue of `#rgb` or `#rrggbb`; null for anything else */
export function parseColour(text: string): [number, number, number] | null {
    const match = /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.exec(text);
    if (match === null) {
        return null;
    }
    const hex = match[1].length === 3 ? [...match[1]].map((c) => c + c).join('') : match[1];

    return [parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16)];
}

/** The contrast of two colours, from 1 to 21; null when one is not a colour */
export function contrastRatio(a: string, b: string): number | null {
    const x = parseColour(a);
    const y = parseColour(b);
    if (x === null || y === null) {
        return null;
    }
    const la = 0.2126 * channel(x[0]) + 0.7152 * channel(x[1]) + 0.0722 * channel(x[2]);
    const lb = 0.2126 * channel(y[0]) + 0.7152 * channel(y[1]) + 0.0722 * channel(y[2]);

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export const MIN_CONTRAST = 4.5;

export interface ColourWarning {
    /** The token the warning is under */
    key: string;
    /** The translation key of the warning */
    message: 'warn.band' | 'warn.label' | 'warn.text' | 'warn.muted';
    ratio: string;
}

/** What is hard to read with these colours: the text of the band on the band, the labels, the text and the small text on the mail. */
export function colourWarnings(settings: Settings, base: Record<string, string>): ColourWarning[] {
    const value = (key: string): string => tokenValue(settings, base, key);
    const pairs: Array<[ColourWarning['key'], ColourWarning['message'], string, string]> = [
        ['contrast', 'warn.band', value('contrast'), value('primary')],
        ['primary', 'warn.label', value('primary'), value('surface')],
        ['text', 'warn.text', value('text'), value('surface')],
        ['muted', 'warn.muted', value('muted'), value('surface')],
    ];
    const warnings: ColourWarning[] = [];
    for (const [key, message, foreground, background] of pairs) {
        const ratio = contrastRatio(foreground, background);
        if (ratio !== null && ratio < MIN_CONTRAST) {
            warnings.push({ key, message, ratio: ratio.toFixed(1) });
        }
    }

    return warnings;
}

// ---- fonts

export interface FontChoice {
    id: string;
    stack: string;
}

/** The fonts offered: each ends with fonts that every system has, since a mail client shows only the ones it has. */
export const FONTS: readonly FontChoice[] = [
    { id: 'system', stack: "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'inter', stack: "Inter, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'source', stack: "'Source Sans 3', -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif" },
    { id: 'georgia', stack: "Georgia, 'Times New Roman', serif" },
    { id: 'playfair', stack: "'Playfair Display', Georgia, 'Times New Roman', serif" },
];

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
