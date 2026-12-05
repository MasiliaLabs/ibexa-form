import type { Translate } from '@masilia-admin-kit/i18n';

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
