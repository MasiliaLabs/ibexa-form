import type { Latest } from '../types/latest';

/** Each request takes a number; its answer counts only if no later request was made (see `Latest`). */
export function createLatest(): Latest {
    let last = 0;

    return {
        next: () => ++last,
        isLatest: (call) => call === last,
    };
}
