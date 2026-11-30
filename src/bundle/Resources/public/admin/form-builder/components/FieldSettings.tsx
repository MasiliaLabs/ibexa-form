import React from 'react';

import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextAreaField, TextField } from '@masilia-admin-kit/Field';
import { ToggleField } from '@masilia-admin-kit/Toggle';

import { settingLabel, useBuilder } from '../context';
import type { KindInfo, SettingInfo } from '../lib/catalog';
import type { Choice, Field } from '../lib/model';
import { OptionsEditor } from './OptionsEditor';

/** The kinds that show an example in their field. */
const WITH_PLACEHOLDER: readonly string[] = ['text', 'textarea', 'email', 'tel', 'url', 'number', 'select'];
/** The kinds the visitor does not have to answer. */
const NEVER_REQUIRED: readonly string[] = ['hidden', 'paragraph'];

interface FieldSettingsProps {
    field: Field;
    kind: KindInfo | undefined;
    /** What is wrong with the question, said in words */
    problems: string[];
    onChange: (patch: Partial<Omit<Field, 'id'>>) => void;
    onSetting: (name: string, value: unknown) => void;
}

/** What the editor sets of a question: its text, its help, whether it is required, its choices, and what its kind lets them set. */
export function FieldSettings({ field, kind, problems, onChange, onSetting }: FieldSettingsProps): React.ReactElement {
    const { t } = useBuilder();
    const input = kind?.input !== false;
    const error = problems.length > 0 ? problems.join(' ') : undefined;

    return (
        <div className="masilia-fb-settings">
            {input ? (
                <TextField label={t('builder.field.label')} value={field.label} onChange={(label) => onChange({ label })} error={error} required />
            ) : (
                <TextAreaField label={t('builder.field.text')} value={field.label} onChange={(label) => onChange({ label })} error={error} rows={3} required />
            )}
            {input ? <TextField label={t('builder.field.help')} value={field.help} onChange={(help) => onChange({ help })} /> : null}
            {input && WITH_PLACEHOLDER.includes(field.kind) ? (
                <TextField label={t('builder.field.placeholder')} value={field.placeholder} onChange={(placeholder) => onChange({ placeholder })} />
            ) : null}
            {kind?.options === true ? <OptionsEditor options={field.options} onChange={(options: Choice[]) => onChange({ options })} /> : null}
            {(kind?.settings ?? []).map((setting) => (
                <SettingControl key={setting.name} kind={field.kind} setting={setting} value={field.settings[setting.name]} onChange={(value) => onSetting(setting.name, value)} />
            ))}
            {input && !NEVER_REQUIRED.includes(field.kind) ? (
                <ToggleField label={t('builder.field.required')} checked={field.required} onChange={(required) => onChange({ required })} onLabel={t('builder.field.on')} offLabel={t('builder.field.off')} />
            ) : null}
        </div>
    );
}

interface SettingControlProps {
    kind: string;
    setting: SettingInfo;
    value: unknown;
    onChange: (value: unknown) => void;
}

/** One setting of a kind, by its type. An empty one is taken away: the kind keeps its default. */
function SettingControl({ kind, setting, value, onChange }: SettingControlProps): React.ReactElement {
    const { t } = useBuilder();
    const label = settingLabel(t, kind, setting.name);

    if (setting.type === 'boolean') {
        return <ToggleField label={label} checked={value === true} onChange={(checked) => onChange(checked ? true : undefined)} onLabel={t('builder.on')} offLabel={t('builder.off')} />;
    }
    if (setting.type === 'integer' || setting.type === 'number') {
        const hint = setting.default !== null && setting.default !== undefined ? String(setting.default) : undefined;

        return (
            <TextField
                label={label}
                type="number"
                value={typeof value === 'number' ? String(value) : ''}
                placeholder={hint}
                min={setting.min !== null ? String(setting.min) : undefined}
                max={setting.max !== null ? String(setting.max) : undefined}
                step={setting.type === 'integer' ? '1' : 'any'}
                onChange={(text) => onChange(text.trim() === '' || Number.isNaN(Number(text)) ? undefined : Number(text))}
            />
        );
    }

    return (
        <TextField
            label={label}
            type="text"
            value={typeof value === 'string' ? value : ''}
            placeholder={setting.type === 'date' ? 'YYYY-MM-DD' : undefined}
            onChange={(text) => onChange(text === '' ? undefined : text)}
        />
    );
}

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
