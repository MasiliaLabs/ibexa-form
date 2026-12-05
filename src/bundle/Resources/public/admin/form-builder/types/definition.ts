/**
 * The definition of a form, as the field `masilia_form` stores it (the JSON of the field type): the steps, the questions in the
 * order of the page, what the visitor sees once the form is sent, and who is told. The same shape as the PHP `FormDefinition`.
 */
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
