import { useCallback, useEffect, useRef, useState } from 'react';
import type { ConnectionState, SuperAdminSnapshot } from './types';

const MAX_BACKOFF_MILLISECONDS = 30_000;

type LiveStandingsResult = {
    snapshot: SuperAdminSnapshot | null;
    connection: ConnectionState;
    /** Server time minus browser time, measured at the last successful refresh. */
    serverOffsetMilliseconds: number;
    refreshNow: () => void;
};

/**
 * Polls the super admin aggregate endpoint without overlapping requests.
 *
 * Polling pauses while the tab is hidden, backs off on temporary failures,
 * keeps the last good snapshot instead of showing zeros, and stops for good
 * when the session expires or access is revoked. Snapshots stay in memory only.
 */
export function useLiveStandings(endpoint: string, initialIntervalSeconds: number): LiveStandingsResult {
    const [snapshot, setSnapshot] = useState<SuperAdminSnapshot | null>(null);
    const [connection, setConnection] = useState<ConnectionState>('loading');
    const [serverOffsetMilliseconds, setServerOffsetMilliseconds] = useState(0);
    const timer = useRef<number | null>(null);
    const controller = useRef<AbortController | null>(null);
    const inFlight = useRef(false);
    const stopped = useRef(false);
    const failures = useRef(0);
    const intervalSeconds = useRef(Math.max(1, initialIntervalSeconds));
    const poll = useRef<() => void>(() => undefined);

    const clearTimer = () => {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
            timer.current = null;
        }
    };

    const schedule = (delayMilliseconds: number) => {
        clearTimer();
        if (stopped.current || document.visibilityState === 'hidden') {
            return;
        }

        timer.current = window.setTimeout(() => poll.current(), delayMilliseconds);
    };

    poll.current = async () => {
        if (inFlight.current || stopped.current) {
            return;
        }

        inFlight.current = true;
        const abort = new AbortController();
        controller.current = abort;
        const requestedAt = Date.now();

        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: abort.signal,
            });

            if (response.status === 401) {
                stopped.current = true;
                setConnection('expired');

                return;
            }

            if (response.status === 403) {
                stopped.current = true;
                setSnapshot(null);
                setConnection('forbidden');

                return;
            }

            if (!response.ok) {
                throw new Error(`Live standings request failed with status ${response.status}.`);
            }

            const data = (await response.json()) as SuperAdminSnapshot;
            const receivedAt = Date.now();
            const serverTimestamp = Date.parse(data.serverNow);

            failures.current = 0;
            intervalSeconds.current = Math.max(1, data.refreshIntervalSeconds || intervalSeconds.current);
            if (Number.isFinite(serverTimestamp)) {
                setServerOffsetMilliseconds(serverTimestamp - (requestedAt + receivedAt) / 2);
            }
            setSnapshot(data);
            setConnection('live');
            schedule(intervalSeconds.current * 1000);
        } catch (error) {
            if (abort.signal.aborted) {
                return;
            }

            failures.current += 1;
            setConnection('reconnecting');
            schedule(Math.min(MAX_BACKOFF_MILLISECONDS, intervalSeconds.current * 1000 * 2 ** failures.current));
        } finally {
            inFlight.current = false;
            if (controller.current === abort) {
                controller.current = null;
            }
        }
    };

    const refreshNow = useCallback(() => {
        clearTimer();
        poll.current();
    }, []);

    useEffect(() => {
        stopped.current = false;
        poll.current();

        const handleVisibility = () => {
            if (stopped.current) {
                return;
            }

            if (document.visibilityState === 'hidden') {
                clearTimer();
                controller.current?.abort();
                setConnection((current) => (current === 'live' ? 'paused' : current));

                return;
            }

            refreshNow();
        };

        document.addEventListener('visibilitychange', handleVisibility);

        return () => {
            stopped.current = true;
            document.removeEventListener('visibilitychange', handleVisibility);
            clearTimer();
            controller.current?.abort();
        };
    }, [endpoint, refreshNow]);

    return { snapshot, connection, serverOffsetMilliseconds, refreshNow };
}

/**
 * A once-per-second clock aligned to the server's time; it never triggers requests.
 */
export function useServerClock(serverOffsetMilliseconds: number): number {
    const [now, setNow] = useState(() => Date.now() + serverOffsetMilliseconds);

    useEffect(() => {
        const tick = () => setNow(Date.now() + serverOffsetMilliseconds);
        tick();
        const interval = window.setInterval(tick, 1000);

        return () => window.clearInterval(interval);
    }, [serverOffsetMilliseconds]);

    return now;
}
