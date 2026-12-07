import { LockKeyhole, Check, ArrowLeft, ArrowRight } from 'lucide-react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import ElectionLayout from '../../layouts/ElectionLayout';
import CandidatePortrait from '../../components/election/CandidatePortrait';
import { clearBallotChoices, readBallotChoices } from '../../components/election/ballotState';
import { appPath } from '../../utils/appPath';

type ReviewCandidate = { id: string; name: string; specialty: string | null; photoUrl?: string | null };
type ReviewPosition = { id: string; name: string; candidates: ReviewCandidate[] };
type ReviewProps = { positions?: ReviewPosition[] };

export default function Review({ positions = [] }: ReviewProps) {
    const [confirmed, setConfirmed] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [submitError, setSubmitError] = useState('');
    const [choices] = useState(readBallotChoices);
    const completedCount = positions.filter((position) => choices[position.id] !== undefined).length;
    const abstentionCount = positions.filter((position) => choices[position.id] === `abstain:${position.id}`).length;
    const selectionCount = completedCount - abstentionCount;
    const allPositionsComplete = positions.length > 0 && completedCount === positions.length;

    const submitBallot = () => {
        const submissionChoices = Object.fromEntries(positions.map((position) => [
            position.id,
            choices[position.id]?.startsWith('abstain:') ? null : choices[position.id] ?? null,
        ]));

        setSubmitError('');
        setProcessing(true);
        router.post(appPath('/ballot'), { choices: submissionChoices }, {
            onSuccess: () => clearBallotChoices(),
            onError: (errors) => setSubmitError(errors.ballot ?? errors.choices ?? 'Your ballot could not be submitted. Please try again.'),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <ElectionLayout showSignOut>
            <main className="election-main">
                <h1 className="page-title serif">Review your ballot</h1>
                <p className="page-subtitle">Check your choices before you submit. You can still change any position.</p>
                <div className="review-grid">
                    <section className="review-card">
                        <h2 style={{color:'var(--green-900)',marginTop:0}}>Your ballot</h2>
                        <p>{selectionCount} candidate selections · {abstentionCount} abstentions · {positions.length - completedCount} incomplete</p>
                        {positions.map((position) => {
                            const choice = choices[position.id];
                            const isAbstained = choice === `abstain:${position.id}`;
                            const candidate = position.candidates.find((item) => item.id === choice);

                            return (
                                <div className="review-row" key={position.id}>
                                    <span className="badge review-position-badge">{position.name}</span>
                                    {candidate
                                        ? <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} />
                                        : <span className="candidate-photo" aria-hidden="true">{isAbstained ? '—' : '?'}</span>}
                                    <div className="review-candidate-details">
                                        <strong>{candidate?.name ?? (isAbstained ? 'Abstained' : 'Not selected')}</strong>
                                        <div>{candidate?.specialty ?? (isAbstained ? 'No vote for this position' : 'Choose a candidate or abstain')}</div>
                                    </div>
                                    <Link
                                        className="change-link"
                                        href={appPath(`/ballot?position=${encodeURIComponent(position.id)}`)}
                                        aria-label={`Change choice for ${position.name}`}
                                        style={{fontWeight:800}}
                                    >
                                        Change
                                    </Link>
                                </div>
                            );
                        })}
                    </section>
                    <aside className="review-card" aria-labelledby="final-confirmation">
                        <h2 id="final-confirmation" style={{color:'var(--green-900)',marginTop:0}}>Final confirmation</h2>
                        <div className="notice"><Check /> {completedCount} of {positions.length} positions completed</div>
                        <p className="irreversible-warning"><strong>Once submitted, your ballot cannot be changed.</strong></p>
                        <label className="final-confirmation">
                            <input type="checkbox" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
                            I confirm these are my choices.
                        </label>
                        {submitError && <Alert>{submitError}</Alert>}
                        <button
                            className="primary-button submit-ballot-button"
                            disabled={!confirmed || !allPositionsComplete || processing}
                            onClick={submitBallot}
                        >
                            {processing ? 'Submitting…' : 'Submit ballot'} {!processing && <ArrowRight />}
                        </button>
                        <p className="privacy-assurance"><LockKeyhole size={22} strokeWidth={2.25} aria-hidden="true" /> Your ballot is private.</p>
                    </aside>
                </div>
                <Link href={appPath('/ballot')} className="back-to-ballot"><ArrowLeft /> Back to ballot</Link>
            </main>
        </ElectionLayout>
    );
}
