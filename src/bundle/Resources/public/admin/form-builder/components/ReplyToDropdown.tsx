import React from 'react';

import { DropdownField } from '@masilia-admin-kit/Dropdown';

import { useBuilder } from '../hooks/useBuilder';
import type { Field } from '../types/definition';

/** The choice of the question that holds the visitor's address (the e-mail questions). */
export function ReplyToDropdown({ fields, value, onChange }: { fields: Field[]; value: string | null; onChange: (id: string | null) => void }): React.ReactElement {
    const { t } = useBuilder();
    const options = fields.filter((field) => field.kind === 'email').map((field) => ({ value: field.id, label: field.label !== '' ? field.label : t('builder.field.untitled') }));

    return (
        <DropdownField
            label={t('builder.notifications.reply_to')}
            hint={t('builder.notifications.reply_hint')}
            value={value ?? ''}
            options={options}
            emptyLabel={t('builder.notifications.reply_none')}
            onChange={(id) => onChange(id === '' ? null : id)}
        />
    );
}
