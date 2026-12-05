import React, { useCallback, useEffect, useMemo, useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { ContextButton, ContextSlot } from '@masilia-admin-kit/ContextMenu';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Tag } from '@masilia-admin-kit/ids';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { notify } from '@masilia-admin-kit/notify';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { TableHeader } from '@masilia-admin-kit/Table';
import { Tabs } from '@masilia-admin-kit/Tabs';
import { apiBase, createApi } from './api';
import type { Api } from './api';
import { fromDocument, isDirty, toBody } from './doc';
import { ColoursTab, IdentityTab, TextsTab, TypographyTab } from './FormTabs';
import { MailPreview } from './MailPreview';
import { t } from './messages';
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

/**
 * The editor of the mails of one site: the tabs that set how they look and what they say, and, beside them, the mail as it will be sent,
 * drawn from what is on the page (saved or not). Saving makes it the mail of the next submission.
 */
export function FormMailsApp({ sitesUrl, siteId, listUrl, udw }: FormMailsAppProps): React.ReactElement {
    const api: Api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiBase(sitesUrl)), [sitesUrl]);
    const [doc, setDoc] = useState<SiteDocument | null>(null);
    const [saved, setSaved] = useState<Settings | null>(null);
    const [settings, setSettings] = useState<Settings | null>(null);
    const [images, setImages] = useState<Record<number, ImageInfo>>({});
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [tab, setTab] = useState('identity');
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
    const tabProps = { doc, settings, problems, disabled: busy, onChange: change };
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
                <div className="masilia-form-mails__grid">
                    <div className="masilia-form-mails__form">
                        <Tabs
                            key={revision}
                            label={t('tab.label')}
                            active={tab}
                            onChange={setTab}
                            keepMounted
                            tabs={[
                                { id: 'identity', label: t('tab.identity'), content: <IdentityTab {...tabProps} api={api} udw={udw} images={images} onImage={onImage} /> },
                                { id: 'colours', label: t('tab.colours'), content: <ColoursTab {...tabProps} /> },
                                { id: 'typography', label: t('tab.typography'), content: <TypographyTab {...tabProps} /> },
                                { id: 'texts', label: t('tab.texts'), content: <TextsTab {...tabProps} language={language} onLanguage={setLanguage} /> },
                            ]}
                        />
                    </div>
                    <MailPreview api={api} site={siteId} settings={settings} languages={doc.languages} language={language} onLanguage={setLanguage} />
                </div>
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
