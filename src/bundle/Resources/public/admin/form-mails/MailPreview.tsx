import React, { useEffect, useRef, useState } from 'react';

import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { languageLabel } from '@masilia-admin-kit/language';
import { SegmentedField } from '@masilia-admin-kit/Segmented';
import { Spinner } from '@masilia-admin-kit/Spinner';
import type { Api } from './api';
import { toPreviewBody } from './doc';
import { t } from './messages';
import type { MailLanguage, Settings } from './types';

type Mail = 'team' | 'recap';
type Device = 'desktop' | 'mobile';

interface MailPreviewProps {
    api: Api;
    site: string;
    settings: Settings;
    languages: MailLanguage[];
    /** The code of the language of the page (`fr`): the mail is drawn in it */
    language: string;
    onLanguage: (code: string) => void;
}

/** How long the page waits after a change before it asks for a new drawing (it asks once a person has stopped typing). */
const WAIT_MS = 400;

/**
 * The mail as it will be sent: the server draws the real template with the settings that are on the page (saved or not) and a submission
 * made up for the purpose, and the page shows it in a frame that runs nothing. The mail (to the team, or the recap), the language and the
 * width (desktop, mobile) are chosen above it.
 */
export function MailPreview({ api, site, settings, languages, language, onLanguage }: MailPreviewProps): React.ReactElement {
    const [mail, setMail] = useState<Mail>('team');
    const [device, setDevice] = useState<Device>('desktop');
    const [html, setHtml] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const latest = useRef(0);

    const ibexa = languages.find((one) => one.code === language)?.ibexa ?? languages[0]?.ibexa ?? 'eng-GB';
    // what the drawing depends on, as text: it changes when a person writes, not when the page draws again
    const key = `${JSON.stringify(toPreviewBody(settings))}|${mail}|${ibexa}`;

    useEffect(() => {
        const call = ++latest.current;
        setLoading(true);
        const timer = window.setTimeout(() => {
            void api.preview(site, { mail, language: ibexa, settings: toPreviewBody(settings) }).then((result) => {
                if (call !== latest.current) {
                    return;
                }
                setLoading(false);
                if (result.ok) {
                    setHtml(result.data.html);
                    setError(null);
                } else {
                    setError(result.problems.length > 0 ? result.problems.map((problem) => problem.message).join(' ') : result.message);
                }
            });
        }, WAIT_MS);

        return () => window.clearTimeout(timer);
        // `key` stands for the settings, the mail and the language
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [api, site, key]);

    return (
        <section className="masilia-form-mails__preview" aria-label={t('preview.title')}>
            <div className="masilia-form-mails__toolbar">
                <SegmentedField<Mail>
                    label={t('preview.mail')}
                    hideLabel
                    value={mail}
                    options={[{ value: 'team', label: t('preview.team') }, { value: 'recap', label: t('preview.recap') }]}
                    onChange={setMail}
                />
                <DropdownField
                    label={t('preview.language')}
                    hideLabel
                    value={language}
                    options={languages.map((one) => ({ value: one.code, label: languageLabel(one.code) }))}
                    onChange={onLanguage}
                />
                <SegmentedField<Device>
                    label={t('preview.device')}
                    hideLabel
                    value={device}
                    options={[{ value: 'desktop', label: t('preview.desktop') }, { value: 'mobile', label: t('preview.mobile') }]}
                    onChange={setDevice}
                />
            </div>
            <div className="masilia-form-mails__stage" aria-busy={loading}>
                {error !== null ? <p className="masilia-form-mails__error" role="alert">{t('preview.failed')} {error}</p> : null}
                {loading ? <p className="masilia-form-mails__loading" role="status"><Spinner label={t('ui.loading')} /></p> : null}
                {/* sandbox with nothing allowed: the mail runs no script, whatever a text of a site says */}
                <iframe className={`masilia-form-mails__frame masilia-form-mails__frame--${device}`} title={t('preview.frame')} sandbox="" srcDoc={html} />
            </div>
            <p className="masilia-form-mails__note">{t('preview.note')}</p>
        </section>
    );
}
