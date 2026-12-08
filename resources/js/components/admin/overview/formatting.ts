const ELECTION_TIMEZONE = 'Africa/Lagos';

export function timezoneLabel(timezone: string): string {
    return timezone === ELECTION_TIMEZONE ? 'WAT' : timezone;
}

export function formatClockTime(value: string | number | null, timezone = ELECTION_TIMEZONE): string {
    if (value === null) {
        return '—';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    }).format(date);
}

export function formatLongDate(value: string | null, timezone = ELECTION_TIMEZONE): string {
    if (!value) {
        return 'Date not scheduled';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return 'Date unavailable';
    }

    return new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(date);
}

/**
 * Formats a remaining duration such as "02h 15m" or, inside the final hour, "14m 08s".
 */
export function formatDuration(milliseconds: number): string {
    const totalSeconds = Math.max(0, Math.floor(milliseconds / 1000));
    const days = Math.floor(totalSeconds / 86_400);
    const hours = Math.floor((totalSeconds % 86_400) / 3_600);
    const minutes = Math.floor((totalSeconds % 3_600) / 60);
    const seconds = totalSeconds % 60;
    const pad = (value: number) => value.toString().padStart(2, '0');

    if (days > 0) {
        return `${days}d ${pad(hours)}h ${pad(minutes)}m`;
    }

    if (hours > 0) {
        return `${pad(hours)}h ${pad(minutes)}m`;
    }

    return `${pad(minutes)}m ${pad(seconds)}s`;
}

export function formatCount(value: number): string {
    return value.toLocaleString('en-NG');
}
