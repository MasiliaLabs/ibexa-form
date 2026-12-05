import { request } from '@masilia-admin-kit/http';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/http';
import type { ImageInfo, PreviewRequest, SettingsBody, SiteDocument, SitesData } from '../types/site';

/** The base of the API of the page, from the address of its `sites` route (the page knows its siteaccess prefix: the script does not guess it). */
export function apiBase(sitesUrl: string): string {
    return sitesUrl.replace(/\/sites$/, '');
}

/** The calls of the page of the mails: one function for each thing it asks of the server. */
export function createApi(fetcher: Fetcher, failed: string, base: string) {
    const site = (identifier: string): string => `${base}/sites/${encodeURIComponent(identifier)}`;

    return {
        sites: () => request<SitesData>(fetcher, 'GET', `${base}/sites`, undefined, failed),
        read: (identifier: string) => request<SiteDocument>(fetcher, 'GET', site(identifier), undefined, failed),
        save: (identifier: string, body: SettingsBody) => request<SiteDocument>(fetcher, 'PUT', site(identifier), body, failed),
        reset: (identifier: string) => request<SiteDocument>(fetcher, 'DELETE', site(identifier), undefined, failed),
        preview: (identifier: string, body: PreviewRequest) => request<{ html: string }>(fetcher, 'POST', `${site(identifier)}/preview`, body, failed),
        image: (contentId: number) => request<ImageInfo>(fetcher, 'GET', `${base}/images/${contentId}`, undefined, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { ApiResult };
