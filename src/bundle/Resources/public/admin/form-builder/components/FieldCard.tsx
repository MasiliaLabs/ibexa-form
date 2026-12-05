import React from 'react';
import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';

import { IconButton } from '@masilia-admin-kit/IconButton';
import { IconSvg } from '@masilia-admin-kit/IconSvg';

import { useBuilder } from '../hooks/useBuilder';
import { kindLabel } from '../lib/labels';
import { fieldDragId } from '../lib/drop';
import type { Field } from '../types/definition';
import { kindOf } from '../lib/catalog';
import { FieldSettings } from './FieldSettings';

interface FieldCardProps {
    field: Field;
    open: boolean;
    problems: string[];
    onToggle: () => void;
    onChange: (patch: Partial<Omit<Field, 'id'>>) => void;
    onSetting: (name: string, value: unknown) => void;
    onMove: (delta: -1 | 1) => void;
    onDuplicate: () => void;
    onRemove: () => void;
}

/** A question in its step: what it is at a glance, the handle to drag it, the buttons that act on it, and its settings when it is open. */
export function FieldCard({ field, open, problems, onToggle, onChange, onSetting, onMove, onDuplicate, onRemove }: FieldCardProps): React.ReactElement {
    const { t, catalog } = useBuilder();
    const kind = kindOf(catalog, field.kind);
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id: fieldDragId(field.id) });
    const title = field.label.trim() !== '' ? field.label : t('builder.field.untitled');

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition, opacity: isDragging ? 0.4 : undefined }}
            className={`masilia-fb-field${open ? ' masilia-fb-field--open' : ''}${problems.length > 0 ? ' masilia-fb-field--invalid' : ''}`}
        >
            <div className="masilia-fb-field__bar">
                <button type="button" className="masilia-fb-field__handle" title={t('builder.field.drag')} aria-label={t('builder.field.drag')} {...attributes} {...listeners}>
                    <IconSvg name="drag" />
                </button>
                <button type="button" className="masilia-fb-field__summary" aria-expanded={open} aria-label={`${t('builder.field.settings')}: ${title}`} onClick={onToggle}>
                    <span className="masilia-fb-field__kind">
                        <IconSvg name={kind?.icon ?? 'edit'} size="small" />
                        {kindLabel(t, field.kind)}
                    </span>
                    <span className="masilia-fb-field__title">{title}</span>
                    {field.required ? <span className="masilia-fb-field__required" aria-hidden="true">*</span> : null}
                </button>
                <span className="masilia-fb-field__actions">
                    <IconButton icon="caret-up" label={t('builder.field.up')} onClick={() => onMove(-1)} />
                    <IconButton icon="caret-down" label={t('builder.field.down')} onClick={() => onMove(1)} />
                    <IconButton icon="copy" label={t('builder.field.duplicate')} onClick={onDuplicate} />
                    <IconButton icon="trash" label={t('builder.field.remove')} onClick={onRemove} />
                </span>
            </div>
            {open ? <FieldSettings field={field} kind={kind} problems={problems} onChange={onChange} onSetting={onSetting} /> : null}
        </li>
    );
}
