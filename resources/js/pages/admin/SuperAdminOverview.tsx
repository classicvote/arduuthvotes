import { Link } from '@inertiajs/react';
import { ChartPie, LogIn, ShieldX, UserRound, Users, Vote, WifiOff } from 'lucide-react';
import ElectionMetricCard from '../../components/admin/overview/ElectionMetricCard';
import ElectionStatusBadge from '../../components/admin/overview/ElectionStatusBadge';
import { formatClockTime, formatCount, timezoneLabel } from '../../components/admin/overview/formatting';
import LiveStandings from '../../components/admin/overview/LiveStandings';
import PollSchedule from '../../components/admin/overview/PollSchedule';
import { useLiveStandings, useServerClock } from '../../components/admin/overview/useLiveStandings';
import VoterParticipation from '../../components/admin/overview/VoterParticipation';
import AdminLayout from '../../layouts/AdminLayout';
import { appPath } from '../../utils/appPath';

type Props = {
    admin: { name: string; role: string };
    electionHeading: string | null;
    refreshIntervalSeconds: number;
};

export default function SuperAdminOverview({ electionHeading, refreshIntervalSeconds }: Props) {
    const { snapshot, connection, serverOffsetMilliseconds, refreshNow } = useLiveStandings(
        appPath('/admin/super-admin/live-standings'),
        refreshIntervalSeconds,
    );
    const serverNow = useServerClock(serverOffsetMilliseconds);
    const election = snapshot?.election ?? null;
    const timezone = election?.timezone ?? 'Africa/Lagos';
    const heading = election?.heading ?? electionHeading ?? 'Election administration';
    const metrics = snapshot?.metrics ?? null;

    return (
        <AdminLayout section="overview" electionHeading={heading}>
            <div className="sa-overview">
                <p className="sa-mobile-election-title" aria-hidden="true">{heading}</p>

                <header className="sa-heading">
                    <div>
                        <h2>Super Admin overview</h2>
                        <p>Live turnout and provisional standings.</p>
                    </div>
                    <div className="sa-heading-status">
                        <ElectionStatusBadge status={snapshot ? (election?.status ?? 'draft') : null} />
                        <span className="sa-updated">
                            {snapshot
                                ? <>Updated <time dateTime={snapshot.serverNow}>{formatClockTime(snapshot.serverNow, timezone)}</time> {timezoneLabel(timezone)}</>
                                : 'Loading latest figures…'}
                        </span>
                    </div>
                </header>

                <ConnectionNotice connection={connection} onRetry={refreshNow} />

                {snapshot && election === null && (
                    <div className="sa-alert is-info" role="status">
                        <Vote aria-hidden="true" />
                        <div>
                            <strong>No election configured</strong>
                            <span>Set up the election to start monitoring turnout. <Link href={appPath('/admin/election-settings')}>Open election settings</Link></span>
                        </div>
                    </div>
                )}

                {connection !== 'forbidden' && (
                    <>
                        <div className="sa-metrics">
                            <ElectionMetricCard icon={<Users />} label="Members enrolled" value={metrics ? formatCount(metrics.membersEnrolled) : null} />
                            <ElectionMetricCard icon={<UserRound />} label="Eligible voters" value={metrics ? formatCount(metrics.eligibleVoters) : null} />
                            <ElectionMetricCard icon={<Vote />} label="Ballots cast" value={metrics ? formatCount(metrics.ballotsCast) : null} />
                            <ElectionMetricCard icon={<ChartPie />} label="Turnout" value={metrics?.turnoutLabel ?? null} detail="of eligible voters" />
                        </div>

                        <LiveStandings
                            standings={snapshot?.standings ?? null}
                            election={election}
                            ballotsCast={metrics?.ballotsCast ?? 0}
                            refreshIntervalSeconds={snapshot?.refreshIntervalSeconds ?? refreshIntervalSeconds}
                            connection={connection}
                        />

                        <div className="sa-bottom-grid">
                            <VoterParticipation participation={snapshot?.participation ?? null} />
                            <PollSchedule election={election} loading={snapshot === null} serverNowMilliseconds={serverNow} />
                        </div>
                    </>
                )}
            </div>
        </AdminLayout>
    );
}

function ConnectionNotice({ connection, onRetry }: { connection: ReturnType<typeof useLiveStandings>['connection']; onRetry: () => void }) {
    if (connection === 'reconnecting') {
        return (
            <div className="sa-connection" role="status">
                <WifiOff aria-hidden="true" />
                <span>Live updates are interrupted. Showing the last successful update while we reconnect.</span>
                <button type="button" onClick={onRetry}>Retry now</button>
            </div>
        );
    }

    if (connection === 'expired') {
        return (
            <div className="sa-alert is-warning" role="alert">
                <LogIn aria-hidden="true" />
                <div>
                    <strong>Your session has ended</strong>
                    <span>Live updates have stopped. <a href={appPath('/admin/login')}>Sign in again</a> to continue monitoring.</span>
                </div>
            </div>
        );
    }

    if (connection === 'forbidden') {
        return (
            <div className="sa-alert is-danger" role="alert">
                <ShieldX aria-hidden="true" />
                <div>
                    <strong>Access to live standings was removed</strong>
                    <span>Your account no longer has super admin access. Live figures have been cleared.</span>
                </div>
            </div>
        );
    }

    return null;
}
