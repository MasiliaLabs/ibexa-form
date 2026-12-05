import { useState } from 'react';

import { fontById, fontOf } from '../lib/fonts';

export interface FontChoiceState {
    /** The id of the font offered that is chosen, or `custom` */
    choice: string;
    /** What is being typed in the field of the person's own stack */
    typed: string;
    setTyped: (text: string) => void;
    /** A choice was made: the stack of the font, or null for `custom` (or a name nobody offers) */
    choose: (id: string) => string | null;
}

/**
 * A font among the ones offered, or a stack of the person's own. What is typed is kept here: emptying the field must not fill it with the font
 * of the config before something else is typed.
 */
export function useFontChoice(value: string): FontChoiceState {
    const [custom, setCustom] = useState(fontOf(value) === null);
    const [typed, setTyped] = useState(value);
    const choice = custom ? 'custom' : (fontOf(value)?.id ?? 'custom');

    const choose = (id: string): string | null => {
        if (id === 'custom') {
            setCustom(true);

            return null;
        }
        setCustom(false);

        return fontById(id)?.stack ?? null;
    };

    return { choice, typed, setTyped, choose };
}
