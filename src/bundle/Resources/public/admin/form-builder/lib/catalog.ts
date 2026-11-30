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

const SETTING_TYPES: readonly string[] = ['integer', 'number', 'boolean', 'string', 'date'];

function object(value: unknown): Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, unknown>) : {};
}

function bound(value: unknown): number | null {
    return typeof value === 'number' ? value : null;
}

/** The kinds of the configuration, in the order of the palette; what is not a kind is left out. */
export function readCatalog(config: unknown): KindInfo[] {
    const list = object(config).kinds;
    if (!Array.isArray(list)) {
        return [];
    }

    return list
        .map((raw) => object(raw))
        .filter((kind) => typeof kind.id === 'string' && kind.id !== '')
        .map((kind) => ({
            id: String(kind.id),
            label: typeof kind.label === 'string' ? kind.label : `kind.${String(kind.id)}.label`,
            icon: typeof kind.icon === 'string' ? kind.icon : 'edit',
            position: typeof kind.position === 'number' ? kind.position : 1000,
            input: kind.input !== false,
            options: kind.options === true,
            settings: (Array.isArray(kind.settings) ? kind.settings : [])
                .map((raw) => object(raw))
                .filter((setting) => typeof setting.name === 'string' && SETTING_TYPES.includes(String(setting.type)))
                .map((setting) => ({
                    name: String(setting.name),
                    type: String(setting.type) as SettingInfo['type'],
                    default: setting.default ?? null,
                    min: bound(setting.min),
                    max: bound(setting.max),
                })),
        }))
        .sort((a, b) => a.position - b.position);
}

export function kindOf(catalog: readonly KindInfo[], id: string): KindInfo | undefined {
    return catalog.find((kind) => kind.id === id);
}
