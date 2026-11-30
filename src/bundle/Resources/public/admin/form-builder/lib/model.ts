/**
 * The definition of a form, as the field `masilia_form` stores it (the JSON of the field type): the steps, the questions in the
 * order of the page, what the visitor sees once the form is sent, and who is told. The same shape as the PHP `FormDefinition`.
 */
export const SCHEMA = 1;

export interface Step {
    id: string;
    title: string;
}

export interface Choice {
    value: string;
    label: string;
}

export type Settings = Record<string, unknown>;

export interface Field {
    id: string;
    kind: string;
    step: string;
    label: string;
    help: string;
    placeholder: string;
    required: boolean;
    options: Choice[];
    settings: Settings;
}

export interface Confirmation {
    type: 'message' | 'location';
    message: string;
    locationId: number | null;
}

export interface Notifications {
    recipients: string[];
    subject: string;
    replyToField: string | null;
    copyToSubmitter: boolean;
}

export interface Definition {
    schema: number;
    steps: Step[];
    fields: Field[];
    submitLabel: string;
    confirmation: Confirmation;
    notifications: Notifications;
    store: boolean;
}

export const FIRST_STEP = 's1';

export function emptyDefinition(): Definition {
    return {
        schema: SCHEMA,
        steps: [{ id: FIRST_STEP, title: '' }],
        fields: [],
        submitLabel: '',
        confirmation: { type: 'message', message: '', locationId: null },
        notifications: { recipients: [], subject: '', replyToField: null, copyToSubmitter: false },
        store: true,
    };
}

function text(value: unknown): string {
    return typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '';
}

/** An object; a list is not (PHP stores an empty object as `[]`: the settings of a question that has none). */
function record(value: unknown): Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, unknown>) : {};
}

function rows(value: unknown): unknown[] {
    return Array.isArray(value) ? value : [];
}

function choice(raw: unknown): Choice | null {
    if (typeof raw === 'string' || typeof raw === 'number') {
        return { value: String(raw), label: String(raw) };
    }
    const row = record(raw);
    const value = text(row.value);
    const label = text(row.label);

    return value === '' && label === '' ? null : { value: value !== '' ? value : label, label: label !== '' ? label : value };
}

/**
 * Reads what the input holds. Lenient, as the PHP side is: what is missing takes its default, what has the wrong type is dropped, and
 * a text that is not JSON is an empty form (the page then has something to start from instead of a crash).
 */
export function parseDefinition(source: string): Definition {
    let raw: unknown;
    try {
        raw = JSON.parse(source);
    } catch {
        return emptyDefinition();
    }
    const root = record(raw);

    const steps = rows(root.steps)
        .map((step) => record(step))
        .filter((step) => text(step.id) !== '')
        .map((step) => ({ id: text(step.id), title: text(step.title) }));
    if (steps.length === 0) {
        steps.push({ id: FIRST_STEP, title: '' });
    }

    const fields: Field[] = rows(root.fields)
        .map((row) => record(row))
        .filter((row) => text(row.id) !== '')
        .map((row) => ({
            id: text(row.id),
            kind: text(row.kind),
            // a question in a step that does not exist goes to the first one rather than vanish
            step: steps.some((step) => step.id === text(row.step)) ? text(row.step) : steps[0].id,
            label: text(row.label),
            help: text(row.help),
            placeholder: text(row.placeholder),
            required: row.required === true,
            options: rows(row.options).map(choice).filter((option): option is Choice => option !== null),
            settings: record(row.settings),
        }));

    const confirmation = record(root.confirmation);
    const notifications = record(root.notifications);
    const location = confirmation.locationId;
    const replyTo = text(notifications.replyToField);

    return {
        schema: typeof root.schema === 'number' ? root.schema : SCHEMA,
        steps,
        fields,
        submitLabel: text(root.submitLabel),
        confirmation: {
            type: confirmation.type === 'location' ? 'location' : 'message',
            message: text(confirmation.message),
            locationId: typeof location === 'number' && Number.isInteger(location) && location > 0 ? location : null,
        },
        notifications: {
            recipients: rows(notifications.recipients).map(text).filter((address) => address !== ''),
            subject: text(notifications.subject),
            replyToField: replyTo !== '' ? replyTo : null,
            copyToSubmitter: notifications.copyToSubmitter === true,
        },
        store: root.store !== false,
    };
}

/** What goes in the input. A form with no question is nothing (an empty input): the field is empty, and Ibexa says so if it is required. */
export function serializeDefinition(definition: Definition): string {
    return definition.fields.length === 0 ? '' : JSON.stringify(definition);
}
