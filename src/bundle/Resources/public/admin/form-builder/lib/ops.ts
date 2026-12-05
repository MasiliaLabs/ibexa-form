import type { Choice, Confirmation, Definition, Field, Notifications, Settings, Step } from '../types/definition';
import { uniqueId } from './ids';
import type { KindInfo } from '../types/catalog';

/**
 * What is done to a definition. Every function gives a new definition and leaves the one it was given as it was; the questions stay
 * grouped by step, the steps in their order (that is the order the visitor sees, and the one the PHP side reads).
 */

/** The questions of each step, in the order of the steps. */
function groups(definition: Definition): Field[][] {
    return definition.steps.map((step) => definition.fields.filter((field) => field.step === step.id));
}

function flatten(definition: Definition, grouped: Field[][]): Definition {
    return { ...definition, fields: grouped.flat() };
}

export function fieldsOf(definition: Definition, stepId: string): Field[] {
    return definition.fields.filter((field) => field.step === stepId);
}

export function findField(definition: Definition, id: string): Field | undefined {
    return definition.fields.find((field) => field.id === id);
}

// ---- the steps

export function addStep(definition: Definition, random?: () => number): Definition {
    const id = uniqueId('s', definition.steps.map((step) => step.id), random);

    return { ...definition, steps: [...definition.steps, { id, title: '' }] };
}

export function renameStep(definition: Definition, stepId: string, title: string): Definition {
    return { ...definition, steps: definition.steps.map((step): Step => (step.id === stepId ? { ...step, title } : step)) };
}

/** A step goes and its questions go to the step before it (or after it, when it is the first). The last step cannot go. */
export function removeStep(definition: Definition, stepId: string): Definition {
    const index = definition.steps.findIndex((step) => step.id === stepId);
    if (index < 0 || definition.steps.length <= 1) {
        return definition;
    }
    const heir = definition.steps[index > 0 ? index - 1 : 1].id;
    const steps = definition.steps.filter((step) => step.id !== stepId);
    const moved: Definition = {
        ...definition,
        steps,
        fields: definition.fields.map((field) => (field.step === stepId ? { ...field, step: heir } : field)),
    };

    return flatten(moved, groups(moved));
}

export function moveStep(definition: Definition, stepId: string, delta: -1 | 1): Definition {
    const index = definition.steps.findIndex((step) => step.id === stepId);
    const target = index + delta;
    if (index < 0 || target < 0 || target >= definition.steps.length) {
        return definition;
    }
    const steps = [...definition.steps];
    [steps[index], steps[target]] = [steps[target], steps[index]];
    const moved = { ...definition, steps };

    return flatten(moved, groups(moved));
}

/**
 * The form becomes a simple one, a single step: the questions of every step go to the first one, in the order they have (the steps in
 * their order, then the questions of each), and the titles go. The ids of the questions do not change (the answers are kept under them).
 */
export function mergeSteps(definition: Definition): Definition {
    const [first] = definition.steps;
    if (definition.steps.length === 1 && first.title === '') {
        return definition;
    }

    return {
        ...definition,
        steps: [{ ...first, title: '' }],
        // grouped by step, in the order of the steps: that is the order the visitor goes through them
        fields: groups(definition)
            .flat()
            .map((field): Field => (field.step === first.id ? field : { ...field, step: first.id })),
    };
}

/** Does making the form a simple one lose something: a title, or questions that were grouped in more than one step. */
export function mergeLoses(definition: Definition): boolean {
    const withQuestions = definition.steps.filter((step) => definition.fields.some((field) => field.step === step.id)).length;

    return definition.steps.some((step) => step.title.trim() !== '') || withQuestions > 1;
}

// ---- the questions

export interface Seed {
    label: string;
    options: Choice[];
}

/** A question of a kind, in a step, at a place (the end of the step when no place is given). */
export function addField(definition: Definition, kind: KindInfo, stepId: string, index: number | null, seed: Seed, random?: () => number): { definition: Definition; id: string } {
    const id = uniqueId('q', definition.fields.map((field) => field.id), random);
    const field: Field = {
        id,
        kind: kind.id,
        step: stepId,
        label: seed.label,
        help: '',
        placeholder: '',
        required: false,
        options: kind.options ? seed.options : [],
        settings: {},
    };
    const grouped = groups(definition);
    const at = definition.steps.findIndex((step) => step.id === stepId);
    if (at < 0) {
        return { definition, id };
    }
    const place = index === null ? grouped[at].length : Math.max(0, Math.min(index, grouped[at].length));
    grouped[at].splice(place, 0, field);

    return { definition: flatten(definition, grouped), id };
}

