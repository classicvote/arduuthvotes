import { UserRound } from 'lucide-react';
import ApprovalStandingCard from './ApprovalStandingCard';
import CandidateStandingRow from './CandidateStandingRow';
import { formatCount } from './formatting';
import type { PositionStanding } from './types';

export default function PositionStandingCard({ position }: { position: PositionStanding }) {
    const headingId = `sa-position-${position.id}`;
    if (position.method === 'approval_vote' && position.approval) {
        return <ApprovalStandingCard position={position} />;
    }

    return (
        <section className="sa-card sa-position-card" aria-labelledby={headingId}>
            <h4 id={headingId}>{position.name}</h4>
            {position.candidates.length > 0 ? (
                <ul className="sa-candidate-list">
                    {position.candidates.map((candidate) => (
                        <CandidateStandingRow key={candidate.id} candidate={candidate} positionName={position.name} />
                    ))}
                </ul>
            ) : (
                <p className="sa-position-empty">
                    <UserRound aria-hidden="true" />
                    No approved candidates for this position.
                </p>
            )}
            <dl className="sa-position-totals">
                <div><dt>Valid votes</dt><dd>{formatCount(position.validVotes)}</dd></div>
                <div><dt>Abstentions</dt><dd>{formatCount(position.voidVotes)}</dd></div>
            </dl>
        </section>
    );
}
