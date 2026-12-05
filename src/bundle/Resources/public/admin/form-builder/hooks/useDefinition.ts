import { useCallback, useRef, useState } from 'react';

import { parseDefinition, serializeDefinition } from '../lib/model';
import type { Definition } from '../types/definition';

export interface DefinitionState {
    definition: Definition;
    /** A change to the definition: it is kept, shown, and written to the input. Nothing is written until the editor changes something. */
    apply: (change: (definition: Definition) => Definition) => void;
}

/** The definition of the form as the editor builds it: what the input held, then what each change makes of it. */
export function useDefinition(initial: string, onChange: (json: string) => void): DefinitionState {
    const current = useRef<Definition>(parseDefinition(initial));
    const [definition, setDefinition] = useState<Definition>(current.current);

    const apply = useCallback(
        (change: (definition: Definition) => Definition): void => {
            const next = change(current.current);
            if (next === current.current) {
                return;
            }
            current.current = next;
            setDefinition(next);
            onChange(serializeDefinition(next));
        },
        [onChange],
    );

    return { definition, apply };
}
