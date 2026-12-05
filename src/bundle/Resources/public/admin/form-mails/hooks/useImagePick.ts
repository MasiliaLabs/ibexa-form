import { useState } from 'react';

import { notify } from '@masilia-admin-kit/notify';
import type { Api } from '../api/client';
import type { ImageInfo } from '../types/site';

export interface ImagePick {
    /** The server is asked for the picked image */
    busy: boolean;
    /** What the picker took: the server says its name and thumbnail (with the rights of the person), then `onPicked` has them */
    pick: (contentId: number) => Promise<void>;
}

/** The name and the thumbnail of an image that was picked in the content tree. */
export function useImagePick(api: Api, onPicked: (image: ImageInfo) => void): ImagePick {
    const [busy, setBusy] = useState(false);

    const pick = async (contentId: number): Promise<void> => {
        setBusy(true);
        const result = await api.image(contentId);
        setBusy(false);
        if (result.ok) {
            onPicked(result.data);
        } else {
            notify('error', result.message);
        }
    };

    return { busy, pick };
}
