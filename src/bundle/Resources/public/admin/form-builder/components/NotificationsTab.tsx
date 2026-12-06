import React, { useState } from 'react';

import { TextAreaField, TextField } from '@masilia-admin-kit/Field';
import { ToggleField } from '@masilia-admin-kit/Toggle';

import { useBuilder } from '../hooks/useBuilder';
import type { Definition } from '../types/definition';
import { parseRecipients, setNotifications, setStore } from '../lib/ops';
import { ReplyToDropdown } from './ReplyToDropdown';

interface NotificationsTabProps {
    definition: Definition;
    apply: (change: (definition: Definition) => Definition) => void;
}

/** Who is told of each submission, and whether the submissions are kept. */
export function NotificationsTab({ definition, apply }: NotificationsTabProps): React.ReactElement {
    const { t } = useBuilder();
    const { notifications } = definition;
    // The text is what is typed (a new line is typed before the address that follows it); the addresses are what is kept.
    const [text, setText] = useState(notifications.recipients.join('\n'));

    return (
        <div className="masilia-fb-tab">
            <TextAreaField
                label={t('builder.notifications.recipients')}
                value={text}
                rows={4}
                onChange={(value) => {
                    setText(value);
                    apply((current) => setNotifications(current, { recipients: parseRecipients(value) }));
                }}
            />
            <TextField label={t('builder.notifications.subject')} value={notifications.subject} onChange={(subject) => apply((current) => setNotifications(current, { subject }))} />
            <ReplyToDropdown
                fields={definition.fields}
                value={notifications.replyToField}
                onChange={(replyToField) => apply((current) => setNotifications(current, replyToField === null ? { replyToField, copyToSubmitter: false } : { replyToField }))}
            />
            <ToggleField
                label={t('builder.notifications.copy')}
                hint={t('builder.notifications.copy_hint')}
                checked={notifications.copyToSubmitter}
                disabled={notifications.replyToField === null}
                onChange={(copyToSubmitter) => apply((current) => setNotifications(current, { copyToSubmitter }))}
                onLabel={t('builder.on')}
                offLabel={t('builder.off')}
            />
            <ToggleField
                label={t('builder.notifications.store')}
                hint={t('builder.notifications.store_hint')}
                checked={definition.store}
                onChange={(store) => apply((current) => setStore(current, store))}
                onLabel={t('builder.on')}
                offLabel={t('builder.off')}
            />
        </div>
    );
}
