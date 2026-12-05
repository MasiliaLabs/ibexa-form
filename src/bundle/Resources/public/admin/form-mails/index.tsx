import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { FormMailsApp } from './FormMailsApp';
import { FormMailsList } from './components/FormMailsList';

const ROOT_ID = 'masilia-form-mails-root';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

/** The configuration of the image picker is JSON in an attribute of the page: an object, or nothing (the picker then says it cannot open). */
function udwConfig(text: string | undefined): Record<string, unknown> {
    try {
        const parsed: unknown = text === undefined ? null : JSON.parse(text);

        return typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed) ? (parsed as Record<string, unknown>) : {};
    } catch {
        return {};
    }
}

/** Ibexa loads the React DOM client API as the global `ReactDOMClient` (react-dom-load); see the mailer page. */
function mount(): void {
    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    const container = document.getElementById(ROOT_ID);
    if (client === undefined || container === null) {
        return;
    }

    const sitesUrl = container.dataset.api ?? '/api/masilia/form-mails/sites';
    const listUrl = container.dataset.listUrl ?? '/';
    // The page is the list of the sites, or the editor of one (the address of the page says which, and the shell carries it)
    const page = container.dataset.view === 'edit' && container.dataset.site !== undefined
        ? <FormMailsApp sitesUrl={sitesUrl} siteId={container.dataset.site} listUrl={listUrl} udw={udwConfig(container.dataset.udw)} />
        : <FormMailsList sitesUrl={sitesUrl} listUrl={listUrl} />;

    client.createRoot(container).render(<StrictMode>{page}</StrictMode>);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
