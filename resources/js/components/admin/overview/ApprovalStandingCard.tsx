import CandidatePortrait from '../../election/CandidatePortrait';
import { formatCount } from './formatting';
import type { PositionStanding } from './types';
import VoteProgressBar from './VoteProgressBar';

export default function ApprovalStandingCard({ position }: { position: PositionStanding }) {
    const approval = position.approval;
    const headingId = `sa-position-${position.id}`;
    if (!approval) return null;

    const answers = [
        { key: 'yes' as const, label: 'Yes', votes: approval.yesVotes, percentage: approval.yesPercentage, percentageLabel: approval.yesLabel },
        { key: 'no' as const, label: 'No', votes: approval.noVotes, percentage: approval.noPercentage, percentageLabel: approval.noLabel },
    ];

    return (
        <section className="sa-card sa-position-card sa-approval-card" aria-labelledby={headingId}>
            <div className="sa-approval-heading">
                <h4 id={headingId}>{position.name}</h4>
                <span className="sa-approval-badge">Single candidate</span>
            </div>
            <div className="sa-approval-candidate">
                <CandidatePortrait name={approval.candidate.name} photoUrl={approval.candidate.photoUrl} className="sa-candidate-photo" />
                <span>
                    <strong>{approval.candidate.name}</strong>
                    <small>{approval.candidate.specialty || 'Specialty not specified'}</small>
                </span>
                {position.outcome && position.outcomeLabel && (
                    <span className={`sa-standing-badge sa-approval-outcome is-${position.outcome}`}>{position.outcomeLabel}</span>
                )}
            </div>
            <ul className="sa-approval-answers">
                {answers.map((answer) => {
                    const votes = `${formatCount(answer.votes)} ${answer.votes === 1 ? 'vote' : 'votes'}`;

                    return (
                        <li key={answer.key} className={`sa-approval-answer is-${answer.key}`}>
                            <span className="sa-approval-answer-label">{answer.label}</span>
                            <span className="sa-approval-answer-votes">{votes}</span>
                            <span className="sa-candidate-percentage">{answer.percentageLabel}</span>
                            <VoteProgressBar
                                percentage={answer.percentage}
                                tone={answer.key}
                                label={`${answer.label} votes, ${position.name}`}
                                valueText={`${answer.percentageLabel} of valid Yes and No votes, ${votes}`}
                            />
                        </li>
                    );
                })}
            </ul>
            <dl className="sa-position-totals">
                <div><dt>Valid votes</dt><dd>{formatCount(position.validVotes)}</dd></div>
                <div><dt>Abstentions</dt><dd>{formatCount(position.voidVotes)}</dd></div>
            </dl>
        </section>
    );
}
