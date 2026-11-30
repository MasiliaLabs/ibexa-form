import { createContext, useContext } from 'react';

import type { Translate } from '@masilia-admin-kit/i18n';

import type { KindInfo } from './lib/catalog';

/** What every part of the builder needs: the texts, the kinds of question, and the configuration of the page picker. */
export interface BuilderContextValue {
    t: Translate;
    catalog: KindInfo[];
    udw: Record<string, unknown>;
}

export const BuilderContext = createContext<BuilderContextValue | null>(null);

export function useBuilder(): BuilderContextValue {
    const value = useContext(BuilderContext);
    if (value === null) {
        throw new Error('The builder is used outside of its context.');
    }

    return value;
}

/** The name of a kind: its translation, else its id (a kind that a project adds has no translation until it brings one). */
export function kindLabel(t: Translate, id: string): string {
    const key = `kind.${id}.label`;
    const text = t(key);

    return text === key ? id : text;
}

export function settingLabel(t: Translate, kind: string, setting: string): string {
    const key = `kind.${kind}.setting.${setting}`;
    const text = t(key);

    return text === key ? setting : text;
}
