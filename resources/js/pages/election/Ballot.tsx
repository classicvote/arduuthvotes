import { Fingerprint, LockKeyhole, ArrowRight, Info } from 'lucide-react';
import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Alert from '../../components/Alert';
import ElectionLayout from '../../layouts/ElectionLayout';
import CandidatePortrait from '../../components/election/CandidatePortrait';
import { readBallotChoices, saveBallotChoices } from '../../components/election/ballotState';
import { appPath } from '../../utils/appPath';

type CandidateData = { id: string; name: string; specialty: string | null; photoUrl?: string | null };
type PositionData = { id: string; name: string; candidates: CandidateData[] };
type BallotProps = { positions?: PositionData[] };

export default function Ballot({ positions: providedPositions }: BallotProps) {
    const positions = providedPositions ?? [];
    const [choices, setChoices] = useState(readBallotChoices);
    const focusPositionId = new URLSearchParams(window.location.search).get('position');
    const focusedPosition = positions.find((position) => position.id === focusPositionId);
    const visiblePositions = focusPositionId
        ? positions.filter((position) => position.id === focusPositionId)
        : positions;
    const completed = positions.filter((position) => choices[position.id] !== undefined).length;
    const allPositionsComplete = positions.length > 0 && completed === positions.length;

    useEffect(() => {
        if (!focusPositionId) return;
        document.getElementById(`position-${focusPositionId}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, [focusPositionId]);

    const updateChoice = (positionId: string, choice: string) => {
        const updatedChoices = { ...choices, [positionId]: choice };
        saveBallotChoices(updatedChoices);
        setChoices(updatedChoices);
    };

    return (
        <ElectionLayout showSignOut>
            <main className="election-main">
                <h1 className={`page-title serif ${focusedPosition ? 'ballot-focus-title' : ''}`}>{focusedPosition ? `Change your ${focusedPosition.name} choice` : 'Cast your ballot'}</h1>
                <p className={`page-subtitle ${focusedPosition ? 'ballot-focus-subtitle' : ''}`}>
                    {focusedPosition ? 'Select a new candidate or abstain. Your other choices will stay saved.' : 'Click a ballot box to mark your choice. Select one candidate per position.'}
                </p>
                {focusPositionId && !focusedPosition && <Alert>That ballot position could not be found.</Alert>}
                <div className="ballot-grid">
                    <div>
                        {visiblePositions.map((position) => (
                            <fieldset className="position-card" id={`position-${position.id}`} tabIndex={-1} key={position.id}>
                                <legend className="position-heading"><strong>{position.name}</strong><span className="badge">Select one</span></legend>
                                <div className="candidate-grid">
                                    {position.candidates.map((candidate) => {
                                        const selected = choices[position.id] === candidate.id;
                                        return (
                                            <button type="button" role="radio" aria-checked={selected} className={`candidate-card ${selected?'selected':''}`} onClick={() => updateChoice(position.id,candidate.id)} key={candidate.id}>
                                                <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} />
                                                <span><span className="candidate-name">{candidate.name}</span><span className="candidate-specialty" style={{display:'block'}}>{candidate.specialty}</span></span>
                                                <span className={`selection-mark ${selected?'is-selected':''}`}>
                                                    <span className="selection-box">{selected && <Fingerprint size={38} aria-hidden="true" />}</span>
                                                    <span>{selected?'Selected':'Tap to vote'}</span>
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                                <label className="abstain"><input type="radio" name={position.id} checked={choices[position.id]===`abstain:${position.id}`} onChange={() => updateChoice(position.id,`abstain:${position.id}`)} /> Abstain for this position</label>
                            </fieldset>
                        ))}
                    </div>
                    <aside className="summary-card" aria-live="polite">
                        {focusedPosition ? (
                            <article className="ballot-change-note">
                                <div className="ballot-change-note-label"><Info size={18} aria-hidden="true" /> Ballot update</div>
                                <h2>Other choices are saved</h2>
                                <p>Your selection for {focusedPosition.name} is the only one being changed.</p>
                                <Link href={appPath('/review')}>Return to ballot review <ArrowRight size={16} aria-hidden="true" /></Link>
                            </article>
                        ) : (
                            <>
                                <h2>Your selections</h2>
                                <div>{completed} of {positions.length} positions completed</div>
                                <div className="progress"><span style={{width:`${positions.length ? completed / positions.length * 100 : 0}%`}} /></div>
                                {positions.map((position) => <div className="summary-row" key={position.id}><strong>{position.name}</strong><div>{choices[position.id]?.startsWith('abstain')?'Abstained':position.candidates.find((candidate)=>candidate.id===choices[position.id])?.name||'Not selected'}</div></div>)}
                                <div style={{marginTop:18,display:'flex',gap:8,color:'var(--green-900)'}}><LockKeyhole /> Your ballot is private.</div>
                            </>
                        )}
                    </aside>
                </div>
            </main>
            <div className={`bottom-bar ${focusedPosition ? 'bottom-bar-focused' : ''}`}>
                {!focusedPosition && (
                    <div className="bottom-progress">
                        <strong>{`${completed} of ${positions.length}`}</strong>
                        <span>positions completed</span>
                    </div>
                )}
                {focusedPosition ? (
                    <Link className="primary-button" href={appPath('/review')}>Save selection <ArrowRight /></Link>
                ) : (
                    <button className="primary-button" disabled={!allPositionsComplete} onClick={() => router.visit(appPath('/review'))}>Review ballot <ArrowRight /></button>
                )}
            </div>
        </ElectionLayout>
    );
}
