export type BallotChoices = Record<string, string>;

const storageKey = 'ard-uuth-election-ballot';

function isBallotChoices(value: unknown): value is BallotChoices {
    return typeof value === 'object'
        && value !== null
        && !Array.isArray(value)
        && Object.values(value).every((choice) => typeof choice === 'string');
}

export function readBallotChoices(): BallotChoices {
    if (typeof window === 'undefined') return {};

    const stored = window.sessionStorage.getItem(storageKey);
    if (stored === null) return {};

    try {
        const parsed: unknown = JSON.parse(stored);
        if (isBallotChoices(parsed)) return parsed;
        console.warn('An invalid ballot draft was cleared from this browser session.');
    } catch (error) {
        console.error('Unable to read the saved ballot draft.', error);
    }

    window.sessionStorage.removeItem(storageKey);
    return {};
}

export function saveBallotChoices(choices: BallotChoices): void {
    if (typeof window !== 'undefined') {
        window.sessionStorage.setItem(storageKey, JSON.stringify(choices));
    }
}

export function clearBallotChoices(): void {
    if (typeof window !== 'undefined') {
        window.sessionStorage.removeItem(storageKey);
    }
}
