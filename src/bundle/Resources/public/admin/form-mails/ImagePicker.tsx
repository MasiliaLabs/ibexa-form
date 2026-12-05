import React, { useState } from 'react';

import { notify } from '@masilia-admin-kit/notify';
import { UdwPicker } from '@masilia-admin-kit/UdwPicker';
import type { Api } from './api';
import { t } from './messages';
import type { ImageInfo } from './types';

interface ImagePickerProps {
    label: string;
    hint?: string;
    error?: string;
    api: Api;
    /** The configuration of the image picker of the admin (`ibexa_udw_config('image_asset')`), which the page gives */
    udw: Record<string, unknown>;
    /** The image as it is on the page: null for none */
    image: ImageInfo | null;
    disabled?: boolean;
    onChange: (image: ImageInfo | null) => void;
}

/**
 * An image of the content, picked with the Universal Discovery Widget of the admin: it opens in the Media, browses and searches the whole
 * tree, shows the image at selection, and only offers what the person may read. After the pick the page asks the server for the name and the
 * thumbnail (with the rights of the person) and shows them under the field.
 */
export function ImagePicker({ label, hint, error, api, udw, image, disabled, onChange }: ImagePickerProps): React.ReactElement {
    const [busy, setBusy] = useState(false);

    const pick = async (contentId: number): Promise<void> => {
        setBusy(true);
        const result = await api.image(contentId);
        setBusy(false);
        if (result.ok) {
            onChange(result.data);
        } else {
            notify('error', result.message);
        }
    };

    return (
        <div className="masilia-form-mails__image">
            <UdwPicker
                label={label}
                config={udw}
                title={t('image.udw')}
                value={image === null ? null : { id: 0, name: image.name ?? `#${image.contentId}`, path: [] }}
                onPick={(picked) => void pick(picked.contentId)}
                onClear={() => onChange(null)}
                chooseLabel={t('image.choose')}
                changeLabel={t('image.change')}
                clearLabel={t('image.clear')}
                emptyLabel={t('image.empty')}
                unavailableLabel={t('image.unavailable')}
                hint={hint}
                error={error}
                disabled={disabled === true || busy}
            />
            {image !== null && image.thumbnail !== null ? (
                <img className="masilia-form-mails__thumb" src={image.thumbnail} alt={t('image.thumb', { name: image.name ?? `#${image.contentId}` })} />
            ) : null}
            {image !== null && image.unavailable === true ? <p className="masilia-form-mails__gone" role="status">{t('image.gone')}</p> : null}
        </div>
    );
}
