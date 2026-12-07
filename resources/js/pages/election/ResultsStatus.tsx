import { Clock3, LockKeyhole, RefreshCw, Hourglass } from 'lucide-react';
import { usePoll } from '@inertiajs/react';
import ElectionLayout from '../../layouts/ElectionLayout';
import PollCountdown from '../../components/election/PollCountdown';

type ResultsStatusProps = {
    serverNow: string;
    opensAt: string | null;
    closesAt: string | null;
    timezone: string;
    status: 'scheduled' | 'open' | 'closed' | 'suspended' | 'draft';
    showCountdown: boolean;
};

export default function ResultsStatus({ serverNow, opensAt, closesAt, timezone, status, showCountdown }: ResultsStatusProps) {
    usePoll(30_000, { only: ['serverNow', 'opensAt', 'closesAt', 'timezone', 'status', 'showCountdown'] });

    const formatDateTime = (value: string | null) => value ? new Intl.DateTimeFormat('en-GB', {
        timeZone: timezone,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZoneName: 'short',
        hour12: true,
    }).format(new Date(value)) : 'Not scheduled';
    const closingLabel = formatDateTime(closesAt);
    const openingLabel = formatDateTime(opensAt);
    const statusLabel = status === 'scheduled'
        ? 'Poll scheduled'
        : status === 'suspended'
            ? 'Poll suspended'
            : status === 'closed'
                ? 'Poll closed'
                : status === 'draft'
                    ? 'Poll not scheduled'
                    : 'Poll in progress';
    const activityMessage = status === 'scheduled'
        ? `Voting opens at ${openingLabel}.`
        : status === 'open'
            ? 'Voting is ongoing. Results will display when the poll ends.'
            : status === 'suspended'
                ? 'Voting is temporarily suspended.'
                : status === 'closed'
                    ? 'Voting has closed. Results are being finalized.'
                    : 'The poll has not been scheduled yet.';
    const countdownMessage = !showCountdown
        ? 'The voter countdown is hidden. Results will still publish automatically at poll close.'
        : status === 'scheduled'
            ? 'The countdown starts when voting opens.'
            : status === 'suspended'
                ? 'The countdown is not shown while the poll is suspended.'
                : status === 'closed'
                    ? 'Voting has closed.'
                    : 'The poll has not been scheduled yet.';

    return (
        <ElectionLayout showSignOut>
            <main className="election-main">
                <h1 className="page-title serif">Results status</h1>
                <p className="page-subtitle">Official results are published automatically when voting closes.</p>
                <section className="status-card">
                    <div>
                        <span className="badge poll-status"><span aria-hidden="true" /> {statusLabel}</span>
                        <div className="status-awaiting"><Hourglass className="animated-hourglass" size={54} color="#006844"/><div><h2>Awaiting official results</h2><div>{activityMessage}</div></div></div>
                        {showCountdown && status === 'open' && closesAt
                            ? <><strong style={{color:'var(--green-900)',fontSize:24}}>Poll closes in</strong><PollCountdown serverNow={serverNow} closesAt={closesAt} /></>
                            : <p className="status-closing-time">{countdownMessage}</p>}
                        <p className="status-closing-time"><strong>POLL CLOSING TIME</strong><span>{closingLabel}</span></p>
                    </div>
                    <aside className="status-publication">
                        <h2 style={{color:'var(--green-900)',marginTop:0}}>Publication progress</h2>
                        <div className="publication-steps">
                            <div className="publication-step">
                                <span className="publication-step-icon"><span className="poll-status-dot" aria-hidden="true" /></span>
                                <div className="publication-step-copy"><strong>{statusLabel}</strong><p>{activityMessage}</p></div>
                            </div>
                            <div className="publication-step">
                                <span className="publication-step-icon"><Clock3 size={20} aria-hidden="true" /></span>
                                <div className="publication-step-copy"><strong>Voting closed</strong><p>When the countdown ends.</p></div>
                            </div>
                            <div className="publication-step">
                                <span className="publication-step-icon"><LockKeyhole size={20} aria-hidden="true" /></span>
                                <div className="publication-step-copy"><strong>Results published</strong><p>Displays automatically after reconciliation.</p></div>
                            </div>
                        </div>
                    </aside>
                </section>
                <div className="refresh-notice"><RefreshCw size={22} aria-hidden="true" /><span>This page checks for poll updates every 30 seconds.</span></div>
            </main>
        </ElectionLayout>
    );
}
