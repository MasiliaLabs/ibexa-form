import { useMemo } from 'react';

import { apiBase, createApi } from '../api/client';
import type { Api } from '../api/client';
import { t } from '../i18n/messages';

/** The client of the API of the page, made once for an address (the page knows its siteaccess prefix: the script does not guess it). */
export function useApi(sitesUrl: string): Api {
    return useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiBase(sitesUrl)), [sitesUrl]);
}
