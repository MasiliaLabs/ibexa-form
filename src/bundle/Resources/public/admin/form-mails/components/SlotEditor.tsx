import React from 'react';

import { TextField } from '@masilia-admin-kit/Field';
import { messageFor } from '@masilia-admin-kit/http';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Button } from '@masilia-admin-kit/ids';
import { languageLabel } from '@masilia-admin-kit/language';
import { Popover } from '@masilia-admin-kit/Popover';
import { SegmentedField } from '@masilia-admin-kit/Segmented';
import type { Api } from '../api/client';
import { t } from '../i18n/messages';
import { colourWarnings } from '../lib/colour';
import { HERO_CHOICES, RADII } from '../lib/fonts';
import type { SlotKey } from '../lib/keys';
import { clearHeroImage, fallbackText, setHeroImage, setHeroSource, setLogo, setText, setToken, tokenValue } from '../lib/settings';
import { slotLabelKey, textOf } from '../lib/slots';
import type { MailKind, Placement } from '../types/preview';
import type { HeroSource, ImageInfo, Settings, SiteDocument } from '../types/site';
import { ColourInput } from './ColourInput';
import { FontToken } from './FontField';
import { ImagePicker } from './ImagePicker';

export interface SlotEditorProps {
    slot: SlotKey;
    mail: MailKind;
    doc: SiteDocument;
    settings: Settings;
    problems: FieldProblem[];
    disabled: boolean;
    /** The code of the language of the preview (`fr`): the texts are written in it */
    language: string;
    api: Api;
    udw: Record<string, unknown>;
    /** The images of the page, by content: what was picked, with its thumbnail */
    images: Record<number, ImageInfo>;
    onImage: (image: ImageInfo) => void;
    placement: Placement;
    onChange: (settings: Settings) => void;
    onClose: () => void;
}

/**
 * What is set for the part of the mail that was clicked, in a window beside it. Each choice goes into the settings of the page as soon as it
 * is made (the mail is drawn again), like the texts of the cookie banner; saving is in the menu of the page.
 */
export function SlotEditor(props: SlotEditorProps): React.ReactElement {
    const { slot, mail, doc, settings, problems, disabled, language, placement, onChange, onClose } = props;
    const warnings = colourWarnings(settings, doc.base);
    const colour = (token: string, label: string, hint?: string): React.ReactElement => (
        <ColourInput key={token} token={token} label={label} hint={hint} doc={doc} settings={settings} warnings={warnings} error={messageFor(problems, `tokens.${token}`)} disabled={disabled} onChange={onChange} />
    );
    const imageOf = (contentId: number | null): ImageInfo | null => (contentId === null ? null : (props.images[contentId] ?? { contentId, name: null, thumbnail: null, unavailable: true }));
    const pick = (image: ImageInfo | null, apply: (id: number | null) => Settings): void => {
        if (image !== null) {
            props.onImage(image);
        }
        onChange(apply(image?.contentId ?? null));
    };

    const key = textOf(slot, mail);
    const text = key === null ? null : (
        <>
        <TextField
            label={t(`texts.${key}`)}
            hint={t('edit.language', { language: languageLabel(language) })}
            value={settings.texts[language]?.[key] ?? ''}
            placeholder={fallbackText(settings, doc.languages, language, key) ?? doc.textDefaults[language]?.[key] ?? ''}
            disabled={disabled}
            error={messageFor(problems, `texts.${language}.${key}`)}
            autoFocus
            onChange={(value) => onChange(setText(settings, language, key, value))}
        />
        <p className="masilia-form-mails__note">{t('texts.hint')}</p>
        </>
    );

    let body: React.ReactElement;
    switch (slot) {
        case 'band': {
            const source: HeroSource | 'default' = settings.hero.source ?? 'default';
            body = (
                <>
                    {colour('primary', t('colour.primary'), t('colour.primary.hint'))}
                    {colour('contrast', t('colour.contrast'))}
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
                            api={props.api}
                            udw={props.udw}
                            image={imageOf(settings.hero.contentId)}
                            disabled={disabled}
                            error={messageFor(problems, 'hero.contentId')}
                            onChange={(image) => pick(image, (id) => (id === null ? clearHeroImage(settings) : setHeroImage(settings, id)))}
                        />
                    ) : null}
                </>
            );
            break;
        }
        case 'brand':
            body = (
                <>
                    <TextField
                        label={t('identity.name')}
                        hint={t('identity.name.hint')}
                        value={settings.tokens.name ?? ''}
                        placeholder={doc.base.name ?? ''}
                        disabled={disabled}
                        error={messageFor(problems, 'tokens.name')}
                        autoFocus
                        onChange={(value) => onChange(setToken(settings, 'name', value))}
                    />
                    <ImagePicker label={t('identity.logo')} hint={t('identity.logo.hint')} api={props.api} udw={props.udw} image={imageOf(settings.logo)} disabled={disabled} error={messageFor(problems, 'logo')} onChange={(image) => pick(image, (id) => setLogo(settings, id))} />
                    {colour('accent', t('colour.accent'), t('colour.accent.hint'))}
                </>
            );
            break;
        case 'title':
            body = (
                <>
                    {text ?? <p className="masilia-form-mails__note">{t('edit.title_subject')}</p>}
                    <FontToken token="heading_font" label={t('type.heading_font')} doc={doc} settings={settings} error={messageFor(problems, 'tokens.heading_font')} disabled={disabled} onChange={onChange} />
                </>
            );
            break;
        case 'content':
            body = (
                <>
                    {colour('text', t('colour.text'))}
                    {colour('muted', t('colour.muted'))}
                    <FontToken token="font" label={t('type.font')} hint={t('type.font.hint')} doc={doc} settings={settings} error={messageFor(problems, 'tokens.font')} disabled={disabled} onChange={onChange} />
                    <p className="masilia-form-mails__note">{t('edit.labels_note')}</p>
                </>
            );
            break;
        case 'card':
            body = (
                <>
                    {colour('surface', t('colour.surface'), t('colour.surface.hint'))}
                    <SegmentedField
                        label={t('type.radius')}
                        value={tokenValue(settings, doc.base, 'radius')}
                        options={RADII.map((radius) => ({ value: radius.value, label: t(`radius.${radius.id}`) }))}
                        disabled={disabled}
                        error={messageFor(problems, 'tokens.radius')}
                        onChange={(value) => onChange(setToken(settings, 'radius', value))}
                    />
                </>
            );
            break;
        case 'page':
            body = colour('background', t('colour.background'));
            break;
        default:
            // tagline, footer, copyright: a text
            body = text ?? <p className="masilia-form-mails__note">{t('edit.title_subject')}</p>;
    }

    return (
        <Popover
            className={`masilia-form-mails__editor${placement.above ? ' is-above' : ''}`}
            style={{ left: placement.left, top: placement.top }}
            label={t(slotLabelKey(slot))}
            title={t(slotLabelKey(slot))}
            closeLabel={t('edit.close')}
            focusKey={slot}
            closeOnEnter={key !== null}
            footer={<Button type="secondary" size="small" onClick={onClose}>{t('edit.done')}</Button>}
            onClose={onClose}
        >
            {body}
        </Popover>
    );
}
