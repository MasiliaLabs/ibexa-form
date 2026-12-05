import React from 'react';

import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { useFontChoice } from '../hooks/useFontChoice';
import { t } from '../i18n/messages';
import { FONTS } from '../lib/fonts';
import { setToken, tokenValue } from '../lib/settings';
import type { Settings, SiteDocument } from '../types/site';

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
    const { choice, typed, setTyped, choose } = useFontChoice(value);

    return (
        <>
            <DropdownField
                label={label}
                hint={hint}
                value={choice}
                options={[...FONTS.map((font) => ({ value: font.id, label: t(`font.${font.id}`) })), { value: 'custom', label: t('type.custom') }]}
                disabled={disabled}
                onChange={(id) => {
                    const stack = choose(id);
                    if (stack !== null) {
                        onChange(stack);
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
