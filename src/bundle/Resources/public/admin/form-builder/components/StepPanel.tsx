import React from 'react';
import { useDroppable } from '@dnd-kit/core';
import { SortableContext, verticalListSortingStrategy } from '@dnd-kit/sortable';

import { IconButton } from '@masilia-admin-kit/IconButton';
import { InlineInput } from '@masilia-admin-kit/Field';

import { useBuilder } from '../hooks/useBuilder';
import { fieldDragId, stepDropId } from '../lib/drop';
import type { Field, Step } from '../types/definition';
import type { Problem } from '../types/problems';
import { FieldCard } from './FieldCard';

interface StepPanelProps {
    step: Step;
    number: number;
    count: number;
    fields: Field[];
    selected: boolean;
    openField: string | null;
    problems: Problem[];
    /** A simple form: its only step has no header (no title, no buttons of a step), it is just the list of the questions */
    simple: boolean;
    onSelect: () => void;
    onRename: (title: string) => void;
    onMoveStep: (delta: -1 | 1) => void;
    onRemoveStep: () => void;
    onToggleField: (id: string) => void;
    onChangeField: (id: string, patch: Partial<Omit<Field, 'id'>>) => void;
    onSetting: (id: string, name: string, value: unknown) => void;
    onMoveField: (id: string, delta: -1 | 1) => void;
    onDuplicateField: (id: string) => void;
    onRemoveField: (id: string) => void;
}

/** A step: its title, the buttons that act on it, and its questions, which are what is dropped on. In a simple form, only the questions. */
export function StepPanel(props: StepPanelProps): React.ReactElement {
    const { t } = useBuilder();
    const { step, number, count, fields, selected, openField, problems, simple } = props;
    const { setNodeRef, isOver } = useDroppable({ id: stepDropId(step.id) });
    const said = (id: string): string[] => problems.filter((problem) => problem.target === id).map((problem) => t(problem.key, problem.params));

    return (
        <section
            ref={setNodeRef}
            className={`masilia-fb-step${simple ? ' masilia-fb-step--simple' : ''}${selected && !simple ? ' masilia-fb-step--selected' : ''}${isOver ? ' masilia-fb-step--over' : ''}`}
            aria-label={simple ? t('builder.tab.questions') : t('builder.step.number', { number })}
        >
            {simple ? null : (
            <header className="masilia-fb-step__header">
                <label className="masilia-fb-step__select" title={t('builder.step.select')}>
                    <input type="radio" name="masilia-fb-step" checked={selected} onChange={props.onSelect} aria-label={`${t('builder.step.select')} (${t('builder.step.number', { number })})`} />
                    <span>{t('builder.step.number', { number })}</span>
                </label>
                <InlineInput value={step.title} onChange={props.onRename} ariaLabel={t('builder.step.title')} placeholder={t('builder.step.title')} />
                <span className="masilia-fb-step__actions">
                    <IconButton icon="caret-up" label={t('builder.step.up')} disabled={number === 1} onClick={() => props.onMoveStep(-1)} />
                    <IconButton icon="caret-down" label={t('builder.step.down')} disabled={number === count} onClick={() => props.onMoveStep(1)} />
                    <IconButton icon="trash" label={t('builder.step.remove')} disabled={count === 1} onClick={props.onRemoveStep} />
                </span>
            </header>
            )}
            <SortableContext items={fields.map((field) => fieldDragId(field.id))} strategy={verticalListSortingStrategy}>
                <ul className="masilia-fb-step__fields">
                    {fields.map((field) => (
                        <FieldCard
                            key={field.id}
                            field={field}
                            open={openField === field.id}
                            problems={said(field.id)}
                            onToggle={() => props.onToggleField(field.id)}
                            onChange={(patch) => props.onChangeField(field.id, patch)}
                            onSetting={(name, value) => props.onSetting(field.id, name, value)}
                            onMove={(delta) => props.onMoveField(field.id, delta)}
                            onDuplicate={() => props.onDuplicateField(field.id)}
                            onRemove={() => props.onRemoveField(field.id)}
                        />
                    ))}
                </ul>
            </SortableContext>
            {fields.length === 0 ? <p className="masilia-fb-step__empty">{t('builder.step.empty')}</p> : null}
        </section>
    );
}
