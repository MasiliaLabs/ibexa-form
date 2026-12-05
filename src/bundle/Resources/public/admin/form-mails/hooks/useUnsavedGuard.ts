import { useEffect } from 'react';

/** Warns before the page is left while something is not saved. */
export function useUnsavedGuard(unsaved: boolean, message: string): void {
    useEffect(() => {
        if (!unsaved) {
            return undefined;
        }
        const warn = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = message;
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [unsaved, message]);
}
