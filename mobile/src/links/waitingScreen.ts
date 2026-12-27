let waiting: string | null = null;

/** Where somebody wanted to go when the sign-in screen came first. In memory only: a restart forgets it. */
export function keepScreen(screen: string): void {
    waiting = screen;
}

export function takeWaitingScreen(): string | null {
    const screen = waiting;
    waiting = null;

    return screen;
}