export function updateField(definition: Definition, id: string, patch: Partial<Omit<Field, 'id'>>): Definition {
    return { ...definition, fields: definition.fields.map((field) => (field.id === id ? { ...field, ...patch } : field)) };
}

/** A setting of a question; no value (or an empty one) takes it away, so that the kind keeps its default. */
export function setSetting(definition: Definition, id: string, name: string, value: unknown): Definition {
    const field = findField(definition, id);
    if (field === undefined) {
        return definition;
    }
    const settings: Settings = { ...field.settings };
    if (value === undefined || value === null || value === '') {
        delete settings[name];
    } else {
        settings[name] = value;
    }

    return updateField(definition, id, { settings });
}

export function removeField(definition: Definition, id: string): Definition {
    const notifications = definition.notifications.replyToField === id ? { ...definition.notifications, replyToField: null, copyToSubmitter: false } : definition.notifications;

    return { ...definition, fields: definition.fields.filter((field) => field.id !== id), notifications };
}

export function duplicateField(definition: Definition, id: string, random?: () => number): { definition: Definition; id: string } {
    const grouped = groups(definition);
    const at = grouped.findIndex((group) => group.some((field) => field.id === id));
    const original = findField(definition, id);
    if (at < 0 || original === undefined) {
        return { definition, id };
    }
    const copyId = uniqueId('q', definition.fields.map((field) => field.id), random);
    const index = grouped[at].findIndex((field) => field.id === id);
    grouped[at].splice(index + 1, 0, { ...original, id: copyId, options: original.options.map((option) => ({ ...option })), settings: { ...original.settings } });

    return { definition: flatten(definition, grouped), id: copyId };
}

/** A question to a step, at a place of it: the final place it has (what a list of sortable items gives after a drag). */
export function moveField(definition: Definition, id: string, stepId: string, index: number): Definition {
    const field = findField(definition, id);
    const target = definition.steps.findIndex((step) => step.id === stepId);
    if (field === undefined || target < 0) {
        return definition;
    }
    const grouped = groups({ ...definition, fields: definition.fields.filter((other) => other.id !== id) });
    const place = Math.max(0, Math.min(index, grouped[target].length));
    grouped[target].splice(place, 0, { ...field, step: stepId });

    return flatten(definition, grouped);
}

/** One place up or down: through the questions of its step, then into the next step (the end of the one before, the start of the one after). */
export function moveFieldBy(definition: Definition, id: string, delta: -1 | 1): Definition {
    const field = findField(definition, id);
    if (field === undefined) {
        return definition;
    }
    const stepIndex = definition.steps.findIndex((step) => step.id === field.step);
    const group = fieldsOf(definition, field.step);
    const index = group.findIndex((other) => other.id === id);
    const target = index + delta;

    if (target >= 0 && target < group.length) {
        return moveField(definition, id, field.step, target);
    }
    const neighbour = definition.steps[stepIndex + delta];
    if (neighbour === undefined) {
        return definition;
    }

    return moveField(definition, id, neighbour.id, delta < 0 ? fieldsOf(definition, neighbour.id).length : 0);
}

// ---- the rest of the form

export function setSubmitLabel(definition: Definition, submitLabel: string): Definition {
    return { ...definition, submitLabel };
}

export function setStore(definition: Definition, store: boolean): Definition {
    return { ...definition, store };
}

export function setConfirmation(definition: Definition, patch: Partial<Confirmation>): Definition {
    return { ...definition, confirmation: { ...definition.confirmation, ...patch } };
}

export function setNotifications(definition: Definition, patch: Partial<Notifications>): Definition {
    return { ...definition, notifications: { ...definition.notifications, ...patch } };
}

// ---- what is typed

/** One address to a line, or separated by commas or semicolons. */
export function parseRecipients(text: string): string[] {
    return text
        .split(/[\n,;]+/)
        .map((address) => address.trim())
        .filter((address) => address !== '');
}
