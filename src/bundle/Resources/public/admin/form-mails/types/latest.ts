/**
 * Only the last answer counts. Each request takes a number; when its answer comes back it counts only if no later request was made, so a
 * slow answer to an old request never replaces the answer to a newer one.
 */
export interface Latest {
    /** Starts a request: its number */
    next: () => number;
    /** Whether the request with this number is still the latest */
    isLatest: (call: number) => boolean;
}
