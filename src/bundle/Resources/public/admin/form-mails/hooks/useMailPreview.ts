import { useEffect, useRef, useState } from 'react';

import type { Api } from '../api/client';
import { toPreviewBody } from '../lib/settings';
import { createLatest } from '../lib/latest';
import type { Latest } from '../types/latest';
import type { MailKind } from '../types/preview';
import type { Settings } from '../types/site';

/** How long the page waits after a change before it asks for a new drawing (it asks once a person has stopped typing). */
const WAIT_MS = 400;

export interface MailPreviewState {
    html: string;
    loading: boolean;
    error: string | null;
}

/**
 * The mail as the server draws it for the settings that are on the page (saved or not). A change asks for a new drawing after a short wait,
 * and the answer to an old request never replaces the answer to a newer one.
 *
 * @param language a language of Ibexa (`fre-FR`)
 */
export function useMailPreview(api: Api, site: string, settings: Settings, mail: MailKind, language: string): MailPreviewState {
    const [html, setHtml] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const latest = useRef<Latest>(createLatest());

    // what the drawing depends on, as text: it changes when a person writes, not when the page draws again
    const key = `${JSON.stringify(toPreviewBody(settings))}|${mail}|${language}`;

    useEffect(() => {
        const call = latest.current.next();
        setLoading(true);
        const timer = window.setTimeout(() => {
            void api.preview(site, { mail, language, settings: toPreviewBody(settings) }).then((result) => {
                if (!latest.current.isLatest(call)) {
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

    return { html, loading, error };
}
