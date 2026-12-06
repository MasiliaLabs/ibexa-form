import React from 'react';

import { buttonClassName } from '@masilia-admin-kit/buttons';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { InlineInput } from '@masilia-admin-kit/Field';

import { useBuilder } from '../hooks/useBuilder';
import { uniqueId } from '../lib/ids';
import type { Choice } from '../types/definition';

interface OptionsEditorProps {
    options: Choice[];
    onChange: (options: Choice[]) => void;
}

/**
 * The choices of a question: one row each, the label the visitor reads. The value of a choice is made once, when the choice is added, and
 * never changes: the form keeps it, the answer keeps the label the visitor read.
 */
export function OptionsEditor({ options, onChange }: OptionsEditorProps): React.ReactElement {
    const { t } = useBuilder();
    const set = (index: number, patch: Partial<Choice>): void => onChange(options.map((option, at) => (at === index ? { ...option, ...patch } : option)));

    return (
        <fieldset className="masilia-fb-options">
            <legend className="ibexa-label">{t('builder.options.title')}</legend>
            {options.map((option, index) => (
                <div className="masilia-fb-options__row" key={index}>
                    <InlineInput value={option.label} onChange={(text) => set(index, { label: text })} ariaLabel={t('builder.options.label')} placeholder={t('builder.options.label')} />
                    <IconButton icon="trash" label={t('builder.options.remove')} onClick={() => onChange(options.filter((_, at) => at !== index))} />
                </div>
            ))}
            <button
                type="button"
                className={buttonClassName('secondary', { size: 'small' })}
                onClick={() => onChange([...options, { value: uniqueId('c', options.map((option) => option.value)), label: '' }])}
            >
                {t('builder.options.add')}
            </button>
        </fieldset>
    );
}
