import { CalendarDays, Clock3, Hourglass } from 'lucide-react';
import { formatClockTime, formatDuration, formatLongDate, timezoneLabel } from './formatting';
import type { OverviewElection } from './types';

type PollScheduleProps = {
    election: OverviewElection | null;
    loading: boolean;
    serverNowMilliseconds: number;
};

export default function PollSchedule({ election, loading, serverNowMilliseconds }: PollScheduleProps) {
    const timezone = election?.timezone ?? 'Africa/Lagos';

    return (
        <section className="sa-card sa-schedule" aria-labelledby="sa-schedule-title" aria-busy={loading}>
            <h3 id="sa-schedule-title">Poll schedule</h3>
            {loading ? (
                <div className="sa-skeleton-stack"><span className="sa-skeleton sa-skeleton-line" /><span className="sa-skeleton sa-skeleton-bar" /></div>
            ) : (
                <>
                    <div className="sa-schedule-times">
                        <span><CalendarDays aria-hidden="true" />{formatLongDate(election?.opensAt ?? null, timezone)}</span>
                        <span>
                            <Clock3 aria-hidden="true" />
                            {election?.opensAt && election.closesAt
                                ? `${formatClockTime(election.opensAt, timezone)} – ${formatClockTime(election.closesAt, timezone)} ${timezoneLabel(timezone)}`
                                : 'Times not scheduled'}
                        </span>
                    </div>
                    <p className="sa-schedule-countdown" aria-live="off">
                        <Hourglass aria-hidden="true" />
                        <strong>{countdownLabel(election, serverNowMilliseconds)}</strong>
                    </p>
                </>
            )}
        </section>
    );
}

/**
 * The countdown is display-only. Poll status always comes from the server.
 */
function countdownLabel(election: OverviewElection | null, now: number): string {
    if (!election || !election.opensAt || !election.closesAt) {
        return 'Poll not scheduled';
    }

    const opensAt = Date.parse(election.opensAt);
    const closesAt = Date.parse(election.closesAt);

    switch (election.status) {
        case 'scheduled':
            return opensAt > now ? `Opens in ${formatDuration(opensAt - now)}` : 'Opening — awaiting server confirmation';
        case 'open':
            return closesAt > now ? `${formatDuration(closesAt - now)} remaining` : 'Closing — awaiting server confirmation';
        case 'suspended':
            return 'Voting is suspended';
        case 'published':
            return 'Poll closed · results published';
        case 'closed':
            return 'Poll closed';
        default:
            return 'Poll not scheduled';
    }
}
