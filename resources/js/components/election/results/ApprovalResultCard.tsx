import CandidatePortrait from '../CandidatePortrait';
import OutcomeBadge from './OutcomeBadge';
import type { ResultPosition } from './types';

type ApprovalResultCardProps = { position: ResultPosition; provisional?: boolean };

export default function ApprovalResultCard({ position, provisional = false }: ApprovalResultCardProps) {
    const approval = position.approval;
    if (!approval) return null;

    return (
        <section className="rs-card rs-approval" aria-labelledby={`result-${position.id}`}>
            <header className="rs-card-header">
                <h3 id={`result-${position.id}`}>{position.name}</h3>
                <span className="rs-method is-approval">Single candidate</span>
            </header>
            <div className="rs-approval-candidate">
                <CandidatePortrait name={approval.candidate.name} photoUrl={approval.candidate.photoUrl} className="rs-photo" />
                <span className="rs-candidate-name">
                    <strong>{approval.candidate.name}</strong>
                    <span>{approval.candidate.specialty || 'Specialty not specified'}</span>
                </span>
                {!provisional && <OutcomeBadge outcome={position.outcome} label={position.outcomeLabel} />}
            </div>
            <div className="rs-answer is-yes">
                <div className="rs-answer-line">
                    <strong>Yes</strong>
                    <span><strong>{approval.yesLabel}</strong> · {approval.yesVotes.toLocaleString()} {approval.yesVotes === 1 ? 'vote' : 'votes'}</span>
                </div>
                <span className="rs-bar" aria-hidden="true"><span style={{ width: `${Math.min(100, approval.yesPercentage)}%` }} /></span>
            </div>
            <div className="rs-answer is-no">
                <div className="rs-answer-line">
                    <strong>No</strong>
                    <span><strong>{approval.noLabel}</strong> · {approval.noVotes.toLocaleString()} {approval.noVotes === 1 ? 'vote' : 'votes'}</span>
                </div>
                <span className="rs-bar" aria-hidden="true"><span style={{ width: `${Math.min(100, approval.noPercentage)}%` }} /></span>
            </div>
            {!provisional && position.outcomeNote && <p className="rs-note">{position.outcomeNote}</p>}
            <dl className="rs-card-totals">
                <div><dt>Valid votes</dt><dd>{position.validVotes.toLocaleString()}</dd></div>
                <div><dt>Abstentions</dt><dd>{position.voidVotes.toLocaleString()}</dd></div>
            </dl>
        </section>
    );
}
