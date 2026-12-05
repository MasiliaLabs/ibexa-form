import React, { useState } from 'react';

import { ColorField } from '@masilia-admin-kit/ColorField';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { FONTS, fontOf, setToken, tokenValue } from './doc';
import type { ColourWarning } from './doc';
import { t } from './messages';
import type { Settings, SiteDocument } from './types';

const SWATCHES = ['#191761', '#065f46', '#c1272d', '#0b1220', '#1f4e79', '#D5C28D'] as const;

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

interface FontFieldProps {
    label: string;
    hint?: string;
    value: string;
    disabled: boolean;
    error?: string;
    onChange: (stack: string) => void;
}

/** A font among the ones offered (each ends with fonts every system has), or a stack of the person's own. */
export function FontField({ label, hint, value, disabled, error, onChange }: FontFieldProps): React.ReactElement {
    const [custom, setCustom] = useState(fontOf(value) === null);
    // what is being typed, kept here: emptying the field must not fill it with the font of the config before something else is typed
    const [typed, setTyped] = useState(value);
    const choice = custom ? 'custom' : (fontOf(value)?.id ?? 'custom');

    return (
        <>
            <DropdownField
                label={label}
                hint={hint}
                value={choice}
                options={[...FONTS.map((font) => ({ value: font.id, label: t(`font.${font.id}`) })), { value: 'custom', label: t('type.custom') }]}
                disabled={disabled}
                onChange={(id) => {
                    if (id === 'custom') {
                        setCustom(true);

                        return;
                    }
                    setCustom(false);
                    const font = FONTS.find((one) => one.id === id);
                    if (font !== undefined) {
                        onChange(font.stack);
                    }
                }}
            />
            {choice === 'custom' ? <TextField label={t('type.custom_field')} value={typed} disabled={disabled} error={error} onChange={(text) => { setTyped(text); onChange(text); }} /> : null}
        </>
    );
}

/** A font of the mail: its dropdown starts from the value as the mail has it (the site's, else the config's). */
export function FontToken({ token, label, hint, doc, settings, error, disabled, onChange }: { token: 'font' | 'heading_font'; label: string; hint?: string; doc: SiteDocument; settings: Settings; error?: string; disabled: boolean; onChange: (settings: Settings) => void }): React.ReactElement {
    return <FontField label={label} hint={hint} value={tokenValue(settings, doc.base, token)} disabled={disabled} error={error} onChange={(stack) => onChange(setToken(settings, token, stack))} />;
}
