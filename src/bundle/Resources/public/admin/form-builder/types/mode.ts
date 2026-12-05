/**
 * The two ways to build a form. Nothing of it is stored: a simple form is a definition with a single step, one that goes through
 * several steps has several, and the editor chooses which of the two is shown.
 */
export type Mode = 'simple' | 'multi';
