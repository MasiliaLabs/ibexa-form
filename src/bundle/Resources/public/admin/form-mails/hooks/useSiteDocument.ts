import { useCallback, useEffect, useState } from 'react';

import type { ApiResult, FieldProblem } from '@masilia-admin-kit/http';
import { notify } from '@masilia-admin-kit/notify';
import type { Api } from '../api/client';
import { fromDocument, imagesOf, isDirty } from '../lib/settings';
import type { ImageInfo, Settings, SiteDocument } from '../types/site';

export interface SiteDocumentState {
    /** null until the site is loaded */
    doc: SiteDocument | null;
    /** What is on the page: null until the site is loaded */
    settings: Settings | null;
    /** The images of the page, by content: what was picked, with its thumbnail */
    images: Record<number, ImageInfo>;
    problems: FieldProblem[];
    /** The code of the language of the preview (`fr`) */
    language: string;
    setLanguage: (code: string) => void;
    loading: boolean;
    /** The message of the load that failed */
    failed: string | null;
    /** A write is going on */
    busy: boolean;
    /** What is on the page is not what was saved */
    unsaved: boolean;
    /** Changes when a document is shown (loaded, saved, put back): the fields that keep what is being typed start again from it */
    revision: number;
    /** What a person changed: the errors that were shown are not shown any longer */
    change: (settings: Settings) => void;
    onImage: (image: ImageInfo) => void;
    /** A write (save, back to the defaults): the document it answers is shown, or its problems are */
    run: (action: () => Promise<ApiResult<SiteDocument>>, flash: string) => Promise<void>;
}

/** The mails of one site: loaded once, edited on the page, written back by `run`. */
export function useSiteDocument(api: Api, siteId: string): SiteDocumentState {
    const [doc, setDoc] = useState<SiteDocument | null>(null);
    const [saved, setSaved] = useState<Settings | null>(null);
    const [settings, setSettings] = useState<Settings | null>(null);
    const [images, setImages] = useState<Record<number, ImageInfo>>({});
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [language, setLanguage] = useState('');
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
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

    const run = async (action: () => Promise<ApiResult<SiteDocument>>, flash: string): Promise<void> => {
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

    return { doc, settings, images, problems, language, setLanguage, loading, failed, busy, unsaved: isDirty(saved, settings), revision, change, onImage, run };
}
