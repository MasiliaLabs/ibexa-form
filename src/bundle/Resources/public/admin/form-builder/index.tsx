import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { FormBuilder } from './FormBuilder';
import { readCatalog } from './lib/catalog';

const SELECTOR = '.masilia-form-builder';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

/** A data attribute that holds JSON (the configuration of the page picker). */
function json(value: string | undefined): Record<string, unknown> {
    try {
        const parsed: unknown = value === undefined ? {} : JSON.parse(value);

        return parsed !== null && typeof parsed === 'object' && !Array.isArray(parsed) ? (parsed as Record<string, unknown>) : {};
    } catch {
        return {};
    }
}

/** What the input holds goes back to it, and the edit page is told (it listens to its inputs to know that the content was changed). */
function write(input: HTMLInputElement, value: string): void {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

/**
 * Ibexa loads the React DOM client API as the global `ReactDOMClient` (react-dom-load); the `react-dom` default export has no
 * `createRoot` under React 19. The kinds of question come from the page: `window.ibexa.adminUiConfig.masiliaFormBuilder`.
 */
function mount(): void {
    const global = window as unknown as { ReactDOMClient?: ReactDomClient; ibexa?: { adminUiConfig?: { masiliaFormBuilder?: unknown } } };
    const client = global.ReactDOMClient;
    if (client === undefined) {
        return;
    }
    const catalog = readCatalog(global.ibexa?.adminUiConfig?.masiliaFormBuilder);

    document.querySelectorAll<HTMLElement>(SELECTOR).forEach((container) => {
        const input = document.getElementById(container.dataset.input ?? '');
        if (!(input instanceof HTMLInputElement) || container.dataset.ready === '1') {
            return;
        }
        container.dataset.ready = '1';

        client.createRoot(container).render(
            <StrictMode>
                <FormBuilder initial={input.value} catalog={catalog} udw={json(container.dataset.udw)} onChange={(value) => write(input, value)} />
            </StrictMode>,
        );
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
