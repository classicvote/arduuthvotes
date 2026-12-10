import CandidatePortrait from '../CandidatePortrait';
import type { BallotCandidate } from '../ballotState';
import FingerprintMark from './FingerprintMark';

type CandidateSelectionCardProps = {
    candidate: BallotCandidate;
    groupName: string;
    selected: boolean;
    onSelect: () => void;
};

export default function CandidateSelectionCard({ candidate, groupName, selected, onSelect }: CandidateSelectionCardProps) {
    return (
        <label className={`vb-candidate ${selected ? 'is-selected' : ''}`}>
            <input className="vb-radio" type="radio" name={groupName} value={candidate.id} checked={selected} onChange={onSelect} />
            <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="vb-photo" />
            <span className="vb-candidate-copy">
                <strong>{candidate.name}</strong>
                <span>{candidate.specialty || 'Specialty not specified'}</span>
            </span>
            <FingerprintMark marked={selected} />
            {selected && <span className="sr-only">Selected</span>}
        </label>
    );
}
