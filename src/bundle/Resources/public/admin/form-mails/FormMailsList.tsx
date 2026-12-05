import React, { useEffect, useMemo, useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { Tag } from '@masilia-admin-kit/ids';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { Muted } from '@masilia-admin-kit/Layout';
import { Notice } from '@masilia-admin-kit/Notice';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';
import { apiBase, createApi } from './api';
import { t } from './messages';
import type { SiteSummary } from './types';

interface FormMailsListProps {
    sitesUrl: string;
    /** The address of this list: the page of a site is under it */
    listUrl: string;
}

/** The sites of the registry, with whether the admin has set the look of their mails, and the way to set it. */
export function FormMailsList({ sitesUrl, listUrl }: FormMailsListProps): React.ReactElement {
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiBase(sitesUrl)), [sitesUrl]);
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

    const editUrl = (site: SiteSummary): string => `${listUrl.replace(/\/$/, '')}/${encodeURIComponent(site.identifier)}`;

    const columns: Column<SiteSummary>[] = [
        {
            key: 'site',
            header: t('list.column.site'),
            render: (site) => (
                <>
                    <strong>{site.name}</strong>
                    <br />
                    <Muted>{site.identifier}</Muted>
                </>
            ),
        },
        { key: 'design', header: t('list.column.design'), render: (site) => site.design },
        {
            key: 'state',
            header: t('list.column.state'),
            render: (site) => (site.saved ? <Tag type="success" size="small">{t('list.state.custom')}</Tag> : <Muted>{t('list.state.default')}</Muted>),
        },
        {
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('list.column.actions')}</span>,
            actions: true,
            render: (site) => <LinkButton href={editUrl(site)} variant="ghost" size="small" icon="edit" ariaLabel={t('list.edit', { name: site.name })}>{null}</LinkButton>,
        },
    ];

    let body: React.ReactElement;
    if (failed !== null) {
        body = <Alert type="error" title={failed === '' ? t('ui.load_failed') : failed} />;
    } else if (sites === null) {
        body = <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    } else {
        body = (
            <section>
                <TableHeader headline={t('list.title')} count={sites.length} />
                <DataTable columns={columns} rows={sites} label={t('list.title')} rowKey={(site) => site.identifier} empty={{ info: t('list.empty') }} />
            </section>
        );
    }

    return (
        <AdminProviders t={t} className="masilia-form-mails">
            <Notice>{t('ui.intro')}</Notice>
            {body}
        </AdminProviders>
    );
}
