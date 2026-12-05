import { useEffect, useState } from 'react';

import type { Api } from '../api/client';
import type { SiteSummary } from '../types/site';

export interface SiteListState {
    /** null while the sites are being loaded */
    sites: SiteSummary[] | null;
    /** The message of the call that failed */
    failed: string | null;
}

/** The sites of the registry, with whether the admin has set the look of their mails. */
export function useSiteList(api: Api): SiteListState {
    const [sites, setSites] = useState<SiteSummary[] | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    useEffect(() => {
        void api.sites().then((result) => {
            if (result.ok) {
                setSites(result.data.sites);
            } else {
                setFailed(result.message);
            }
        });
    }, [api]);

    return { sites, failed };
}
