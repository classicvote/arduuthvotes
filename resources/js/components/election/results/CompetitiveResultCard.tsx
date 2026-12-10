import CandidatePortrait from '../CandidatePortrait';
import OutcomeBadge from './OutcomeBadge';
import type { ResultPosition } from './types';

export default function CompetitiveResultCard({ position }: { position: ResultPosition }) {
    return (
        <section className="rs-card" aria-labelledby={`result-${position.id}`}>
            <header className="rs-card-header">
                <h3 id={`result-${position.id}`}>{position.name}</h3>
                <span className="rs-method">Contested</span>
            </header>
            <ol className="rs-candidates">
                {position.candidates.map((candidate) => (
                    <li key={candidate.id} className={`rs-candidate ${candidate.isWinner ? 'is-winner' : ''}`}>
                        <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="rs-photo" />
                        <div className="rs-candidate-body">
                            <div className="rs-candidate-line">
                                <span className="rs-candidate-name">
                                    <strong>{candidate.name}</strong>
                                    <span>{candidate.specialty || 'Specialty not specified'}</span>
                                </span>
                                <span className="rs-candidate-figures">
                                    <strong>{candidate.percentageLabel}</strong>
                                    <span>{candidate.votes.toLocaleString()} {candidate.votes === 1 ? 'vote' : 'votes'}</span>
                                </span>
                            </div>
                            <span className="rs-bar" aria-hidden="true"><span style={{ width: `${Math.min(100, candidate.percentage)}%` }} /></span>
                            {candidate.isWinner && <OutcomeBadge outcome="winner" label="Winner" />}
                            {candidate.isTied && position.outcome === 'tie' && <OutcomeBadge outcome="tie" label="Tie — decision pending" />}
                        </div>
                    </li>
                ))}
            </ol>
            {position.outcome === 'no_valid_votes' && <OutcomeBadge outcome="no_valid_votes" label={position.outcomeLabel} />}
            <dl className="rs-card-totals">
                <div><dt>Valid votes</dt><dd>{position.validVotes.toLocaleString()}</dd></div>
                <div><dt>Abstentions</dt><dd>{position.voidVotes.toLocaleString()}</dd></div>
            </dl>
        </section>
    );
}
