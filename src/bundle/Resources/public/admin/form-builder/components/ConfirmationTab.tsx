import React, { useState } from 'react';

import { TextAreaField } from '@masilia-admin-kit/Field';
import { RadioGroupField } from '@masilia-admin-kit/RadioGroup';
import { UdwPicker } from '@masilia-admin-kit/UdwPicker';
import type { PickedView } from '@masilia-admin-kit/UdwPicker';

import { useBuilder } from '../hooks/useBuilder';
import type { Confirmation, Definition } from '../types/definition';
import { setConfirmation } from '../lib/ops';

interface ConfirmationTabProps {
    definition: Definition;
    apply: (change: (definition: Definition) => Definition) => void;
}

/** What the visitor sees once the form is sent: a message on the page, or another page of the site (chosen in the content tree). */
export function ConfirmationTab({ definition, apply }: ConfirmationTabProps): React.ReactElement {
    const { t, udw } = useBuilder();
    const { confirmation } = definition;
    // The name of the page is known only when it was just chosen; what is stored is its location.
    const [picked, setPicked] = useState<PickedView | null>(null);
    const change = (patch: Partial<Confirmation>): void => apply((current) => setConfirmation(current, patch));

    const view: PickedView | null =
        confirmation.locationId === null
            ? null
            : picked !== null && picked.id === confirmation.locationId
              ? picked
              : { id: confirmation.locationId, name: t('builder.udw.page', { id: confirmation.locationId }), path: [] };

    return (
        <div className="masilia-fb-tab">
            <RadioGroupField
                label={t('builder.confirmation.when')}
                value={confirmation.type}
                options={[
                    { value: 'message', label: t('builder.confirmation.message_option') },
                    { value: 'location', label: t('builder.confirmation.location_option') },
                ]}
                onChange={(type) => change({ type: type === 'location' ? 'location' : 'message' })}
            />
            {confirmation.type === 'message' ? (
                <TextAreaField
                    label={t('builder.confirmation.message')}
                    hint={t('builder.confirmation.message_hint')}
                    value={confirmation.message}
                    rows={4}
                    onChange={(message) => change({ message })}
                />
            ) : (
                <UdwPicker
                    label={t('builder.udw.label')}
                    config={udw}
                    title={t('builder.udw.title')}
                    value={view}
                    onPick={(location) => {
                        setPicked({ id: location.id, name: location.name, path: [] });
                        change({ locationId: location.id });
                    }}
                    onClear={() => {
                        setPicked(null);
                        change({ locationId: null });
                    }}
                    chooseLabel={t('builder.udw.choose')}
                    changeLabel={t('builder.udw.change')}
                    clearLabel={t('builder.udw.clear')}
                    emptyLabel={t('builder.udw.empty')}
                    unavailableLabel={t('builder.udw.unavailable')}
                />
            )}
        </div>
    );
}
