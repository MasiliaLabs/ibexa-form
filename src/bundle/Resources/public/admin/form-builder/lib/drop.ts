import type { Definition } from '../types/definition';
import { fieldsOf, findField } from './ops';

/** What is dragged and what it is dropped on are named by an id the drag and drop library carries. */
export function kindDragId(kind: string): string {
    return `kind:${kind}`;
}

export function fieldDragId(field: string): string {
    return `field:${field}`;
}

export function stepDropId(step: string): string {
    return `step:${step}`;
}

export interface DragRef {
    type: 'kind' | 'field' | 'step';
    id: string;
}

export function parseDragId(raw: string): DragRef | null {
    const at = raw.indexOf(':');
    const type = raw.slice(0, at);
    if (at < 0 || (type !== 'kind' && type !== 'field' && type !== 'step')) {
        return null;
    }

    return { type, id: raw.slice(at + 1) };
}

export type DropAction = { type: 'add'; kind: string; step: string; index: number } | { type: 'move'; field: string; step: string; index: number };

/**
 * What a drop does. A kind from the palette is added; a question is moved. Dropped on a question, it takes its place (what is dragged goes
 * before it, as a sortable list does: the place it ends in is the place the other had); dropped on a step, it goes at the end.
 * Nothing happens when it is dropped on itself or on nothing that is a place.
 */
export function resolveDrop(definition: Definition, activeId: string, overId: string | null): DropAction | null {
    const active = parseDragId(activeId);
    const over = overId === null ? null : parseDragId(overId);
    if (active === null || over === null || activeId === overId || active.type === 'step') {
        return null;
    }

    let step: string;
    let index: number;
    if (over.type === 'field') {
        const target = findField(definition, over.id);
        if (target === undefined) {
            return null;
        }
        step = target.step;
        index = fieldsOf(definition, step).findIndex((field) => field.id === over.id);
    } else if (over.type === 'step') {
        if (!definition.steps.some((candidate) => candidate.id === over.id)) {
            return null;
        }
        step = over.id;
        index = fieldsOf(definition, step).length;
        // a question dropped at the end of its own step goes after the others, which are one fewer once it is lifted
        if (active.type === 'field' && findField(definition, active.id)?.step === step) {
            index -= 1;
        }
    } else {
        return null;
    }

    if (active.type === 'kind') {
        return { type: 'add', kind: active.id, step, index };
    }

    return findField(definition, active.id) === undefined ? null : { type: 'move', field: active.id, step, index };
}
