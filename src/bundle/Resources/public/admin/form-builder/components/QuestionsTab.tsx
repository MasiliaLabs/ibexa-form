import React, { useState } from 'react';
import { closestCenter, DndContext, DragOverlay, KeyboardSensor, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import type { DragEndEvent, DragStartEvent } from '@dnd-kit/core';
import { sortableKeyboardCoordinates } from '@dnd-kit/sortable';

import { buttonClassName } from '@masilia-admin-kit/buttons';
import { TextField } from '@masilia-admin-kit/Field';

import { kindLabel, useBuilder } from '../context';
import { kindOf } from '../lib/catalog';
import type { KindInfo } from '../lib/catalog';
import { parseDragId, resolveDrop } from '../lib/drop';
import type { Definition } from '../lib/model';
import { addField, addStep, duplicateField, fieldsOf, moveField, moveFieldBy, moveStep, removeField, removeStep, renameStep, setSetting, setSubmitLabel, updateField } from '../lib/ops';
import type { Problem } from '../lib/problems';
import { Palette } from './Palette';
import { StepPanel } from './StepPanel';

interface QuestionsTabProps {
    definition: Definition;
    apply: (change: (definition: Definition) => Definition) => void;
    selectedStep: string;
    onSelectStep: (id: string) => void;
    openField: string | null;
    onOpenField: (id: string | null) => void;
    problems: Problem[];
}

/** The steps and their questions, and the kinds of question to put in them: a question is dragged from the palette into a step, and from step to step. */
export function QuestionsTab({ definition, apply, selectedStep, onSelectStep, openField, onOpenField, problems }: QuestionsTabProps): React.ReactElement {
    const { t, catalog } = useBuilder();
    const [dragging, setDragging] = useState<string | null>(null);
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }), useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }));

    /** A question of a kind, in a step (at its end unless a place is given); it opens, ready to be written. */
    const add = (kind: KindInfo, step: string, index: number | null): void => {
        const seed = {
            label: kindLabel(t, kind.id),
            options: [1, 2].map((number) => ({ value: `option_${number}`, label: t('builder.options.default', { number }) })),
        };
        let created = '';
        apply((current) => {
            const result = addField(current, kind, step, index, seed);
            created = result.id;

            return result.definition;
        });
        onOpenField(created);
    };

    const onDragEnd = (event: DragEndEvent): void => {
        setDragging(null);
        const action = resolveDrop(definition, String(event.active.id), event.over === null ? null : String(event.over.id));
        if (action === null) {
            return;
        }
        if (action.type === 'move') {
            apply((current) => moveField(current, action.field, action.step, action.index));

            return;
        }
        const kind = kindOf(catalog, action.kind);
        if (kind !== undefined) {
            add(kind, action.step, action.index);
        }
    };

    /** What follows the pointer while a question or a kind is dragged. */
    const overlay = (id: string): string => {
        const ref = parseDragId(id);
        if (ref === null) {
            return '';
        }
        if (ref.type === 'kind') {
            return kindLabel(t, ref.id);
        }
        const label = definition.fields.find((field) => field.id === ref.id)?.label ?? '';

        return label.trim() !== '' ? label : t('builder.field.untitled');
    };

    const addAStep = (): void => {
        let id = '';
        apply((current) => {
            const next = addStep(current);
            id = next.steps[next.steps.length - 1].id;

            return next;
        });
        onSelectStep(id);
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragStart={(event: DragStartEvent) => setDragging(String(event.active.id))}
            onDragEnd={onDragEnd}
            onDragCancel={() => setDragging(null)}
        >
            <div className="masilia-fb-layout">
                <div className="masilia-fb-steps">
                    {definition.steps.map((step, index) => (
                        <StepPanel
                            key={step.id}
                            step={step}
                            number={index + 1}
                            count={definition.steps.length}
                            fields={fieldsOf(definition, step.id)}
                            selected={selectedStep === step.id}
                            openField={openField}
                            problems={problems}
                            onSelect={() => onSelectStep(step.id)}
                            onRename={(title) => apply((current) => renameStep(current, step.id, title))}
                            onMoveStep={(delta) => apply((current) => moveStep(current, step.id, delta))}
                            onRemoveStep={() => apply((current) => removeStep(current, step.id))}
                            onToggleField={(id) => onOpenField(openField === id ? null : id)}
                            onChangeField={(id, patch) => apply((current) => updateField(current, id, patch))}
                            onSetting={(id, name, value) => apply((current) => setSetting(current, id, name, value))}
                            onMoveField={(id, delta) => apply((current) => moveFieldBy(current, id, delta))}
                            onDuplicateField={(id) => {
                                let copy = id;
                                apply((current) => {
                                    const result = duplicateField(current, id);
                                    copy = result.id;

                                    return result.definition;
                                });
                                onOpenField(copy);
                            }}
                            onRemoveField={(id) => apply((current) => removeField(current, id))}
                        />
                    ))}
                    <div>
                        <button type="button" className={buttonClassName('secondary', { size: 'small' })} onClick={addAStep}>
                            {t('builder.step.add')}
                        </button>
                    </div>
                    <TextField
                        label={t('builder.submit.label')}
                        hint={t('builder.submit.hint')}
                        value={definition.submitLabel}
                        onChange={(label) => apply((current) => setSubmitLabel(current, label))}
                    />
                </div>
                <Palette onAdd={(kind) => add(kind, selectedStep, null)} />
            </div>
            <DragOverlay>{dragging !== null ? <div className="masilia-fb-overlay">{overlay(dragging)}</div> : null}</DragOverlay>
        </DndContext>
    );
}
