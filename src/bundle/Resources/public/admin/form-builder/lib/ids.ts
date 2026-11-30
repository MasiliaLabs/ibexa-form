/** The id of a step or of a question is kept in the answers, so it stays simple (the rule of the PHP side). */
const PATTERN = /^[A-Za-z][A-Za-z0-9_-]{0,63}$/;

export function isValidId(id: string): boolean {
    return PATTERN.test(id);
}

/** A new id that nothing has: `q_k3x9`. The random source is given so that a test can say what it draws. */
export function uniqueId(prefix: string, taken: readonly string[], random: () => number = Math.random): string {
    for (let attempt = 0; attempt < 50; attempt++) {
        const id = `${prefix}_${Math.floor(random() * 36 ** 4).toString(36).padStart(4, '0')}`;
        if (!taken.includes(id)) {
            return id;
        }
    }
    let number = taken.length + 1;
    while (taken.includes(`${prefix}_${number}`)) {
        number++;
    }

    return `${prefix}_${number}`;
}

/** A label as a value: letters and digits, the rest an underscore (`Yes please!` gives `yes_please`). */
export function slug(label: string): string {
    return label
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
}
