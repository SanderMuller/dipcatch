export type ClassValue = string | false | null | undefined | Record<string, boolean | null | undefined>;

/** Joins class names; an object adds each key whose value is true. */
export function cn(...values: ClassValue[]): string {
    const names: string[] = [];

    for (const value of values) {
        if (! value) {
            continue;
        }

        if (typeof value === 'string') {
            names.push(value);
            continue;
        }

        for (const [name, on] of Object.entries(value)) {
            if (on) {
                names.push(name);
            }
        }
    }

    return names.join(' ');
}
