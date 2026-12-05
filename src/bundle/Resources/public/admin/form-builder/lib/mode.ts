import type { Definition } from '../types/definition';
import type { Mode } from '../types/mode';

/**
 * The mode a definition is opened in: several steps, or a single step that has a title (the visitor reads it: the editor must see it),
 * make it a form in steps; the rest is a simple form.
 */
export function initialMode(definition: Definition): Mode {
    return definition.steps.length > 1 || definition.steps[0].title.trim() !== '' ? 'multi' : 'simple';
}
