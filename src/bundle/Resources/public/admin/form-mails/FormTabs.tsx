import React, { useState } from 'react';

import { ColorField } from '@masilia-admin-kit/ColorField';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { messageFor } from '@masilia-admin-kit/http';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { languageLabel } from '@masilia-admin-kit/language';
import { SegmentedField } from '@masilia-admin-kit/Segmented';
import type { Api } from './api';
import { clearHeroImage, colourWarnings, FONTS, fallbackText, fontOf, HERO_CHOICES, RADII, setHeroImage, setHeroSource, setLogo, setText, setToken, tokenValue } from './doc';
import { ImagePicker } from './ImagePicker';
import { t } from './messages';
import type { HeroSource, ImageInfo, Settings, SiteDocument, TextKey } from './types';

export interface TabProps {
    doc: SiteDocument;
    settings: Settings;
    problems: FieldProblem[];
    disabled: boolean;
    onChange: (settings: Settings) => void;
}

interface IdentityProps extends TabProps {
    api: Api;
    udw: Record<string, unknown>;
    /** The images of the page, by content: what was picked, with its thumbnail */
    images: Record<number, ImageInfo>;
    onImage: (image: ImageInfo) => void;
}

/** The name, the logo and the image behind the title. */
export function IdentityTab({ doc, settings, problems, disabled, api, udw, images, onChange, onImage }: IdentityProps): React.ReactElement {
    const imageOf = (contentId: number | null): ImageInfo | null => (contentId === null ? null : (images[contentId] ?? { contentId, name: null, thumbnail: null, unavailable: true }));
    const source: HeroSource | 'default' = settings.hero.source ?? 'default';

    return (
        <div className="masilia-form-mails__tab">
            <TextField
                label={t('identity.name')}
                hint={t('identity.name.hint')}
                value={settings.tokens.name ?? ''}
                placeholder={doc.base.name ?? ''}
                disabled={disabled}
                error={messageFor(problems, 'tokens.name')}
                onChange={(value) => onChange(setToken(settings, 'name', value))}
            />
            <ImagePicker
                label={t('identity.logo')}
                hint={t('identity.logo.hint')}
                api={api}
                udw={udw}
                image={imageOf(settings.logo)}
                disabled={disabled}
                error={messageFor(problems, 'logo')}
                onChange={(image) => {
                    if (image !== null) {
                        onImage(image);
                    }
                    onChange(setLogo(settings, image?.contentId ?? null));
                }}
            />
            <SegmentedField
                label={t('identity.hero')}
                hint={t('identity.hero.hint')}
                value={source}
                options={HERO_CHOICES.map((value) => ({ value, label: t(`hero.${value}`) }))}
                disabled={disabled}
                error={messageFor(problems, 'hero.source')}
                onChange={(value) => onChange(setHeroSource(settings, value === 'default' ? null : value))}
            />
            {settings.hero.source === 'content' ? (
                <ImagePicker
                    label={t('hero.image')}
                    api={api}
                    udw={udw}
                    image={imageOf(settings.hero.contentId)}
                    disabled={disabled}
                    error={messageFor(problems, 'hero.contentId')}
                    onChange={(image) => {
                        if (image !== null) {
                            onImage(image);
                        }
                        onChange(image === null ? clearHeroImage(settings) : setHeroImage(settings, image.contentId));
                    }}
                />
            ) : null}
        </div>
    );
}

const COLOURS = ['primary', 'contrast', 'accent', 'text', 'muted', 'background', 'surface'] as const;
const SWATCHES = ['#191761', '#065f46', '#c1272d', '#0b1220', '#1f4e79', '#D5C28D'] as const;

