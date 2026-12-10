import { ArrowLeft, Info } from 'lucide-react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ElectionLayout from '../../layouts/ElectionLayout';
import BallotReviewItem from '../../components/election/ballot/BallotReviewItem';
import FinalConfirmation from '../../components/election/ballot/FinalConfirmation';
import {
    clearBallotResponses,
    countCompleted,
    readBallotResponses,
    requestPositionFocus,
    submissionTokenFor,
    toSubmissionResponses,
    type BallotData,
} from '../../components/election/ballotState';
import { appPath } from '../../utils/appPath';

type ReviewProps = { ballot: BallotData };

function plural(count: number, singular: string, pluralForm: string): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

export default function Review({ ballot }: ReviewProps) {
    const { positions, version } = ballot;
    const [responses] = useState(() => readBallotResponses(version));
    const [confirmed, setConfirmed] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [submitError, setSubmitError] = useState('');
    const completed = countCompleted(positions, responses);
    const complete = positions.length > 0 && completed === positions.length;
    const selections = positions.filter((position) => position.method === 'candidate_selection' && responses[position.id]?.type === 'candidate').length;
    const approvals = positions.filter((position) => position.method === 'approval_vote' && responses[position.id]?.type === 'approval').length;
    const abstentions = positions.filter((position) => responses[position.id]?.type === 'abstain').length;

    const summaryParts = [
        selections > 0 ? plural(selections, 'candidate selected', 'candidates selected') : null,
        approvals > 0 ? plural(approvals, 'Yes/No vote', 'Yes/No votes') : null,
        abstentions > 0 ? plural(abstentions, 'abstention', 'abstentions') : null,
        positions.length - completed > 0 ? `${positions.length - completed} incomplete` : null,
    ].filter(Boolean);

    const changePosition = (positionId: string) => {
        requestPositionFocus(positionId);
        router.visit(appPath('/ballot'));
    };

    const submitBallot = () => {
        if (!complete || !confirmed || processing) return;

        setSubmitError('');
        setProcessing(true);
        router.post(appPath('/ballot'), {
            ballot_version: version,
            // The same token is reused if this exact ballot is retried after a dropped connection.
            submission_token: submissionTokenFor(version),
            responses: toSubmissionResponses(positions, responses),
        }, {
            preserveScroll: true,
            onSuccess: () => clearBallotResponses(),
            onError: (errors) => setSubmitError(
                errors.ballot
                ?? errors.responses
                ?? Object.entries(errors).find(([key]) => key.startsWith('responses.'))?.[1]
                ?? 'Your ballot could not be submitted. Please try again.',
            ),
            onHttpException: (response) => {
                setSubmitError(response.status === 403
                    ? 'Your ballot could not be accepted. The poll may have closed, or your membership is not on the eligible voter register.'
                    : response.status === 419
                        ? 'Your session expired. Refresh the page and sign in again; your ballot has not been submitted.'
                        : 'Your ballot could not be submitted. Please try again.');

                return false;
            },
            onNetworkError: () => {
                setSubmitError('We could not reach the server. Check your connection and press Submit ballot again; your ballot will only be counted once.');

                return false;
            },
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <ElectionLayout showSignOut>
            <main className="election-main vb-main">
                <h1 className="vb-title">Review your ballot</h1>
                <p className="vb-subtitle">Check your choices before you submit. You can still change any position.</p>
                {!complete ? (
                    <section className="vb-empty" role="status">
                        <Info aria-hidden="true" />
                        <div>
                            <strong>{completed === 0 ? 'Your ballot choices are not available' : 'Your ballot is not complete'}</strong>
                            <span>
                                {completed === 0
                                    ? 'Choices are kept only on this page for your privacy, so they are cleared if the page is reloaded or the ballot changes. Return to the ballot to make your choices.'
                                    : `${completed} of ${positions.length} positions have a response. Return to the ballot to finish.`}
                            </span>
                            <Link href={appPath('/ballot')} className="vb-back-link"><ArrowLeft aria-hidden="true" /> Back to ballot</Link>
                        </div>
                    </section>
                ) : (
                    <div className="vb-layout vb-review-layout">
                        <section className="vb-review" aria-labelledby="your-ballot">
                            <h2 id="your-ballot">Your ballot</h2>
                            <p className="vb-review-summary">{summaryParts.join(' · ')}</p>
                            <ul className="vb-review-list">
                                {positions.map((position) => (
                                    <BallotReviewItem
                                        key={position.id}
                                        position={position}
                                        response={responses[position.id]}
                                        onChange={() => changePosition(position.id)}
                                    />
                                ))}
                            </ul>
                            <Link href={appPath('/ballot')} className="vb-back-link"><ArrowLeft aria-hidden="true" /> Back to ballot</Link>
                        </section>
                        <FinalConfirmation
                            completed={completed}
                            total={positions.length}
                            confirmed={confirmed}
                            processing={processing}
                            error={submitError}
                            onConfirmedChange={setConfirmed}
                            onSubmit={submitBallot}
                        />
                    </div>
                )}
            </main>
        </ElectionLayout>
    );
}
