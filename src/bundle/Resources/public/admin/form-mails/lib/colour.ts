import type { ColourWarning } from '../types/look';
import type { Settings } from '../types/site';
import { tokenValue } from './settings';

/** Contrast (WCAG), said under a colour and never a reason to refuse it; the colours offered to start from. */

/** Colours to start from: the colours of the sites of the package */
export const SWATCHES = ['#191761', '#065f46', '#c1272d', '#0b1220', '#1f4e79', '#D5C28D'] as const;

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
