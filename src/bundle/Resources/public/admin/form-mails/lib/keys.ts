/** The names the page and the API agree on. Types that come from a constant stay beside it. */

/** The tokens of the look, as the API names them: the ones a site may set */
export const TOKEN_KEYS = ['name', 'primary', 'contrast', 'accent', 'text', 'muted', 'background', 'surface', 'font', 'heading_font', 'radius'] as const;
export type TokenKey = (typeof TOKEN_KEYS)[number];

/** The texts a site may write for each language */
export const TEXT_KEYS = ['tagline', 'copyright', 'team_footer', 'recap_intro', 'recap_footer'] as const;
export type TextKey = (typeof TEXT_KEYS)[number];

/** The parts of the mail that can be clicked, in the order of the buttons that open them (the keyboard way to what the click does) */
export const SLOTS = ['band', 'brand', 'tagline', 'title', 'content', 'footer', 'copyright', 'card', 'page'] as const;
export type SlotKey = (typeof SLOTS)[number];
