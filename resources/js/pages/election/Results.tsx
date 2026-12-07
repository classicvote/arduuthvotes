import ElectionLayout from '../../layouts/ElectionLayout';
import CandidatePortrait from '../../components/election/CandidatePortrait';

type ResultsCandidate = { id: string; name: string; specialty: string | null; photoUrl?: string | null };
type ResultsPosition = { id: string; name: string; candidates: ResultsCandidate[] };
type PositionTally = { votes: Record<string, number>; valid: number; void: number };
type ResultsProps = {
    positions?: ResultsPosition[];
    closesAt?: string | null;
    metrics: { membersEnrolled: number; eligibleVoters: number; ballotsCast: number; turnout: number };
    tallies: Record<string, PositionTally>;
};

export default function Results({ positions = [], closesAt, metrics, tallies }: ResultsProps) {
    const closedLabel = closesAt
        ? new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Africa/Lagos',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
        }).format(new Date(closesAt))
        : '—';
    const turnoutLabel = Number.isInteger(metrics.turnout) ? String(metrics.turnout) : metrics.turnout.toFixed(1);

    return (
        <ElectionLayout showSignOut>
            <main className="election-main">
                <h1 className="page-title serif" style={{textAlign:'center'}}>Election results</h1>
                <p className="page-subtitle" style={{textAlign:'center'}}>Poll closed · {closedLabel} WAT</p>
                <div className="metrics">
                    <div className="metric"><span className="result-metric-label">Members enrolled</span><strong>{metrics.membersEnrolled}</strong></div>
                    <div className="metric"><span className="result-metric-label">Eligible voters</span><strong>{metrics.eligibleVoters}</strong></div>
                    <div className="metric"><span className="result-metric-label">Ballots cast</span><strong>{metrics.ballotsCast}</strong></div>
                    <div className="metric"><span className="result-metric-label">Turnout</span><strong>{turnoutLabel}%</strong><small>of eligible voters</small></div>
                </div>
                <h2 className="serif" style={{textAlign:'center',color:'var(--green-900)',fontSize:34,margin:'24px 0 4px'}}>Results by position</h2>
                <p style={{textAlign:'center',margin:'0 0 18px',color:'#3d43bb'}}>Percentages exclude abstentions.</p>
                <div className="result-grid">
                    {positions.map((position) => {
                        const tally = tallies[position.id] ?? {votes:{},valid:0,void:0};
                        const candidateVotes = position.candidates.map((candidate) => tally.votes[candidate.id] ?? 0);
                        const maxVotes = Math.max(...candidateVotes, 0);
                        const hasTie = maxVotes > 0 && candidateVotes.filter((votes) => votes === maxVotes).length > 1;

                        return (
                            <section className="result-card" key={position.id}>
                                <h3 className="result-position-name">{position.name}</h3>
                                {position.candidates.map((candidate) => {
                                    const votes = tally.votes[candidate.id] ?? 0;
                                    const share = tally.valid ? Math.round((votes / tally.valid) * 100) : 0;
                                    const winner = !hasTie && votes > 0 && votes === maxVotes;

                                    return (
                                        <div key={candidate.id} className={`result-candidate ${winner ? 'result-winner' : ''}`}>
                                            <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="result-portrait" />
                                            <div className="result-candidate-details">
                                                <strong>{candidate.name}</strong>
                                                {winner && <span className="badge winner-badge">Winner</span>}
                                                {hasTie && votes === maxVotes && <span className="badge winner-badge">Tie — decision pending</span>}
                                                <div>{candidate.specialty}</div>
                                                <div className="result-vote-total">{votes} votes · {share}%</div>
                                            </div>
                                        </div>
                                    );
                                })}
                                <div style={{display:'flex',justifyContent:'space-between'}}><span>Valid votes</span><strong>{tally.valid}</strong></div>
                                <div style={{display:'flex',justifyContent:'space-between',color:'#3d43bb'}}><span>Abstentions</span><strong>{tally.void}</strong></div>
                            </section>
                        );
                    })}
                </div>
            </main>
        </ElectionLayout>
    );
}
