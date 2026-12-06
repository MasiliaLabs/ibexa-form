import type { KindInfo } from '../types/catalog';
import type { Definition } from '../types/definition';
import type { Problem } from '../types/problems';
import { kindOf } from './catalog';

const ADDRESS = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** The kinds that guard the form: one is enough, and the server refuses a second (the anti-spam question). */
const ONCE_ONLY: readonly string[] = ['antispam'];

export function isAddress(value: string): boolean {
    return ADDRESS.test(value.trim());
}

export function findProblems(definition: Definition, catalog: readonly KindInfo[]): Problem[] {
    const problems: Problem[] = [];

    if (definition.fields.length === 0) {
        problems.push({ key: 'problem.no_questions', params: {}, target: 'questions' });
    }

    const seen = new Set<string>();
    for (const [position, field] of definition.fields.entries()) {
        const kind = kindOf(catalog, field.kind);
        const name = field.label.trim() !== '' ? field.label : `#${position + 1}`;
        if (kind === undefined) {
            problems.push({ key: 'problem.unknown_kind', params: { kind: field.kind, name }, target: field.id });
            continue;
        }
        if (field.label.trim() === '') {
            problems.push({ key: 'problem.blank_label', params: { name }, target: field.id });
        }
        if (ONCE_ONLY.includes(field.kind)) {
            if (seen.has(field.kind)) {
                problems.push({ key: 'problem.once_only', params: { name }, target: field.id });
            }
            seen.add(field.kind);
        }
        if (!kind.options) {
            continue;
        }
        if (field.options.length === 0) {
            problems.push({ key: 'problem.no_options', params: { name }, target: field.id });
        }
        if (field.options.some((option) => option.value.trim() === '' || option.label.trim() === '')) {
            problems.push({ key: 'problem.blank_option', params: { name }, target: field.id });
        }
        const values = field.options.map((option) => option.value);
        if (new Set(values).size !== values.length) {
            problems.push({ key: 'problem.duplicate_option', params: { name }, target: field.id });
        }
    }

    for (const address of definition.notifications.recipients.filter((candidate) => !isAddress(candidate))) {
        problems.push({ key: 'problem.bad_recipient', params: { address }, target: 'notifications' });
    }

    const replyTo = definition.notifications.replyToField;
    if (replyTo !== null && !definition.fields.some((field) => field.id === replyTo && field.kind === 'email')) {
        problems.push({ key: 'problem.reply_missing', params: {}, target: 'notifications' });
    }
    if (definition.notifications.copyToSubmitter && replyTo === null) {
        problems.push({ key: 'problem.copy_needs_reply', params: {}, target: 'notifications' });
    }

    if (definition.confirmation.type === 'location' && definition.confirmation.locationId === null) {
        problems.push({ key: 'problem.location_missing', params: {}, target: 'confirmation' });
    }

    return problems;
}
