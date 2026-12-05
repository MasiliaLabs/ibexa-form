/** What the API of the mails answers, and what the page keeps of it. */

export type HeroSource = 'none' | 'rings' | 'content';

/** The tokens of the look, as the API names them: the ones a site may set */
export const TOKEN_KEYS = ['name', 'primary', 'contrast', 'accent', 'text', 'muted', 'background', 'surface', 'font', 'heading_font', 'radius'] as const;
export type TokenKey = (typeof TOKEN_KEYS)[number];

/** The texts a site may write for each language */
export const TEXT_KEYS = ['tagline', 'copyright', 'team_footer', 'recap_intro', 'recap_footer'] as const;
export type TextKey = (typeof TEXT_KEYS)[number];

export interface SiteSummary {
    identifier: string;
    name: string;
    design: string;
    /** The admin has set something for this site */
    saved: boolean;
}

export interface SitesData {
    sites: SiteSummary[];
}

/** A language of the site: the code the texts are kept under (`fr`) and the language of Ibexa (`fre-FR`) */
export interface MailLanguage {
    code: string;
    ibexa: string;
}

/** An image that was picked: its name and a thumbnail the admin can show; `unavailable` when it is gone or may not be read */
export interface ImageInfo {
    contentId: number;
    name: string | null;
    thumbnail: string | null;
    unavailable?: boolean;
}

/** What the admin set for the mails of a site, as the page edits it and the API saves it */
export interface Settings {
    tokens: Partial<Record<string, string>>;
    /** By language code, then by key */
    texts: Record<string, Partial<Record<string, string>>>;
    logo: number | null;
    hero: { source: HeroSource | null; contentId: number | null };
}

export interface SiteDocument {
    site: { identifier: string; name: string; design: string };
    languages: MailLanguage[];
    saved: boolean;
    updatedAt: number | null;
    /** What the mails are without the admin: the config of the site, then the defaults of the package */
    base: Record<string, string>;
    /** The rings of the package, on the host of the site */
    rings: string | null;
    tokens: Record<string, string>;
    texts: Record<string, Record<string, string>>;
    /** What a text is when the site wrote nothing, by language and key */
    textDefaults: Record<string, Record<string, string>>;
    logo: ImageInfo | null;
    hero: { source: HeroSource | null; image: ImageInfo | null };
}

export interface PreviewRequest {
    mail: 'team' | 'recap';
    /** A language of Ibexa (`fre-FR`) */
    language: string;
    settings: SettingsBody;
}

/** The body of a save or of a preview */
export interface SettingsBody {
    tokens: Record<string, string>;
    texts: Record<string, Record<string, string>>;
    logo: number | null;
    hero: { source: HeroSource | null; contentId: number | null };
}
