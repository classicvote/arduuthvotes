import { ArrowRight, Info, LockKeyhole } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ElectionLayout from '../../layouts/ElectionLayout';
import BallotPosition from '../../components/election/ballot/BallotPosition';
import BallotSelectionSummary from '../../components/election/ballot/BallotSelectionSummary';
import {
    countCompleted,
    isResponseValidFor,
    readBallotResponses,
    saveBallotResponses,
    takePositionFocusRequest,
    type BallotData,
    type BallotResponse,
    type BallotResponses,
} from '../../components/election/ballotState';
import { appPath } from '../../utils/appPath';

type BallotProps = { ballot: BallotData };

function focusPosition(positionId: string): void {
    const element = document.getElementById(`position-${positionId}`);
    if (!element) return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    element.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
    element.focus({ preventScroll: true });
}

export default function Ballot({ ballot }: BallotProps) {
    const { positions, version } = ballot;
    const [responses, setResponses] = useState<BallotResponses>(() => readBallotResponses(version));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [highlightedPositionId, setHighlightedPositionId] = useState<string | null>(null);
    const completed = countCompleted(positions, responses);
    const incompleteCount = positions.length - completed;
    const hasApprovalPositions = positions.some((position) => position.method === 'approval_vote');

    useEffect(() => {
        const positionId = takePositionFocusRequest();
        if (!positionId) return;

        setHighlightedPositionId(positionId);
        window.requestAnimationFrame(() => focusPosition(positionId));
        const timer = window.setTimeout(() => setHighlightedPositionId(null), 2400);

        return () => window.clearTimeout(timer);
    }, []);

    const updateResponse = (positionId: string, response: BallotResponse) => {
        const updated = { ...responses, [positionId]: response };
        saveBallotResponses(version, updated);
        setResponses(updated);
        setErrors(({ [positionId]: _cleared, ...remaining }) => remaining);
    };

    const reviewBallot = () => {
        const missing = positions.filter((position) => !isResponseValidFor(position, responses[position.id]));
        if (missing.length > 0) {
            setErrors(Object.fromEntries(missing.map((position) => [
                position.id,
                position.method === 'approval_vote'
                    ? 'Vote Yes or No, or choose to abstain for this position.'
                    : 'Select a candidate, or choose to abstain for this position.',
            ])));
            focusPosition(missing[0].id);

            return;
        }

        saveBallotResponses(version, responses);
        router.visit(appPath('/review'));
    };

    return (
        <ElectionLayout showSignOut>
            <main className="election-main vb-main">
                <h1 className="vb-title">Cast your ballot</h1>
                <p className="vb-subtitle">Choose one candidate, or vote Yes or No if only one person is standing.</p>
                {positions.length === 0 ? (
                    <section className="vb-empty" role="status">
                        <Info aria-hidden="true" />
                        <div>
                            <strong>No ballot positions are available</strong>
                            <span>Please contact the election administrator.</span>
                        </div>
                    </section>
                ) : (
                    <div className="vb-layout">
                        <div className="vb-positions">
                            {positions.map((position) => (
                                <BallotPosition
                                    key={position.id}
                                    position={position}
                                    response={responses[position.id]}
                                    error={errors[position.id] ?? null}
                                    highlighted={highlightedPositionId === position.id}
                                    onChange={(response) => updateResponse(position.id, response)}
                                />
                            ))}
                            <div className="vb-mobile-notes">
                                {hasApprovalPositions && (
                                    <p className="vb-summary-info"><Info aria-hidden="true" /><span>A No vote counts against the candidate. Abstaining means you choose neither Yes nor No.</span></p>
                                )}
                                <p className="vb-private"><LockKeyhole aria-hidden="true" /><span>Your ballot is private.</span></p>
                            </div>
                        </div>
                        <BallotSelectionSummary
                            positions={positions}
                            responses={responses}
                            completed={completed}
                            hasApprovalPositions={hasApprovalPositions}
                        />
                    </div>
                )}
            </main>
            <div className="vb-action-bar">
                <div className="vb-action-progress" aria-live="polite">
                    <strong>{completed} of {positions.length} positions completed</strong>
                    {Object.keys(errors).length > 0 && incompleteCount > 0 && (
                        <span className="vb-action-error" role="alert">{incompleteCount} {incompleteCount === 1 ? 'position needs' : 'positions need'} a response</span>
                    )}
                </div>
                <p className="vb-action-hint">You can change your choices before submitting.</p>
                <button className="primary-button vb-review-button" type="button" onClick={reviewBallot} disabled={positions.length === 0}>
                    Review ballot <ArrowRight aria-hidden="true" />
                </button>
            </div>
        </ElectionLayout>
    );
}
