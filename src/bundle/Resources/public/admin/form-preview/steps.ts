/**
 * Which step the preview of a form in the admin shows, and what the buttons around it do. Nothing here touches the page: the script
 * (index.ts) asks, then draws. The steps are numbered from 0.
 */
export interface StepState {
    /** The step that is shown, inside the bounds. */
    index: number;
    isFirst: boolean;
    isLast: boolean;
    /** What the progress says: "Step {current} of {total}" (the first is 1). */
    current: number;
    total: number;
}

/** A step that is asked for outside of the form is the nearest one inside it; a form always has a first step. */
export function clampStep(index: number, total: number): number {
    if (!Number.isFinite(index) || total < 2) {
        return 0;
    }

    return Math.min(Math.max(Math.trunc(index), 0), total - 1);
}

export function stepState(index: number, total: number): StepState {
    const steps = Math.max(1, Math.trunc(total) || 1);
    const shown = clampStep(index, steps);

    return { index: shown, isFirst: shown === 0, isLast: shown === steps - 1, current: shown + 1, total: steps };
}
