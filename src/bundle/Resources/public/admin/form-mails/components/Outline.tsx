import React from 'react';

import { t } from '../i18n/messages';
import { slotLabelKey } from '../lib/slots';
import type { SlotKey } from '../lib/keys';
import type { Rect } from '../types/preview';

interface OutlineProps {
    slot: SlotKey;
    rect: Rect;
    state: 'hover' | 'active';
}

/** The part drawn as an outline: where it is in the frame, and its name */
export function Outline({ slot, rect, state }: OutlineProps): React.ReactElement {
    return (
        <div className={`masilia-form-mails__outline masilia-form-mails__outline--${state}`} style={{ left: rect.left, top: rect.top, width: rect.width, height: rect.height }} aria-hidden="true">
            <span className="masilia-form-mails__outline-name">{t(slotLabelKey(slot))}</span>
        </div>
    );
}
