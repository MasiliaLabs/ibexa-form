import { createContext, useContext } from 'react';

import type { BuilderContextValue } from '../types/builder';

export const BuilderContext = createContext<BuilderContextValue | null>(null);

export function useBuilder(): BuilderContextValue {
    const value = useContext(BuilderContext);
    if (value === null) {
        throw new Error('The builder is used outside of its context.');
    }

    return value;
}
