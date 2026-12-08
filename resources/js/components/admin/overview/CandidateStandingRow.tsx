import CandidatePortrait from '../../election/CandidatePortrait';
import { formatCount } from './formatting';
import type { CandidateStanding, CandidateStandingStatus } from './types';
import VoteProgressBar from './VoteProgressBar';

const statusLabels: Record<CandidateStandingStatus, string> = {
    leading: 'Leading',
    trailing: 'Trailing',
    tied: 'Tied',
    awaiting: 'Awaiting votes',
};

export default function CandidateStandingRow({ candidate, positionName }: { candidate: CandidateStanding; positionName: string }) {
    const votes = `${formatCount(candidate.votes)} ${candidate.votes === 1 ? 'vote' : 'votes'}`;

    return (
        <li className="sa-candidate">
            <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="sa-candidate-photo" />
            <div className="sa-candidate-info">
                <strong>{candidate.name}</strong>
                <span className="sa-candidate-meta">
                    <span>{votes}</span>
                    <span className={`sa-standing-badge is-${candidate.status}`}>{statusLabels[candidate.status]}</span>
                </span>
            </div>
            <span className="sa-candidate-percentage">{candidate.percentageLabel}</span>
            <VoteProgressBar
                percentage={candidate.percentage}
                tone={candidate.status}
                label={`${candidate.name}, ${positionName}`}
                valueText={`${candidate.percentageLabel} of valid votes, ${votes}, ${statusLabels[candidate.status].toLowerCase()}`}
            />
        </li>
    );
}
