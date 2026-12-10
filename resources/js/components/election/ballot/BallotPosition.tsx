import { AlertCircle } from 'lucide-react';
import type { BallotPositionData, BallotResponse } from '../ballotState';
import AbstentionOption from './AbstentionOption';
import CandidateSelectionCard from './CandidateSelectionCard';
import SingleCandidateApproval from './SingleCandidateApproval';

type BallotPositionProps = {
    position: BallotPositionData;
    response: BallotResponse | undefined;
    error: string | null;
    highlighted: boolean;
    onChange: (response: BallotResponse) => void;
};

export default function BallotPosition({ position, response, error, highlighted, onChange }: BallotPositionProps) {
    const groupName = `position-${position.id}`;
    const isApproval = position.method === 'approval_vote';
    const errorId = `${groupName}-error`;

    return (
        <fieldset
            className={`vb-position ${error ? 'has-error' : ''} ${highlighted ? 'is-highlighted' : ''}`}
            id={groupName}
            tabIndex={-1}
            aria-describedby={error ? errorId : undefined}
        >
            <legend className="vb-position-heading">
                <span>{position.name}</span>
                <span className="vb-badge">{isApproval ? 'Single candidate' : 'Select one'}</span>
            </legend>
            {isApproval && position.question && <p className="vb-question">{position.question}</p>}
            {isApproval && position.candidates[0] ? (
                <SingleCandidateApproval
                    candidate={position.candidates[0]}
                    groupName={groupName}
                    answer={response?.type === 'approval' ? response.answer : null}
                    onAnswer={(answer) => onChange({ type: 'approval', answer })}
                />
            ) : (
                <div className="vb-candidate-grid">
                    {position.candidates.map((candidate) => (
                        <CandidateSelectionCard
                            key={candidate.id}
                            candidate={candidate}
                            groupName={groupName}
                            selected={response?.type === 'candidate' && response.candidateId === candidate.id}
                            onSelect={() => onChange({ type: 'candidate', candidateId: candidate.id })}
                        />
                    ))}
                </div>
            )}
            {position.allowsAbstention && (
                <AbstentionOption groupName={groupName} selected={response?.type === 'abstain'} onSelect={() => onChange({ type: 'abstain' })} />
            )}
            {error && <p className="vb-position-error" id={errorId} role="alert"><AlertCircle aria-hidden="true" /> {error}</p>}
        </fieldset>
    );
}
