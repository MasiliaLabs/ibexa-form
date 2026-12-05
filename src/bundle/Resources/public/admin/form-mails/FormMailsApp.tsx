import React, { useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { ContextButton, ContextSlot } from '@masilia-admin-kit/ContextMenu';
import { Button, Tag } from '@masilia-admin-kit/ids';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { TableHeader } from '@masilia-admin-kit/Table';
import { MailPreview } from './components/MailPreview';
import { SlotEditor } from './components/SlotEditor';
import { useApi } from './hooks/useApi';
import { useSiteDocument } from './hooks/useSiteDocument';
import { useUnsavedGuard } from './hooks/useUnsavedGuard';
import { t } from './i18n/messages';
import { SLOTS } from './lib/keys';
import type { SlotKey } from './lib/keys';
import { toBody } from './lib/settings';
import { placeSlot, slotLabelKey } from './lib/slots';
import type { Device, MailKind, Measure } from './types/preview';

interface FormMailsAppProps {
    /** The address of the `sites` route of the API, as the page's siteaccess builds it */
    sitesUrl: string;
    /** The site this page edits */
    siteId: string;
    /** The list of the sites, to go back to */
    listUrl: string;
    /** The configuration of the image picker of the admin, which the page gives */
    udw: Record<string, unknown>;
}

/**
 * The editor of the mails of one site: the mail as it will be sent, drawn from what is on the page (saved or not), where each part is clicked
 * to be edited (or chosen by a button, for the keyboard). Saving makes it the mail of the next submission.
 */
export function FormMailsApp({ sitesUrl, siteId, listUrl, udw }: FormMailsAppProps): React.ReactElement {
    const api = useApi(sitesUrl);
    const { doc, settings, images, problems, language, setLanguage, loading, failed, busy, unsaved, revision, change, onImage, run } = useSiteDocument(api, siteId);
    const [mail, setMail] = useState<MailKind>('team');
    const [device, setDevice] = useState<Device>('desktop');
    /** The part of the mail whose editor is open */
    const [editing, setEditing] = useState<SlotKey | null>(null);
    /** Where the parts are in the frame, after the last drawing of the mail */
    const [measure, setMeasure] = useState<Measure | null>(null);
    const [resetting, setResetting] = useState(false);
    useUnsavedGuard(unsaved, t('leave.warning'));

    if (loading) {
        return <p role="status"><Spinner label={t('ui.loading')} /> {t('ui.loading')}</p>;
    }
    if (failed !== null || doc === null || settings === null) {
        return <Alert type="error" title={failed === null || failed === '' ? t('ui.load_failed') : failed} />;
    }

    const siteName = doc.site.name;

    return (
        <AdminProviders t={t} className="masilia-form-mails">
            <>
                <p className="masilia-form-mails__back">
                    <LinkButton href={listUrl} variant="ghost" size="small">← {t('ui.back')}</LinkButton>
                </p>
                <section aria-label={siteName}>
                    <TableHeader
                        plain
                        headline={siteName}
                        tags={doc.saved ? <Tag type="success" size="small">{t('list.state.custom')}</Tag> : <Tag type="info" size="small">{t('list.state.default')}</Tag>}
                        notice={unsaved ? `${t('ui.intro')} · ${t('action.unsaved')}` : t('ui.intro')}
                    />
                </section>
                {/* The actions of the page are in the context menu of the admin (the page template draws their items) */}
                {doc.saved ? (
                    <ContextSlot name="reset">
                        <ContextButton disabled={busy} onClick={() => setResetting(true)}>{t('action.reset')}</ContextButton>
                    </ContextSlot>
                ) : null}
                <ContextSlot name="save">
                    <ContextButton variant="primary" disabled={busy || !unsaved} onClick={() => void run(() => api.save(siteId, toBody(settings)), t('flash.saved', { name: siteName }))}>
                        {busy ? t('action.saving') : t('action.save')}
                    </ContextButton>
                </ContextSlot>
                {problems.length > 0 ? (
                    <Alert type="error" title={<strong>{t('problems.title')}</strong>}>
                        <ul>{problems.map((problem) => <li key={`${problem.path}-${problem.message}`}><code>{problem.path}</code> {problem.message}</li>)}</ul>
                    </Alert>
                ) : null}
                <MailPreview
                    api={api}
                    site={siteId}
                    settings={settings}
                    languages={doc.languages}
                    language={language}
                    onLanguage={setLanguage}
                    mail={mail}
                    onMail={setMail}
                    device={device}
                    onDevice={setDevice}
                    active={editing}
                    onSlot={setEditing}
                    onBlank={() => setEditing(null)}
                    onMeasure={setMeasure}
                    editRow={(
                        <div className="masilia-form-mails__edit" role="group" aria-labelledby="masilia-form-mails-edit-label">
                            <span id="masilia-form-mails-edit-label" className="masilia-form-mails__edit-label">{t('edit.row')}</span>
                            {SLOTS.map((slot) => (
                                <Button key={slot} type={editing === slot ? 'primary' : 'tertiary'} size="small" aria-pressed={editing === slot} onClick={() => setEditing(editing === slot ? null : slot)}>{t(slotLabelKey(slot))}</Button>
                            ))}
                        </div>
                    )}
                >
                    {editing !== null ? (
                        <SlotEditor
                            key={`${editing}-${revision}`}
                            slot={editing}
                            mail={mail}
                            doc={doc}
                            settings={settings}
                            problems={problems}
                            disabled={busy}
                            language={language}
                            api={api}
                            udw={udw}
                            images={images}
                            onImage={onImage}
                            placement={placeSlot(editing, measure)}
                            onChange={change}
                            onClose={() => setEditing(null)}
                        />
                    ) : null}
                </MailPreview>
                {resetting ? (
                    <ConfirmDialog
                        title={t('reset.title')}
                        confirmLabel={t('action.reset')}
                        cancelLabel={t('action.cancel')}
                        danger
                        busy={busy}
                        onCancel={() => setResetting(false)}
                        onConfirm={() => { setResetting(false); void run(() => api.reset(siteId), t('flash.reset', { name: siteName })); }}
                    >
                        {t('reset.body', { name: siteName })}
                    </ConfirmDialog>
                ) : null}
            </>
        </AdminProviders>
    );
}
