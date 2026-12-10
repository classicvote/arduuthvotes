import { LockKeyhole, RefreshCw, ShieldAlert, Vote } from 'lucide-react';
import PositionStandingCard from './PositionStandingCard';
import { formatCount } from './formatting';
import type { ConnectionState, LiveStandings as LiveStandingsData, OverviewElection } from './types';

type LiveStandingsProps = {
    standings: LiveStandingsData | null;
    election: OverviewElection | null;
    ballotsCast: number;
    refreshIntervalSeconds: number;
    connection: ConnectionState;
};

export default function LiveStandings({ standings, election, ballotsCast, refreshIntervalSeconds, connection }: LiveStandingsProps) {
    const isOfficial = standings?.phase === 'official';
    const isLive = connection === 'live' && standings?.state === 'available';
    const interval = `Updates every ${refreshIntervalSeconds}s`;

    return (
        <section className="sa-standings" aria-labelledby="sa-standings-title">
            <div className="sa-standings-heading">
                <div>
                    <h3 id="sa-standings-title">
                        <span className={`sa-live-dot ${isLive ? 'is-live' : ''}`} aria-hidden="true" />
                        {isOfficial ? 'Final results' : 'Live standings'}
                    </h3>
                    <p className="sa-standings-note is-desktop">
                        {isOfficial
                            ? 'Percentages exclude abstentions. Verified official results.'
                            : 'Percentages exclude abstentions. Results are provisional until polls close.'}
                    </p>
                    <p className="sa-standings-note is-mobile">
                        {isOfficial ? 'Official results' : 'Provisional results'} • {interval}
                        <br />
                        Percentages exclude abstentions.
                    </p>
                </div>
                <div className="sa-standings-meta">
                    <span><LockKeyhole aria-hidden="true" />Super Admin only</span>
                    <span className="sa-meta-divider" aria-hidden="true" />
                    <span className="sa-refresh-meta"><RefreshCw aria-hidden="true" />{interval}</span>
                </div>
            </div>

            <StandingsBody standings={standings} election={election} ballotsCast={ballotsCast} />
        </section>
    );
}

function StandingsBody({ standings, election, ballotsCast }: { standings: LiveStandingsData | null; election: OverviewElection | null; ballotsCast: number }) {
    if (standings === null) {
        return (
            <div className="sa-position-grid" aria-busy="true" aria-label="Loading live standings">
                {[0, 1, 2].map((key) => (
                    <div className="sa-card sa-position-card is-skeleton" key={key}>
                        <span className="sa-skeleton sa-skeleton-title" />
                        {[0, 1].map((row) => (
                            <div className="sa-skeleton-candidate" key={row}>
                                <span className="sa-skeleton sa-skeleton-photo" />
                                <div><span className="sa-skeleton sa-skeleton-line" /><span className="sa-skeleton sa-skeleton-bar" /></div>
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        );
    }

    if (standings.state === 'no_election' || election === null) {
        return <StandingsMessage title="No election configured" text="Create the election in Election settings to begin monitoring." />;
    }

    if (standings.state === 'integrity_failure') {
        return (
            <div className="sa-alert is-danger" role="alert">
                <ShieldAlert aria-hidden="true" />
                <div>
                    <strong>Standings withheld — ballot integrity check failed</strong>
                    <span>A stored ballot could not be verified, so no totals are shown. Investigate before relying on any result.</span>
                </div>
            </div>
        );
    }

    if (standings.state === 'no_positions') {
        return <StandingsMessage title="No positions configured" text="Add positions and approve candidates to see standings here." />;
    }

    const waitingForBatch = standings.phase === 'provisional' && standings.pendingBallots > 0;

    return (
        <>
            {ballotsCast === 0 && election.status !== 'draft' && (
                <p className="sa-standings-info" role="status">
                    <Vote aria-hidden="true" />
                    {election.status === 'scheduled' ? 'Voting has not started. Standings appear once ballots are accepted.' : 'No ballots have been submitted yet.'}
                </p>
            )}
            {waitingForBatch && (
                <p className="sa-standings-info" role="status">
                    <LockKeyhole aria-hidden="true" />
                    Showing {formatCount(standings.reportedBallots)} ballots. To protect ballot secrecy, standings update in batches of {standings.batchSize}; {formatCount(standings.pendingBallots)} newer {standings.pendingBallots === 1 ? 'ballot is' : 'ballots are'} waiting for the next batch.
                </p>
            )}
            <div className="sa-position-grid">
                {standings.positions.map((position) => <PositionStandingCard key={position.id} position={position} />)}
            </div>
        </>
    );
}

function StandingsMessage({ title, text }: { title: string; text: string }) {
    return (
        <div className="sa-card sa-standings-empty" role="status">
            <Vote aria-hidden="true" />
            <strong>{title}</strong>
            <span>{text}</span>
        </div>
    );
}