/** The colours of the mail, with what is hard to read said under the colour (never a reason to refuse it). */
export function ColoursTab({ doc, settings, problems, disabled, onChange }: TabProps): React.ReactElement {
    const warnings = colourWarnings(settings, doc.base);

    return (
        <div className="masilia-form-mails__tab">
            {COLOURS.map((key) => (
                <ColorField
                    key={key}
                    label={t(`colour.${key}`)}
                    value={settings.tokens[key] ?? ''}
                    fallback={doc.base[key] !== undefined && doc.base[key] !== '' ? doc.base[key] : '#1A56DB'}
                    labels={{ pick: t('color.pick'), invalid: t('color.invalid'), reset: t('color.reset'), swatches: t('color.swatches') }}
                    swatches={SWATCHES}
                    warnings={warnings.filter((warning) => warning.key === key).map((warning) => t(`${warning.message}`, { ratio: warning.ratio }))}
                    hint={[key === 'primary' || key === 'accent' || key === 'surface' ? t(`colour.${key}.hint`) : '', t('colour.default', { value: doc.base[key] === '' || doc.base[key] === undefined ? '—' : doc.base[key] })].filter((part) => part !== '').join(' ')}
                    disabled={disabled}
                    error={messageFor(problems, `tokens.${key}`)}
                    onChange={(value) => onChange(setToken(settings, key, value))}
                />
            ))}
        </div>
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
function FontField({ label, hint, value, disabled, error, onChange }: FontFieldProps): React.ReactElement {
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

/** The fonts and the corners. */
export function TypographyTab({ doc, settings, problems, disabled, onChange }: TabProps): React.ReactElement {
    return (
        <div className="masilia-form-mails__tab">
            <FontField
                label={t('type.font')}
                hint={t('type.font.hint')}
                value={tokenValue(settings, doc.base, 'font')}
                disabled={disabled}
                error={messageFor(problems, 'tokens.font')}
                onChange={(stack) => onChange(setToken(settings, 'font', stack))}
            />
            <FontField
                label={t('type.heading_font')}
                value={tokenValue(settings, doc.base, 'heading_font')}
                disabled={disabled}
                error={messageFor(problems, 'tokens.heading_font')}
                onChange={(stack) => onChange(setToken(settings, 'heading_font', stack))}
            />
            <SegmentedField
                label={t('type.radius')}
                value={tokenValue(settings, doc.base, 'radius')}
                options={RADII.map((radius) => ({ value: radius.value, label: t(`radius.${radius.id}`) }))}
                disabled={disabled}
                error={messageFor(problems, 'tokens.radius')}
                onChange={(value) => onChange(setToken(settings, 'radius', value))}
            />
        </div>
    );
}

interface TextsProps extends TabProps {
    /** The code of the language being written (`fr`) */
    language: string;
    onLanguage: (code: string) => void;
}

const TEXTS: ReadonlyArray<TextKey> = ['tagline', 'copyright', 'team_footer', 'recap_intro', 'recap_footer'];

/** The texts of the mails, for each language of the site: what is left empty is the text of the package, which is shown as the placeholder. */
export function TextsTab({ doc, settings, problems, disabled, language, onLanguage, onChange }: TextsProps): React.ReactElement {
    return (
        <div className="masilia-form-mails__tab">
            <DropdownField
                label={t('texts.language')}
                hint={t('texts.hint')}
                value={language}
                options={doc.languages.map((one) => ({ value: one.code, label: languageLabel(one.code) }))}
                disabled={false}
                onChange={onLanguage}
            />
            {TEXTS.map((key) => {
                // what the mail will say when this language is left empty: the text of another language of the site, else the package's
                const placeholder = fallbackText(settings, doc.languages, language, key) ?? doc.textDefaults[language]?.[key] ?? '';
                const hasHint = key === 'tagline' || key === 'copyright';

                return (
                    <TextField
                        key={`${language}-${key}`}
                        label={t(`texts.${key}`)}
                        hint={hasHint ? t(`texts.${key}.hint`) : undefined}
                        value={settings.texts[language]?.[key] ?? ''}
                        placeholder={placeholder}
                        disabled={disabled}
                        error={messageFor(problems, `texts.${language}.${key}`)}
                        onChange={(value) => onChange(setText(settings, language, key, value))}
                    />
                );
            })}
        </div>
    );
}
