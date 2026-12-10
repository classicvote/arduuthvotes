import CandidatePortrait from '../CandidatePortrait';
import type { BallotCandidate } from '../ballotState';
import FingerprintMark from './FingerprintMark';

type SingleCandidateApprovalProps = {
    candidate: BallotCandidate;
    groupName: string;
    answer: 'yes' | 'no' | null;
    onAnswer: (answer: 'yes' | 'no') => void;
};

export default function SingleCandidateApproval({ candidate, groupName, answer, onAnswer }: SingleCandidateApprovalProps) {
    return (
        <div className="vb-approval">
            <div className="vb-approval-candidate">
                <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="vb-photo" />
                <span className="vb-candidate-copy">
                    <strong>{candidate.name}</strong>
                    <span>{candidate.specialty || 'Specialty not specified'}</span>
                </span>
            </div>
            <div className="vb-approval-answers">
                {(['yes', 'no'] as const).map((option) => {
                    const selected = answer === option;

                    return (
                        <label className={`vb-answer is-${option} ${selected ? 'is-selected' : ''}`} key={option}>
                            <input className="vb-radio" type="radio" name={groupName} value={option} checked={selected} onChange={() => onAnswer(option)} />
                            <FingerprintMark marked={selected} />
                            <strong>{option === 'yes' ? 'Yes' : 'No'}</strong>
                            {selected && <span className="sr-only">Selected</span>}
                        </label>
                    );
                })}
            </div>
        </div>
    );
}
