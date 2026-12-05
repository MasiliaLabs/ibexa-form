import React from 'react';

import { ColorField } from '@masilia-admin-kit/ColorField';
import { t } from '../i18n/messages';
import { SWATCHES } from '../lib/colour';
import { setToken } from '../lib/settings';
import type { ColourWarning } from '../types/look';
import type { Settings, SiteDocument } from '../types/site';

interface ColourInputProps {
    /** The token: primary, contrast, accent, text, muted, background, surface */
    token: string;
    /** The text of its label (a key of the page's texts) */
    label: string;
    hint?: string;
    doc: SiteDocument;
    settings: Settings;
    warnings: ColourWarning[];
    error?: string;
    disabled: boolean;
    onChange: (settings: Settings) => void;
}

/** A colour of the mail: what the site set, else the colour of the config; the warnings of the contrast are said under it. */
export function ColourInput({ token, label, hint, doc, settings, warnings, error, disabled, onChange }: ColourInputProps): React.ReactElement {
    const base = doc.base[token] ?? '';
    const said = [hint ?? '', t('colour.default', { value: base === '' ? '—' : base })].filter((part) => part !== '').join(' ');

    return (
        <ColorField
            label={label}
            value={settings.tokens[token] ?? ''}
            fallback={base !== '' ? base : '#1A56DB'}
            labels={{ pick: t('color.pick'), invalid: t('color.invalid'), reset: t('color.reset'), swatches: t('color.swatches') }}
            swatches={SWATCHES}
            warnings={warnings.filter((warning) => warning.key === token).map((warning) => t(warning.message, { ratio: warning.ratio }))}
            hint={said}
            disabled={disabled}
            error={error}
            onChange={(value) => onChange(setToken(settings, token, value))}
        />
    );
}
