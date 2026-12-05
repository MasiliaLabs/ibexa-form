import React, { useCallback, useEffect, useMemo, useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { ContextButton, ContextSlot } from '@masilia-admin-kit/ContextMenu';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Button, Tag } from '@masilia-admin-kit/ids';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { notify } from '@masilia-admin-kit/notify';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { TableHeader } from '@masilia-admin-kit/Table';
import { apiBase, createApi } from './api';
import type { Api } from './api';
import { fromDocument, isDirty, toBody } from './doc';
import { MailPreview } from './MailPreview';
import type { Device, Measure } from './MailFrame';
import { t } from './messages';
import { EDITOR_WIDTH, placeEditor, SLOTS, slotLabelKey } from './slots';
import type { MailKind, SlotKey } from './slots';
import { SlotEditor } from './SlotEditor';
import type { ImageInfo, Settings, SiteDocument } from './types';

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

/** The images that a document holds, by content: what the page shows of them until a person picks another. */
function imagesOf(doc: SiteDocument): Record<number, ImageInfo> {
    const images: Record<number, ImageInfo> = {};
    for (const image of [doc.logo, doc.hero.image]) {
        if (image !== null) {
            images[image.contentId] = image;
        }
    }

    return images;
}

/** Where the editor of a part opens: beside the part, or at the top of the frame when the mail has no such part (a design wrote its own). */
function placeFor(slot: SlotKey, measure: Measure | null): { left: number; top: number; above: boolean } {
    if (measure === null) {
        return { left: 0, top: 0, above: false };
    }
    const rect = measure.rects.get(slot);

    return rect === undefined
        ? { left: Math.max(0, Math.min(measure.frame.offsetLeft, measure.containerWidth - EDITOR_WIDTH - 8)), top: measure.frame.offsetTop + 8, above: false }
        : placeEditor(rect, measure.frame, { width: measure.containerWidth });
}

/**
 * The editor of the mails of one site: the mail as it will be sent, drawn from what is on the page (saved or not), where each part is clicked
 * to be edited (or chosen by a button, for the keyboard). Saving makes it the mail of the next submission.
 */
export function FormMailsApp({ sitesUrl, siteId, listUrl, udw }: FormMailsAppProps): React.ReactElement {
    const api: Api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiBase(sitesUrl)), [sitesUrl]);
    const [doc, setDoc] = useState<SiteDocument | null>(null);
    const [saved, setSaved] = useState<Settings | null>(null);
    const [settings, setSettings] = useState<Settings | null>(null);
    const [images, setImages] = useState<Record<number, ImageInfo>>({});
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [mail, setMail] = useState<MailKind>('team');
    const [device, setDevice] = useState<Device>('desktop');
    /** The part of the mail whose editor is open */
    const [editing, setEditing] = useState<SlotKey | null>(null);
    /** Where the parts are in the frame, after the last drawing of the mail */
    const [measure, setMeasure] = useState<Measure | null>(null);
    const [language, setLanguage] = useState('');
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [resetting, setResetting] = useState(false);
    /** Changes when a document is shown (loaded, saved, put back): the fields that keep what is being typed start again from it */
    const [revision, setRevision] = useState(0);

    const show = useCallback((next: SiteDocument): void => {
        const loaded = fromDocument(next);
        setDoc(next);
        setSaved(loaded);
        setSettings(loaded);
        setImages(imagesOf(next));
        setProblems([]);
        setRevision((current) => current + 1);
        setLanguage((current) => (next.languages.some((one) => one.code === current) ? current : (next.languages[0]?.code ?? 'en')));
    }, []);

    useEffect(() => {
        void api.read(siteId).then((result) => {
            if (result.ok) {
                show(result.data);
            } else {
                setFailed(result.message);
            }
            setLoading(false);
        });
    }, [api, siteId, show]);

    const unsaved = isDirty(saved, settings);
    useEffect(() => {
        if (!unsaved) {
            return undefined;
        }
        const warn = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = t('leave.warning');
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [unsaved]);

    if (loading) {
        return <p role="status"><Spinner label={t('ui.loading')} /> {t('ui.loading')}</p>;
    }
    if (failed !== null || doc === null || settings === null) {
        return <Alert type="error" title={failed === null || failed === '' ? t('ui.load_failed') : failed} />;
    }

    const siteName = doc.site.name;

    const run = async (action: () => Promise<{ ok: true; data: SiteDocument } | { ok: false; message: string; problems: FieldProblem[] }>, flash: string): Promise<void> => {
        setBusy(true);
        const result = await action();
        setBusy(false);
        if (result.ok) {
            show(result.data);
            notify('success', flash);
        } else {
            setProblems(result.problems);
            notify('error', result.message);
        }
    };

    // an error that was shown is not shown any longer once the person changes something
    const change = (next: Settings): void => {
        setProblems([]);
        setSettings(next);
    };
    const onImage = (image: ImageInfo): void => setImages((current) => ({ ...current, [image.contentId]: image }));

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
                            placement={placeFor(editing, measure)}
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
