import { Info, LockKeyhole } from 'lucide-react';
import { describeResponse, type BallotPositionData, type BallotResponses } from '../ballotState';

type BallotSelectionSummaryProps = {
    positions: BallotPositionData[];
    responses: BallotResponses;
    completed: number;
    hasApprovalPositions: boolean;
};

export default function BallotSelectionSummary({ positions, responses, completed, hasApprovalPositions }: BallotSelectionSummaryProps) {
    const percentage = positions.length > 0 ? (completed / positions.length) * 100 : 0;

    return (
        <aside className="vb-summary" aria-labelledby="ballot-summary-title">
            <h2 id="ballot-summary-title">Your selections</h2>
            <p className="vb-summary-count" aria-live="polite">{completed} of {positions.length} positions completed</p>
            <div className="vb-progress" role="progressbar" aria-label="Ballot completion" aria-valuemin={0} aria-valuemax={positions.length} aria-valuenow={completed}>
                <span style={{ width: `${percentage}%` }} />
            </div>
            <ul className="vb-summary-list">
                {positions.map((position) => {
                    const response = responses[position.id];
                    const { label, candidate } = describeResponse(position, response);
                    const isAnswer = label === 'Yes' || label === 'No';

                    return (
                        <li key={position.id}>
                            <strong>{position.name}</strong>
                            <span className="vb-summary-choice">
                                <span className={candidate || label === 'Abstained' ? '' : 'is-empty'}>{candidate?.name ?? label}</span>
                                {isAnswer && <span className={`vb-summary-answer is-${label.toLowerCase()}`}>{label}</span>}
                            </span>
                        </li>
                    );
                })}
            </ul>
            {hasApprovalPositions && (
                <p className="vb-summary-info"><Info aria-hidden="true" /><span>A No vote counts against the candidate. Abstaining means you choose neither Yes nor No.</span></p>
            )}
            <p className="vb-private"><LockKeyhole aria-hidden="true" /><span>Your ballot is private.</span></p>
        </aside>
    );
}
