/** What the builder is told of the kinds of question, by the page (`window.ibexa.adminUiConfig.masiliaFormBuilder`). */
export interface SettingInfo {
    name: string;
    type: 'integer' | 'number' | 'boolean' | 'string' | 'date';
    default: unknown;
    min: number | null;
    max: number | null;
}

export interface KindInfo {
    id: string;
    /** A translation key */
    label: string;
    icon: string;
    position: number;
    /** The visitor answers it (false: a text between the questions) */
    input: boolean;
    /** It has choices */
    options: boolean;
    settings: SettingInfo[];
}
