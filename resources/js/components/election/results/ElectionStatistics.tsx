import { BarChart3, ClipboardCheck, UserCheck, Users } from 'lucide-react';
import type { ResultMetrics } from './types';

export default function ElectionStatistics({ metrics }: { metrics: ResultMetrics }) {
    const items = [
        { label: 'Members enrolled', value: metrics.membersEnrolled.toLocaleString(), note: null, Icon: Users },
        { label: 'Eligible voters', value: metrics.eligibleVoters.toLocaleString(), note: null, Icon: UserCheck },
        { label: 'Ballots cast', value: metrics.ballotsCast.toLocaleString(), note: `${metrics.notVoted.toLocaleString()} did not vote`, Icon: ClipboardCheck },
        { label: 'Turnout', value: metrics.turnoutLabel, note: 'of eligible voters', Icon: BarChart3 },
    ];

    return (
        <dl className="rs-stats">
            {items.map(({ label, value, note, Icon }) => (
                <div className="rs-stat" key={label}>
                    <span className="rs-stat-icon" aria-hidden="true"><Icon /></span>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                    {note && <dd className="rs-stat-note">{note}</dd>}
                </div>
            ))}
        </dl>
    );
}
