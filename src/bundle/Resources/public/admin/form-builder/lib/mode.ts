import type { Definition } from './model';

/**
 * The two ways to build a form. Nothing of it is stored: a simple form is a definition with a single step, one that goes through
 * several steps has several, and the editor chooses which of the two is shown.
 */
export type Mode = 'simple' | 'multi';

/**
 * The mode a definition is opened in: several steps, or a single step that has a title (the visitor reads it: the editor must see it),
 * make it a form in steps; the rest is a simple form.
 */
export function initialMode(definition: Definition): Mode {
    return definition.steps.length > 1 || definition.steps[0].title.trim() !== '' ? 'multi' : 'simple';
}
