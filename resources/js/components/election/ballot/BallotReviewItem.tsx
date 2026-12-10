import CandidatePortrait from '../CandidatePortrait';
import { describeResponse, type BallotPositionData, type BallotResponse } from '../ballotState';
import FingerprintMark from './FingerprintMark';

type BallotReviewItemProps = {
    position: BallotPositionData;
    response: BallotResponse | undefined;
    onChange: () => void;
};

export default function BallotReviewItem({ position, response, onChange }: BallotReviewItemProps) {
    const { label, candidate } = describeResponse(position, response);
    const abstained = label === 'Abstained';
    const unanswered = label === 'Not yet selected';

    return (
        <li className={`vb-review-item ${abstained ? 'is-abstained' : ''} ${unanswered ? 'is-unanswered' : ''}`}>
            {candidate
                ? <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="vb-review-photo" />
                : <span className="candidate-photo vb-review-photo vb-review-photo-empty" aria-hidden="true">—</span>}
            <div className="vb-review-copy">
                <span className="vb-badge">{position.name}</span>
                <strong>{candidate?.name ?? (abstained ? 'Abstained' : 'Not yet selected')}</strong>
                <span>{candidate ? (candidate.specialty || 'Specialty not specified') : abstained ? 'No vote for this position.' : 'Return to the ballot to respond.'}</span>
            </div>
            {candidate ? (
                <span className="vb-review-response">
                    <FingerprintMark marked size="small" />
                    <strong>{label}</strong>
                </span>
            ) : (
                <span className="vb-review-response is-plain"><strong>{abstained ? 'Abstained' : 'Missing'}</strong></span>
            )}
            <button type="button" className="vb-change-link" onClick={onChange} aria-label={`Change your response for ${position.name}`}>Change</button>
        </li>
    );
}
