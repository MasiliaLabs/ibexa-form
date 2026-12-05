import React from 'react';

import { SegmentedField } from '@masilia-admin-kit/Segmented';
import { t } from '../i18n/messages';
import { SLOTS } from '../lib/keys';
import type { SlotKey } from '../lib/keys';
import { slotLabelKey } from '../lib/slots';

interface SlotTabsProps {
    /** The part whose editor is open: none when the editor is closed */
    editing: SlotKey | null;
    onEdit: (slot: SlotKey) => void;
}

/** The parts of the mail that can be edited, as one segmented choice (the keyboard way to what a click on the mail does). */
export function SlotTabs({ editing, onEdit }: SlotTabsProps): React.ReactElement {
    return (
        <div className="masilia-form-mails__edit">
            <span className="masilia-form-mails__edit-label" aria-hidden="true">{t('edit.row')}</span>
            <SegmentedField<SlotKey | ''>
                label={t('edit.row')}
                hideLabel
                value={editing ?? ''}
                options={SLOTS.map((slot) => ({ value: slot, label: t(slotLabelKey(slot)) }))}
                onChange={(slot) => {
                    if (slot !== '') {
                        onEdit(slot);
                    }
                }}
            />
        </div>
    );
}
