/** What the page says about the look of a mail. */

export interface ColourWarning {
    /** The token the warning is under */
    key: string;
    /** The translation key of the warning */
    message: 'warn.band' | 'warn.label' | 'warn.text' | 'warn.muted';
    ratio: string;
}

export interface FontChoice {
    id: string;
    stack: string;
}
