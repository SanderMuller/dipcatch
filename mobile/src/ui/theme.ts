import { useColorScheme } from 'react-native';

/** The colours of the website: `resources/css/app.css`. */
const light = {
    canvas: '#fff9e8',
    paper: '#fffdf7',
    ink: '#1d1d1b',
    muted: '#525252',
    line: '#dedad2',
    brand: '#3554ff',
    savings: '#0b7a52',
    chartLine: '#c27c00',
    alert: '#ec145a',
    softYellow: '#fff0b8',
    button: '#262626',
    onButton: '#ffffff',
};

const dark: typeof light = {
    canvas: '#0a0a0a',
    paper: '#171717',
    ink: '#fafafa',
    muted: '#a3a3a3',
    line: '#404040',
    brand: '#8a9bff',
    savings: '#34d399',
    chartLine: '#f6a900',
    alert: '#ec145a',
    softYellow: '#3a2f0b',
    button: '#ffffff',
    onButton: '#262626',
};

export type Colors = typeof light;
export type ColorName = keyof Colors;

export function useColors(): Colors {
    return useColorScheme() === 'dark' ? dark : light;
}

export const space = { xs: 4, s: 8, m: 16, l: 24, xl: 40 } as const;

export const radius = { control: 10, card: 16 } as const;

/** The smallest height of anything to tap, in dp. */
export const TOUCH = 48;
