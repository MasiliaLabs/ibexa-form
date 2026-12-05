import React from 'react';

import { buttonClassName } from '@masilia-admin-kit/buttons';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { InlineInput } from '@masilia-admin-kit/Field';

import { useBuilder } from '../hooks/useBuilder';
import { slug } from '../lib/ids';
import type { Choice } from '../types/definition';

interface OptionsEditorProps {
    options: Choice[];
    onChange: (options: Choice[]) => void;
}

/** The choices of a question: one row each, the value that is kept in the answers and the label the visitor reads. */
export function OptionsEditor({ options, onChange }: OptionsEditorProps): React.ReactElement {
    const { t } = useBuilder();
    const set = (index: number, patch: Partial<Choice>): void => onChange(options.map((option, at) => (at === index ? { ...option, ...patch } : option)));

    // The value of a choice follows its label until the editor sets it: an answer keeps the value, so it does not change by itself later.
    const label = (index: number, text: string): void => {
        const option = options[index];
        const followed = option.value === '' || option.value === slug(option.label);
        set(index, followed ? { label: text, value: slug(text) } : { label: text });
    };

    return (
        <fieldset className="masilia-fb-options">
            <legend className="ibexa-label">{t('builder.options.title')}</legend>
            {options.map((option, index) => (
                <div className="masilia-fb-options__row" key={index}>
                    <InlineInput value={option.label} onChange={(text) => label(index, text)} ariaLabel={t('builder.options.label')} placeholder={t('builder.options.label')} />
                    <InlineInput value={option.value} onChange={(text) => set(index, { value: text })} ariaLabel={t('builder.options.value')} placeholder={t('builder.options.value')} />
                    <IconButton icon="trash" label={t('builder.options.remove')} onClick={() => onChange(options.filter((_, at) => at !== index))} />
                </div>
            ))}
            <button
                type="button"
                className={buttonClassName('secondary', { size: 'small' })}
                onClick={() => onChange([...options, { value: `option_${options.length + 1}`, label: '' }])}
            >
                {t('builder.options.add')}
            </button>
        </fieldset>
    );
}
