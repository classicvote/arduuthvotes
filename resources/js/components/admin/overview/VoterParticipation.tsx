import { TriangleAlert } from 'lucide-react';
import { formatCount } from './formatting';
import type { OverviewParticipation } from './types';
import VoteProgressBar from './VoteProgressBar';

export default function VoterParticipation({ participation }: { participation: OverviewParticipation | null }) {
    return (
        <section className="sa-card sa-participation" aria-labelledby="sa-participation-title" aria-busy={participation === null}>
            <h3 id="sa-participation-title">Voter participation</h3>
            {participation === null ? (
                <div className="sa-skeleton-stack"><span className="sa-skeleton sa-skeleton-bar" /><span className="sa-skeleton sa-skeleton-line" /></div>
            ) : (
                <>
                    <div className="sa-participation-bar">
                        <VoteProgressBar
                            percentage={participation.turnout}
                            tone="participation"
                            label="Voter turnout"
                            valueText={`${participation.turnoutLabel} turnout, ${formatCount(participation.voted)} voted`}
                        />
                        <strong>{participation.turnoutLabel}</strong>
                    </div>
                    <div className="sa-participation-values">
                        <span>{formatCount(participation.voted)} voted</span>
                        <span>{formatCount(participation.notVoted)} not yet voted</span>
                    </div>
                    {!participation.reconciled && (
                        <div className="sa-alert is-warning" role="alert">
                            <TriangleAlert aria-hidden="true" />
                            <div>
                                <strong>Participation records need review</strong>
                                <ul>{participation.issues.map((issue) => <li key={issue}>{issue}</li>)}</ul>
                            </div>
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
