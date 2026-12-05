import React from 'react';

import { Spinner } from '@masilia-admin-kit/Spinner';
import type { Api } from '../api/client';
import { useMailPreview } from '../hooks/useMailPreview';
import { t } from '../i18n/messages';
import { ibexaLanguage } from '../lib/settings';
import type { SlotKey } from '../lib/keys';
import type { Device, MailKind, Measure } from '../types/preview';
import type { MailLanguage, Settings } from '../types/site';
import { MailFrame } from './MailFrame';
import { PreviewToolbar } from './PreviewToolbar';

interface MailPreviewProps {
    api: Api;
    site: string;
    settings: Settings;
    languages: MailLanguage[];
    /** The code of the language of the page (`fr`): the mail is drawn in it */
    language: string;
    onLanguage: (code: string) => void;
    mail: MailKind;
    onMail: (mail: MailKind) => void;
    device: Device;
    onDevice: (device: Device) => void;
    /** The part whose editor is open */
    active: SlotKey | null;
    onSlot: (slot: SlotKey) => void;
    onBlank: () => void;
    onMeasure: (measure: Measure) => void;
    /** The row of buttons that open the editors, under the toolbar */
    editRow?: React.ReactNode;
    /** What sits in the box of the frame, over it: the editor of a part */
    children?: React.ReactNode;
}

/**
 * The mail as it will be sent: the server draws the real template with the settings that are on the page (saved or not) and a submission
 * made up for the purpose, and the page shows it in a frame where its parts can be clicked. The mail (to the team, or the recap), the
 * language and the width (desktop, mobile) are chosen above it.
 */
export function MailPreview({ api, site, settings, languages, language, onLanguage, mail, onMail, device, onDevice, active, onSlot, onBlank, onMeasure, editRow, children }: MailPreviewProps): React.ReactElement {
    const { html, loading, error } = useMailPreview(api, site, settings, mail, ibexaLanguage(languages, language));

    return (
        <section className="masilia-form-mails__preview" aria-label={t('preview.title')}>
            <PreviewToolbar mail={mail} onMail={onMail} languages={languages} language={language} onLanguage={onLanguage} device={device} onDevice={onDevice} />
            {editRow}
            <div className="masilia-form-mails__stage" aria-busy={loading}>
                {error !== null ? <p className="masilia-form-mails__error" role="alert">{t('preview.failed')} {error}</p> : null}
                {loading ? <p className="masilia-form-mails__loading" role="status"><Spinner label={t('ui.loading')} /></p> : null}
                <MailFrame html={html} device={device} active={active} onSlot={onSlot} onBlank={onBlank} onMeasure={onMeasure} />
                {children}
            </div>
            <p className="masilia-form-mails__note">{t('edit.hint')} {t('preview.note')}</p>
        </section>
    );
}
