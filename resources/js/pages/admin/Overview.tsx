import { Link, usePoll } from '@inertiajs/react';
import { BarChart3, LockKeyhole, Upload, Users, Vote, UserCheck, Clock3 } from 'lucide-react';
import { useEffect, useState } from 'react';
import AdminLayout from '../../layouts/AdminLayout';
import { appPath } from '../../utils/appPath';

type Props = {
    admin: { name: string; role: string };
    memberCount: number;
    participation: { eligible: number; voted: number; turnout: number };
    serverNow: string;
    election: { title: string; lifecycle: string; status: string; opensAt: string | null; closesAt: string | null } | null;
};

export default function Overview({ admin, memberCount, participation, serverNow, election }: Props) {
    usePoll(2_000, { only: ['participation'] });
    const [clockNow, setClockNow] = useState(() => Date.parse(serverNow));

    useEffect(() => {
        const serverTimestamp = Date.parse(serverNow);
        const clientTimestamp = Date.now();
        const initialTime = Number.isFinite(serverTimestamp) ? serverTimestamp : clientTimestamp;
        const updateClock = () => setClockNow(initialTime + Date.now() - clientTimestamp);

        updateClock();
        const interval = window.setInterval(updateClock, 1000);

        return () => window.clearInterval(interval);
    }, [serverNow]);

    const formatDate = (value: string | null) => value ? new Date(value).toLocaleString('en-NG', { timeZone: 'Africa/Lagos', dateStyle: 'medium', timeStyle: 'short' }) : 'Not scheduled';
    const updatedAt = new Date(clockNow);
    const updatedTime = Number.isFinite(updatedAt.getTime())
        ? new Intl.DateTimeFormat('en-NG', {
            timeZone: 'Africa/Lagos',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        }).format(updatedAt)
        : '—';
    const lifecycle = election?.status === 'scheduled'
        ? 'Poll scheduled'
        : election?.status === 'open'
            ? 'Poll in progress'
            : election?.status === 'closed'
                ? 'Poll closed'
                : election?.status === 'suspended'
                    ? 'Poll suspended'
                    : 'Pre-poll setup';

    return (
        <AdminLayout section="overview">
            <div className="admin-page-heading">
                <h2>Overview</h2>
                <p>Monitor participation and manage the election.</p>
            </div>
            <div className="admin-status-row">
                <span className="admin-poll-status"><i />{lifecycle}</span>
            </div>

            <div className="admin-metrics">
                <Metric icon={<Users />} label="Members enrolled" value={memberCount} />
                <Metric icon={<UserCheck />} label="Eligible voters" value={participation.eligible} />
                <Metric icon={<Vote />} label="Ballots cast" value={participation.voted} />
                <Metric icon={<BarChart3 />} label="Turnout" value={`${participation.turnout}%`} detail="of eligible voters" />
            </div>

            <div className="admin-overview-grid">
                <section className="admin-card participation-card">
                    <div className="admin-participation-heading">
                        <h3>Voter participation</h3>
                        <time dateTime={Number.isFinite(clockNow) ? updatedAt.toISOString() : serverNow}>Updated {updatedTime} WAT</time>
                    </div>
                    <p>{participation.voted} of {participation.eligible} eligible members have voted.</p>
                    <div
                        className="admin-progress"
                        role="progressbar"
                        aria-label="Voter turnout"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={participation.turnout}
                    >
                        <span style={{ width: `${participation.turnout}%` }} />
                    </div>
                    <div className="admin-participation-values">
                        <div><strong>{participation.voted}</strong><span>Voted</span></div>
                        <div><strong>{Math.max(0, participation.eligible - participation.voted)}</strong><span>Not yet voted</span></div>
                    </div>
                    <div className="admin-info"><LockKeyhole /> Candidate totals stay hidden until the poll closes.</div>
                </section>

                <section className="admin-card schedule-card">
                    <h3>Poll schedule</h3>
                    <div><Clock3 /><span>Opens</span><strong>{formatDate(election?.opensAt || null)}</strong></div>
                    <div><Clock3 /><span>Closes</span><strong>{formatDate(election?.closesAt || null)}</strong></div>
                    {admin?.role === 'super_admin' && (
                        <Link href={appPath('/admin/election-settings')} className="admin-text-link">Manage schedule</Link>
                    )}
                </section>

                <section className="admin-card activity-card">
                    <div className="admin-card-heading"><h3>Recent activity</h3><Link href={appPath('/admin/settings-audit')}>View audit log</Link></div>
                    <p className="admin-activity-empty">No administrator activity has been recorded yet.</p>
                </section>

                <section className="admin-card quick-card">
                    <h3>Quick actions</h3>
                    <Link className="admin-primary-action" href={appPath('/admin/members')}><Upload /> Upload members</Link>
                    <Link className="admin-secondary-action" href={appPath('/admin/candidates')}><Users /> Manage candidates</Link>
                    <Link className="admin-secondary-action" href={appPath('/admin/participation')}><BarChart3 /> View participation</Link>
                </section>
            </div>
        </AdminLayout>
    );
}

function Metric({ icon, label, value, detail }: { icon: React.ReactNode; label: string; value: string | number; detail?: string }) {
    return (
        <section className="admin-metric">
            <span className="admin-metric-icon">{icon}</span>
            <div><span>{label}</span><strong>{value}</strong>{detail && <small>{detail}</small>}</div>
        </section>
    );
}

