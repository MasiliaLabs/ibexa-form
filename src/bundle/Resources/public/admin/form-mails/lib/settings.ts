import type { HeroSource, ImageInfo, MailLanguage, SettingsBody, Settings, SiteDocument } from '../types/site';
import { TEXT_KEYS, TOKEN_KEYS } from './keys';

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

/** The images that a document holds, by content: what the page shows of them until a person picks another. */
export function imagesOf(doc: SiteDocument): Record<number, ImageInfo> {
    const images: Record<number, ImageInfo> = {};
    for (const image of [doc.logo, doc.hero.image]) {
        if (image !== null) {
            images[image.contentId] = image;
        }
    }

    return images;
}

/** The language of Ibexa (`fre-FR`) of a language code of the page (`fr`): the first of the site when the code is not one of its own, else English. */
export function ibexaLanguage(languages: readonly MailLanguage[], code: string): string {
    return languages.find((one) => one.code === code)?.ibexa ?? languages[0]?.ibexa ?? 'eng-GB';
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
