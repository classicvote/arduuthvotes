import {
    Activity, BriefcaseBusiness, Building2, CalendarDays, Check, ChevronLeft, ChevronRight, Clock3,
    Download, Eye, FileSpreadsheet, FileText, Hourglass, ImagePlus, Info, LockKeyhole, Mail, Pencil,
    Plus, RefreshCw, Search, ShieldCheck, Trash2, Trophy, Upload, UserRound, UserRoundCheck, UserRoundX, Users, X,
} from 'lucide-react';
import { Link, router, useForm, usePoll } from '@inertiajs/react';
import { Fragment, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import AdminLayout from '../../layouts/AdminLayout';
import CandidatePortrait from '../../components/election/CandidatePortrait';
import { appPath } from '../../utils/appPath';
import { optimizeImage } from '../../utils/optimizeImage';
import ResultsBoard from '../../components/election/results/ResultsBoard';
import type { ElectionResultsSummary } from '../../components/election/results/types';

type ParticipationRow = {
    id: number;
    name: string;
    email: string;
    specialty: string | null;
    votingStatus: 'voted' | 'not_voted';
};

type PaginatedParticipation = {
    data: ParticipationRow[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type ParticipationMetrics = {
    eligible: number;
    voted: number;
    notVoted: number;
    turnout: number;
};

type ParticipationFilters = {
    q: string;
    voting: string;
    perPage: number;
};

type ElectionInfo = {
    title?: string;
    lifecycle?: string;
    status?: string;
    opensAt?: string | null;
    closesAt?: string | null;
    timezone?: string;
    suspended?: boolean;
    showCountdown?: boolean;
    publishedAt?: string | null;
} | null;

type ElectionSettingsData = {
    configured: boolean;
    title: string;
    timezone: string;
    openDate: string;
    openTime: string;
    closeDate: string;
    closeTime: string;
    status: 'draft' | 'scheduled' | 'open' | 'closed' | 'suspended';
    showCountdown: boolean;
    eligibleVoters: number;
    positions: number;
    approvedCandidates: number;
    pendingCandidates: number;
    canEdit: boolean;
    canReset: boolean;
    submittedBallots: number;
    serverNow: string;
    emailVerificationConfigured: boolean;
    passwordChangeRequired: boolean;
    approvalRule: string | null;
    approvalRuleOptions: { value: string; label: string; description: string }[];
    approvalPositions: string[];
    approvalRuleLocked: boolean;
    readinessIssues: string[];
};

type SettingsAuditData = {
    associationName: string;
    supportEmail: string;
    defaultRowsPerPage: number;
    refreshIntervalSeconds: number;
    refreshIntervalOptions: number[];
    canEditRefreshInterval: boolean;
    sessionLifetimeMinutes: number;
    mfaRequired: boolean;
    auditLoggingConfigured: boolean;
};

type AuditEventData = {
    id: string;
    timestamp: string;
    actorType: 'Admin' | 'User';
    actor: string;
    action: string;
    record: string;
    outcome: string;
    details: string;
};

type CandidateData = {
    id: string;
    name: string;
    specialty: string | null;
    photoUrl: string | null;
    positionId: string;
    positionName: string;
    positionOrder: number;
    displayOrder: number;
    verified: boolean;
};

type CandidatePositionOption = {
    id: string;
    name: string;
};

type CandidatePreviewPosition = {
    id: string;
    name: string;
    included?: boolean;
    method?: 'candidate_selection' | 'approval_vote' | 'unresolved';
    candidates: Pick<CandidateData, 'id' | 'name' | 'specialty' | 'photoUrl'>[];
};

type CandidateMetrics = {
    total: number;
    approved: number;
    pending: number;
};

type AdminAccessRecord = {
    id: number;
    name: string;
    username?: string | null;
    email: string;
    role: string;
    status: string;
    two_factor_confirmed_at?: string | null;
};

type AdminRole = 'election_admin' | 'support_admin';

type AdminPermissionKey =
    | 'members'
    | 'support'
    | 'recovery'
    | 'results'
    | 'candidates'
    | 'settings'
    | 'administrators';

type Props = {
    section: string;
    title: string;
    rows: unknown[];
    admin?: { role?: string } | null;
    election?: ElectionInfo;
    participants?: PaginatedParticipation | null;
    metrics?: ParticipationMetrics;
    filters?: ParticipationFilters;
    serverNow?: string;
    electionSettings?: ElectionSettingsData;
    candidates?: CandidateData[];
    candidatePositions?: CandidatePositionOption[];
    ballotPreview?: CandidatePreviewPosition[];
    candidateMetrics?: CandidateMetrics;
    canManageCandidates?: boolean;
    candidateDetailsLocked?: boolean;
    presidentialSetupWarning?: string | null;
    resultsData?: ElectionResultsSummary | null;
    resultsReady?: boolean;
    reportsAvailable?: boolean;
    positionsManagement?: PositionsManagement;
    settingsAudit?: SettingsAuditData | null;
    auditEvents?: AuditEventData[];
    refreshIntervalSeconds?: number;
};

type PositionRow = {
    id: string;
    name: string;
    display_order: number;
    candidates_count: number;
    approved_candidates_count: number;
    included: boolean;
    voting_scope?: string;
};

type PositionsManagement = {
    canManage: boolean;
    locked: boolean;
};

export default function Section({
    section,
    title,
    rows,
    admin,
    election,
    participants,
    metrics,
    filters,
    serverNow,
    electionSettings,
    candidates,
    candidatePositions,
    ballotPreview,
    candidateMetrics,
    canManageCandidates,
    candidateDetailsLocked,
    presidentialSetupWarning,
    resultsData,
    resultsReady,
    reportsAvailable,
    positionsManagement,
    settingsAudit,
    auditEvents = [],
    refreshIntervalSeconds,
}: Props) {
    if (section === 'participation') {
        return (
            <ParticipationSection
                section={section}
                participants={participants ?? null}
                metrics={metrics}
                filters={filters}
                election={election}
                serverNow={serverNow}
                refreshIntervalSeconds={refreshIntervalSeconds ?? 10}
            />
        );
    }

    if (section === 'positions') {
        return (
            <PositionsSection
                section={section}
                rows={rows}
                election={election}
                admin={admin}
                management={positionsManagement ?? { canManage: false, locked: true }}
            />
        );
    }

    if (section === 'election-settings' && electionSettings) {
        return <ElectionSettingsSection section={section} settings={electionSettings} />;
    }

    if (section === 'results') {
        return (
            <AdminResultsSection
                section={section}
                election={election}
                resultsData={resultsData ?? null}
                resultsReady={Boolean(resultsReady)}
                reportsAvailable={Boolean(reportsAvailable)}
            />
        );
    }

    if (section === 'admin-access') {
        return (
            <AdminAccessSection
                section={section}
                rows={rows}
                canManageAdmins={admin?.role === 'super_admin'}
            />
        );
    }

    if (section === 'settings-audit' && settingsAudit) {
        return (
            <SettingsAuditSection
                section={section}
                title={title}
                settings={settingsAudit}
                auditEvents={auditEvents}
                isSuperAdmin={admin?.role === 'super_admin'}
            />
        );
    }

    if (section === 'candidates') {
        return (
            <CandidatesSection
                section={section}
                candidates={candidates ?? []}
                positions={candidatePositions ?? []}
                ballotPreview={ballotPreview ?? []}
                metrics={candidateMetrics ?? { total: 0, approved: 0, pending: 0 }}
                canManage={Boolean(canManageCandidates)}
                detailsLocked={Boolean(candidateDetailsLocked)}
                presidentialSetupWarning={presidentialSetupWarning}
            />
        );
    }

    const canMutate = title === 'Members' || title === 'Positions' || title === 'Candidates';

    return (
        <AdminLayout section={section}>
            <div className="admin-section-heading">
                <div><h2>{title}</h2><p>{sectionDescription(section)}</p></div>
                {canMutate && <button className="admin-primary-action compact" type="button"><Plus /> Add / import</button>}
            </div>

            {section === 'election-settings' || section === 'settings-audit' ? (
                <div className="admin-card admin-form-card">
                    <h3>{title}</h3>
                    <p className="admin-muted">Server-backed controls for this area are available from the administration API. This view reflects the authoritative local state.</p>
                </div>
            ) : (
                <section className="admin-card admin-table-card">
                    <div className="admin-table-toolbar">
                        <label><Search /><span className="sr-only">Search</span><input type="search" placeholder={`Search ${title.toLowerCase()}`} /></label>
                        {section === 'members' && <button type="button" className="admin-secondary-action compact"><Upload /> Import XLSX / CSV</button>}
                    </div>
                    <div className="admin-empty">
                        {Array.isArray(rows) && rows.length > 0 ? (
                            <DataList rows={rows} />
                        ) : (
                            <><strong>No records yet</strong><span>There is no data to display for this section.</span></>
                        )}
                    </div>
                </section>
            )}
        </AdminLayout>
    );
}

function CandidatesSection({
    section,
    candidates,
    positions,
    ballotPreview,
    metrics,
    canManage,
    detailsLocked,
    presidentialSetupWarning,
}: {
    section: string;
    candidates: CandidateData[];
    positions: CandidatePositionOption[];
    ballotPreview: CandidatePreviewPosition[];
    metrics: CandidateMetrics;
    canManage: boolean;
    detailsLocked: boolean;
    presidentialSetupWarning?: string | null;
}) {
    const [search, setSearch] = useState('');
    const [positionFilter, setPositionFilter] = useState('all');
    const [statusFilter, setStatusFilter] = useState<'all' | 'approved' | 'pending'>('all');
    const [mobileSort, setMobileSort] = useState<'pending' | 'position' | 'name'>('pending');
    const [mobilePage, setMobilePage] = useState(1);
    const [editorCandidate, setEditorCandidate] = useState<CandidateData | null | undefined>(undefined);
    const [detailsCandidate, setDetailsCandidate] = useState<CandidateData | null>(null);
    const [previewOpen, setPreviewOpen] = useState(false);
    const [notice, setNotice] = useState('');
    const [candidateError, setCandidateError] = useState('');
    const [candidateToDelete, setCandidateToDelete] = useState<CandidateData | null>(null);
    const [deleteCandidateError, setDeleteCandidateError] = useState('');
    const [deleteProcessing, setDeleteProcessing] = useState(false);
    const [selectedCandidateIds, setSelectedCandidateIds] = useState<string[]>([]);
    const [bulkApprovalError, setBulkApprovalError] = useState('');
    const canEdit = canManage && !detailsLocked;
    const selectedCandidates = candidates.filter((candidate) => selectedCandidateIds.includes(candidate.id));
    const selectedPendingCandidates = selectedCandidates.filter((candidate) => !candidate.verified);
    const selectedApprovedCandidates = selectedCandidates.filter((candidate) => candidate.verified);
    const allCandidatesSelected = candidates.length > 0 && selectedCandidates.length === candidates.length;
    const filteredCandidates = candidates.filter((candidate) => {
        const searchText = search.trim().toLocaleLowerCase();
        const matchesSearch = searchText === ''
            || candidate.name.toLocaleLowerCase().includes(searchText)
            || (candidate.specialty ?? '').toLocaleLowerCase().includes(searchText);
        const matchesPosition = positionFilter === 'all' || candidate.positionId === positionFilter;
        const matchesStatus = statusFilter === 'all'
            || (statusFilter === 'approved' && candidate.verified)
            || (statusFilter === 'pending' && !candidate.verified);

        return matchesSearch && matchesPosition && matchesStatus;
    });
    const desktopCandidates = [...filteredCandidates].sort((left, right) =>
        Number(right.verified) - Number(left.verified)
        || left.positionOrder - right.positionOrder
        || left.displayOrder - right.displayOrder,
    );
    const mobileCandidates = [...filteredCandidates].sort((left, right) => {
        if (mobileSort === 'name') {
            return left.name.localeCompare(right.name);
        }

        if (mobileSort === 'position') {
            return left.positionOrder - right.positionOrder
                || left.displayOrder - right.displayOrder;
        }

        return Number(left.verified) - Number(right.verified)
            || left.positionOrder - right.positionOrder
            || left.displayOrder - right.displayOrder;
    });
    const mobilePageCount = Math.max(1, Math.ceil(mobileCandidates.length / 4));
    const mobileRows = mobileCandidates.slice((mobilePage - 1) * 4, mobilePage * 4);
    const mobileFrom = mobileCandidates.length > 0 ? (mobilePage - 1) * 4 + 1 : 0;
    const mobileTo = Math.min(mobilePage * 4, mobileCandidates.length);

    useEffect(() => {
        setMobilePage(1);
    }, [search, positionFilter, statusFilter, mobileSort]);

    const setCandidateApproval = (candidate: CandidateData, isApproved: boolean) => {
        setCandidateError('');
        router.patch(appPath(`/admin/candidates/${candidate.id}/${isApproved ? 'approve' : 'unapprove'}`), {}, {
            preserveScroll: true,
            onSuccess: () => {
                setDetailsCandidate(null);
                setSelectedCandidateIds((selected) => selected.filter((id) => id !== candidate.id));
                setNotice(isApproved
                    ? `${candidate.name} approved for the ballot.`
                    : `${candidate.name} removed from the ballot.`);
            },
            onError: (errors) => {
                if (errors.candidate) {
                    setCandidateError(errors.candidate);
                }
            },
        });
    };

    const toggleCandidateSelection = (candidateId: string, selected: boolean) => {
        setSelectedCandidateIds((current) => selected
            ? [...new Set([...current, candidateId])]
            : current.filter((id) => id !== candidateId));
        setBulkApprovalError('');
    };

    const setSelectedCandidateApproval = (isApproved: boolean) => {
        const candidateIds = selectedCandidates.map((candidate) => candidate.id);
        if (candidateIds.length === 0) {
            return;
        }

        setBulkApprovalError('');
        router.post(appPath(`/admin/candidates/${isApproved ? 'approve' : 'unapprove'}-selected`), { candidate_ids: candidateIds }, {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedCandidateIds([]);
                setNotice(isApproved
                    ? `${candidateIds.length} candidate(s) approved for the ballot.`
                    : `${candidateIds.length} candidate(s) removed from the ballot.`);
            },
            onError: (errors) => {
                const message = errors.candidate_ids || errors['candidate_ids.0'];
                if (message) {
                    setBulkApprovalError(message);
                }
            },
        });
    };

    const deleteCandidate = () => {
        if (!candidateToDelete) {
            return;
        }

        setDeleteCandidateError('');
        setDeleteProcessing(true);
        router.delete(appPath(`/admin/candidates/${candidateToDelete.id}`), {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedCandidateIds((selected) => selected.filter((id) => id !== candidateToDelete.id));
                setNotice(`${candidateToDelete.name} deleted.`);
                setCandidateToDelete(null);
            },
            onError: (errors) => {
                if (errors.candidate) {
                    setDeleteCandidateError(errors.candidate);
                }
            },
            onFinish: () => setDeleteProcessing(false),
        });
    };

    const closeEditor = () => {
        setEditorCandidate(undefined);
        setCandidateError('');
    };

    const handleCandidateSaved = (message: string) => {
        closeEditor();
        setNotice(message);
    };

    return (
        <AdminLayout section={section}>
            <div className="candidates-election-title">
                <h1>Election 2026</h1>
                <span aria-hidden="true" />
            </div>
            <div className="candidates-heading">
                <div>
                    <div className="candidates-title-row">
                        <h2>Candidates</h2>
                        <span className="candidates-setup-badge">Setup</span>
                    </div>
                    <p>Manage profiles, assign positions and approve candidates.</p>
                </div>
                <div className="candidates-header-actions">
                    <button
                        className="candidates-add-button"
                        type="button"
                        onClick={() => {
                            setCandidateError('');
                            setEditorCandidate(null);
                        }}
                        disabled={!canEdit || positions.length === 0}
                    >
                        <Plus aria-hidden="true" />
                        Add candidate
                    </button>
                    <button
                        className="candidates-preview-button"
                        type="button"
                        onClick={() => setPreviewOpen(true)}
                    >
                        <Eye aria-hidden="true" />
                        Preview ballot
                    </button>
                </div>
            </div>

            {notice && <p className="candidates-message is-success" role="status">{notice}</p>}
            {presidentialSetupWarning && (
                <p className="candidates-message is-error" role="alert" style={{ marginBottom: 12 }}>
                    <Info aria-hidden="true" />
                    <span>{presidentialSetupWarning}</span>
                </p>
            )}
            {detailsLocked && (
                <p className="candidates-lock-message" role="note">
                    <LockKeyhole aria-hidden="true" />
                        <span>Candidate changes lock once voting opens or a ballot is submitted. Profiles and approvals are currently read-only.</span>
                </p>
            )}
            {!canManage && (
                <p className="candidates-message" role="status">
                    You have read-only access to candidate profiles.
                </p>
            )}
            {positions.length === 0 && (
                <p className="candidates-message" role="status">
                    Create election positions before adding candidates.
                </p>
            )}

            <div className="candidates-metrics">
                <CandidateMetric icon={<Users />} label="Total candidates" value={metrics.total} />
                <CandidateMetric icon={<ShieldCheck />} label="Approved" value={metrics.approved} />
                <CandidateMetric icon={<Hourglass />} label="Pending review" value={metrics.pending} isPending />
            </div>

            <section className="admin-card candidates-register" aria-labelledby="candidates-register-title">
                <div className="candidates-register-heading">
                    <div>
                        <h3 id="candidates-register-title">Candidate register</h3>
                        <p><Info aria-hidden="true" /> Only approved candidates appear on the ballot.</p>
                    </div>
                </div>

                <div className="candidates-filters">
                    <label className="candidates-search">
                        <Search aria-hidden="true" />
                        <span className="sr-only">Search candidates</span>
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.currentTarget.value)}
                            placeholder="Search name or specialty"
                        />
                    </label>
                    <label className="candidates-filter">
                        <span className="sr-only">Filter by position</span>
                        <select value={positionFilter} onChange={(event) => setPositionFilter(event.currentTarget.value)}>
                            <option value="all">All positions</option>
                            {positions.map((position) => (
                                <option key={position.id} value={position.id}>{position.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="candidates-filter">
                        <span className="sr-only">Filter by review status</span>
                        <select
                            value={statusFilter}
                            onChange={(event) => setStatusFilter(event.currentTarget.value as 'all' | 'approved' | 'pending')}
                        >
                            <option value="all">All statuses</option>
                            <option value="approved">Approved</option>
                            <option value="pending">Pending review</option>
                        </select>
                    </label>
                </div>

                <div className="candidates-bulk-toolbar">
                    <label className="candidates-select-all">
                        <input
                            type="checkbox"
                            checked={allCandidatesSelected}
                            onChange={(event) => {
                                setSelectedCandidateIds(event.currentTarget.checked
                                    ? candidates.map((candidate) => candidate.id)
                                    : []);
                                setBulkApprovalError('');
                            }}
                            disabled={!canEdit || candidates.length === 0}
                        />
                        <span>Select all {candidates.length} candidates</span>
                    </label>
                    <div className="candidates-bulk-actions">
                        <span>{selectedCandidates.length} selected</span>
                        <button
                            className="candidates-approve-button"
                            type="button"
                            onClick={() => setSelectedCandidateApproval(true)}
                            disabled={!canEdit || selectedPendingCandidates.length === 0}
                        >
                            <Check aria-hidden="true" /> Approve selected
                        </button>
                        <button
                            className="candidates-unapprove-button"
                            type="button"
                            onClick={() => setSelectedCandidateApproval(false)}
                            disabled={!canEdit || selectedApprovedCandidates.length === 0}
                        >
                            Unapprove selected
                        </button>
                    </div>
                </div>
                {bulkApprovalError && <p className="candidates-message is-error" role="alert">{bulkApprovalError}</p>}

                <div className="candidates-desktop-table">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col"><span className="sr-only">Select</span></th>
                                <th scope="col">Candidate</th>
                                <th scope="col">Specialty</th>
                                <th scope="col">Position</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {desktopCandidates.map((candidate) => (
                                <tr className={!candidate.verified ? 'is-pending' : ''} key={candidate.id}>
                                    <td className="candidate-select-cell">
                                        <input
                                            type="checkbox"
                                            aria-label={`Select ${candidate.name} for approval status update`}
                                            checked={selectedCandidateIds.includes(candidate.id)}
                                            onChange={(event) => toggleCandidateSelection(candidate.id, event.currentTarget.checked)}
                                            disabled={!canEdit}
                                        />
                                    </td>
                                    <td>
                                        <div className="candidates-table-identity">
                                            <CandidatePortrait
                                                name={candidate.name}
                                                photoUrl={candidate.photoUrl}
                                                className="candidates-table-portrait"
                                            />
                                            <strong>{candidate.name}</strong>
                                        </div>
                                    </td>
                                    <td>{candidate.specialty || 'Not specified'}</td>
                                    <td>{candidate.positionName}</td>
                                    <td><CandidateStatus verified={candidate.verified} /></td>
                                    <td>
                                        <div className="candidates-table-actions">
                                            {candidate.verified ? (
                                                <>
                                                    <button type="button" onClick={() => setDetailsCandidate(candidate)}>View</button>
                                                    <span aria-hidden="true">·</span>
                                                    <button
                                                        type="button"
                                                        onClick={() => setEditorCandidate(candidate)}
                                                        disabled={!canEdit}
                                                    >
                                                        Edit
                                                    </button>
                                                    <button
                                                        className="candidates-unapprove-button"
                                                        type="button"
                                                        onClick={() => setCandidateApproval(candidate, false)}
                                                        disabled={!canEdit}
                                                    >
                                                        Unapprove
                                                    </button>
                                                </>
                                            ) : (
                                                <>
                                                    <button
                                                        className="candidates-review-button"
                                                        type="button"
                                                        onClick={() => setDetailsCandidate(candidate)}
                                                    >
                                                        Review
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setCandidateError('');
                                                            setEditorCandidate(candidate);
                                                        }}
                                                        disabled={!canEdit}
                                                    >
                                                        Edit
                                                    </button>
                                                    <button
                                                        className="candidates-approve-button"
                                                        type="button"
                                                        onClick={() => setCandidateApproval(candidate, true)}
                                                        disabled={!canEdit}
                                                    >
                                                        Approve
                                                    </button>
                                                </>
                                            )}
                                            <button
                                                className="candidates-delete-button"
                                                type="button"
                                                onClick={() => {
                                                    setDeleteCandidateError('');
                                                    setCandidateToDelete(candidate);
                                                }}
                                                disabled={!canEdit}
                                            >
                                                <Trash2 aria-hidden="true" /> Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {desktopCandidates.length === 0 && <CandidatesEmpty hasCandidates={candidates.length > 0} />}
                </div>

                <div className="candidates-mobile-toolbar">
                    <strong>{filteredCandidates.length.toLocaleString()} {filteredCandidates.length === 1 ? 'candidate' : 'candidates'}</strong>
                    <label>
                        <span className="sr-only">Sort candidates</span>
                        <select value={mobileSort} onChange={(event) => setMobileSort(event.currentTarget.value as 'pending' | 'position' | 'name')}>
                            <option value="pending">Pending first</option>
                            <option value="position">Position order</option>
                            <option value="name">Name A–Z</option>
                        </select>
                    </label>
                </div>
                <div className="candidates-mobile-list">
                    {mobileRows.map((candidate) => (
                        <article className={`candidates-mobile-card ${!candidate.verified ? 'is-pending' : ''}`} key={candidate.id}>
                            <CandidatePortrait
                                name={candidate.name}
                                photoUrl={candidate.photoUrl}
                                className="candidates-mobile-portrait"
                            />
                            <div className="candidates-mobile-copy">
                                <label className="candidates-mobile-select">
                                    <input
                                        type="checkbox"
                                        aria-label={`Select ${candidate.name} for approval status update`}
                                        checked={selectedCandidateIds.includes(candidate.id)}
                                        onChange={(event) => toggleCandidateSelection(candidate.id, event.currentTarget.checked)}
                                        disabled={!canEdit}
                                    />
                                    <span>Select for status update</span>
                                </label>
                                <h4>{candidate.name}</h4>
                                <p>{candidate.specialty || 'Specialty not specified'}</p>
                                <p><strong>Position:</strong> {candidate.positionName}</p>
                                <div className="candidates-mobile-status"><strong>Status:</strong><CandidateStatus verified={candidate.verified} /></div>
                                {candidate.verified ? (
                                    <div className="candidates-mobile-actions">
                                        <button type="button" onClick={() => setDetailsCandidate(candidate)}>View profile</button>
                                        <span aria-hidden="true">·</span>
                                        <button type="button" onClick={() => setEditorCandidate(candidate)} disabled={!canEdit}>Edit</button>
                                        <button
                                            className="candidates-unapprove-button"
                                            type="button"
                                            onClick={() => setCandidateApproval(candidate, false)}
                                            disabled={!canEdit}
                                        >
                                            Unapprove
                                        </button>
                                        <button
                                            className="candidates-delete-button"
                                            type="button"
                                            onClick={() => {
                                                setDeleteCandidateError('');
                                                setCandidateToDelete(candidate);
                                            }}
                                            disabled={!canEdit}
                                        >
                                            <Trash2 aria-hidden="true" /> Delete
                                        </button>
                                    </div>
                                ) : (
                                    <div className="candidates-mobile-actions">
                                        <button
                                            className="candidates-review-button"
                                            type="button"
                                            onClick={() => setDetailsCandidate(candidate)}
                                        >
                                            Review
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setCandidateError('');
                                                setEditorCandidate(candidate);
                                            }}
                                            disabled={!canEdit}
                                        >
                                            Edit
                                        </button>
                                        <button
                                            className="candidates-approve-button"
                                            type="button"
                                            onClick={() => setCandidateApproval(candidate, true)}
                                            disabled={!canEdit}
                                        >
                                            Approve
                                        </button>
                                        <button
                                            className="candidates-delete-button"
                                            type="button"
                                            onClick={() => {
                                                setDeleteCandidateError('');
                                                setCandidateToDelete(candidate);
                                            }}
                                            disabled={!canEdit}
                                        >
                                            <Trash2 aria-hidden="true" /> Delete
                                        </button>
                                    </div>
                                )}
                            </div>
                        </article>
                    ))}
                    {filteredCandidates.length === 0 && <CandidatesEmpty hasCandidates={candidates.length > 0} />}
                </div>
                <div className="candidates-register-footer">
                    <span>
                        Showing {filteredCandidates.length > 0 ? 1 : 0}–{filteredCandidates.length} of {filteredCandidates.length} candidates
                    </span>
                </div>
                <div className="candidates-mobile-pagination">
                    <span>Showing {mobileFrom}–{mobileTo} of {filteredCandidates.length} candidates</span>
                    <div>
                        <button
                            className="candidates-page-button"
                            type="button"
                            aria-label="Previous candidates page"
                            onClick={() => setMobilePage((page) => Math.max(1, page - 1))}
                            disabled={mobilePage <= 1}
                        >
                            <ChevronLeft aria-hidden="true" />
                        </button>
                        <span>Page {mobilePage} of {mobilePageCount}</span>
                        <button
                            className="candidates-page-button"
                            type="button"
                            aria-label="Next candidates page"
                            onClick={() => setMobilePage((page) => Math.min(mobilePageCount, page + 1))}
                            disabled={mobilePage >= mobilePageCount}
                        >
                            <ChevronRight aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </section>

            <div className="candidates-lock-note" role="note">
                <LockKeyhole aria-hidden="true" />
                <span>Candidate details lock when the poll opens.</span>
            </div>

            {editorCandidate !== undefined && (
                <CandidateEditorModal
                    key={editorCandidate?.id ?? 'new-candidate'}
                    candidate={editorCandidate}
                    positions={positions}
                    error={candidateError}
                    onClose={closeEditor}
                    onSaved={handleCandidateSaved}
                    onError={setCandidateError}
                />
            )}
            {detailsCandidate && (
                <CandidateDetailsModal
                    candidate={detailsCandidate}
                    canEdit={canEdit}
                    error={candidateError}
                    onClose={() => {
                        setDetailsCandidate(null);
                        setCandidateError('');
                    }}
                    onEdit={() => {
                        setCandidateError('');
                        setEditorCandidate(detailsCandidate);
                        setDetailsCandidate(null);
                    }}
                    onApprovalChange={(isApproved) => setCandidateApproval(detailsCandidate, isApproved)}
                />
            )}
            {candidateToDelete && (
                <CandidateDeleteModal
                    candidate={candidateToDelete}
                    error={deleteCandidateError}
                    processing={deleteProcessing}
                    onClose={() => {
                        setCandidateToDelete(null);
                        setDeleteCandidateError('');
                    }}
                    onDelete={deleteCandidate}
                />
            )}
            {previewOpen && <BallotPreviewModal positions={ballotPreview} onClose={() => setPreviewOpen(false)} />}
        </AdminLayout>
    );
}

function CandidateMetric({ icon, label, value, isPending = false }: { icon: ReactNode; label: string; value: number; isPending?: boolean }) {
    return (
        <div className={`candidates-metric ${isPending ? 'is-pending' : ''}`}>
            <span className="candidates-metric-icon">{icon}</span>
            <div><span>{label}</span><strong>{value.toLocaleString()}</strong></div>
        </div>
    );
}

function CandidateStatus({ verified }: { verified: boolean }) {
    return (
        <span className={`candidates-status ${verified ? 'is-approved' : 'is-pending'}`}>
            {verified ? 'Approved' : 'Pending review'}
        </span>
    );
}

function CandidatesEmpty({ hasCandidates }: { hasCandidates: boolean }) {
    return (
        <div className="candidates-empty">
            <UserRound aria-hidden="true" />
            <strong>{hasCandidates ? 'No candidates match these filters' : 'No candidates added yet'}</strong>
            <span>{hasCandidates ? 'Try another name, position or status.' : 'Add candidate profiles to begin preparing the ballot.'}</span>
        </div>
    );
}

function CandidateEditorModal({
    candidate,
    positions,
    error,
    onClose,
    onSaved,
    onError,
}: {
    candidate: CandidateData | null;
    positions: CandidatePositionOption[];
    error: string;
    onClose: () => void;
    onSaved: (message: string) => void;
    onError: (message: string) => void;
}) {
    const form = useForm({
        name: candidate?.name ?? '',
        specialty: candidate?.specialty ?? '',
        position_id: candidate?.positionId ?? positions[0]?.id ?? '',
        photo: null as File | null,
    });
    const [photoPreview, setPhotoPreview] = useState<string | null>(candidate?.photoUrl ?? null);
    const [preparingPhoto, setPreparingPhoto] = useState(false);

    const choosePhoto = async (file: File | null) => {
        if (!file) {
            form.setData('photo', null);

            return;
        }

        setPreparingPhoto(true);
        try {
            form.setData('photo', await optimizeImage(file));
        } finally {
            setPreparingPhoto(false);
        }
    };

    useEffect(() => {
        if (!form.data.photo) {
            setPhotoPreview(candidate?.photoUrl ?? null);
            return;
        }

        const objectUrl = URL.createObjectURL(form.data.photo);
        setPhotoPreview(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [form.data.photo, candidate?.photoUrl]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onError('');
        const options = {
            preserveScroll: true,
            onSuccess: () => onSaved(candidate ? 'Candidate profile updated.' : 'Candidate added and submitted for review.'),
            onError: (errors: Record<string, string>) => {
                if (errors.candidate) {
                    onError(errors.candidate);
                }
            },
        };

        if (candidate) {
            form.transform((data) => ({ ...data, _method: 'patch' }));
            form.post(appPath(`/admin/candidates/${candidate.id}`), {
                ...options,
                forceFormData: true,
            });
        } else {
            form.post(appPath('/admin/candidates'), options);
        }
    };

    return (
        <div
            className="candidate-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="candidate-modal candidate-editor-modal" role="dialog" aria-modal="true" aria-labelledby="candidate-editor-title">
                <div className="candidate-modal-heading">
                    <div>
                        <h2 id="candidate-editor-title">{candidate ? 'Edit candidate profile' : 'Add candidate'}</h2>
                        <p>Enter the profile details that will appear in the election records.</p>
                    </div>
                    <button type="button" className="candidate-modal-close" onClick={onClose} aria-label="Close dialog" disabled={form.processing}>
                        <X aria-hidden="true" />
                    </button>
                </div>
                {error && <p className="candidates-message is-error" role="alert">{error}</p>}
                <form className="candidate-editor-form" onSubmit={submit}>
                    <div className="candidate-editor-fields">
                        <label className="candidate-form-field">
                            <span>Full name</span>
                            <input
                                type="text"
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.currentTarget.value)}
                                maxLength={255}
                                required
                                autoFocus
                            />
                            {form.errors.name && <small role="alert">{form.errors.name}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Specialty</span>
                            <input
                                type="text"
                                value={form.data.specialty}
                                onChange={(event) => form.setData('specialty', event.currentTarget.value)}
                                maxLength={255}
                                required
                                placeholder="e.g. Incumbent President, Consultant Physician"
                            />
                            <small style={{ color: 'var(--slate-600)', fontSize: 12, marginTop: 2 }}>
                                For Presidential candidates, include role descriptors like "Incumbent President" or "Current President".
                            </small>
                            {form.errors.specialty && <small role="alert">{form.errors.specialty}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Position</span>
                            <select
                                value={form.data.position_id}
                                onChange={(event) => form.setData('position_id', event.currentTarget.value)}
                                required
                            >
                                {positions.map((position) => (
                                    <option key={position.id} value={position.id}>{position.name}</option>
                                ))}
                            </select>
                            {form.errors.position_id && <small role="alert">{form.errors.position_id}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Profile photo <small>JPG, PNG or WebP · large photos are resized automatically</small></span>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                onChange={(event) => void choosePhoto(event.currentTarget.files?.[0] ?? null)}
                            />
                            {form.errors.photo && <small role="alert">{form.errors.photo}</small>}
                        </label>
                    </div>
                    <div className="candidate-photo-preview">
                        {photoPreview
                            ? <CandidatePortrait name={form.data.name || 'Candidate'} photoUrl={photoPreview} className="candidate-editor-portrait" />
                            : <span className="candidate-photo-placeholder"><ImagePlus aria-hidden="true" /></span>}
                        <span>{preparingPhoto ? 'Preparing photo…' : form.data.photo?.name ?? (candidate?.photoUrl ? 'Current profile photo' : 'Photo preview')}</span>
                    </div>
                    <div className="candidate-modal-actions">
                        <button className="candidate-modal-cancel" type="button" onClick={onClose} disabled={form.processing}>Cancel</button>
                        <button className="candidate-modal-submit" type="submit" disabled={form.processing || preparingPhoto || positions.length === 0}>
                            {form.processing ? 'Saving…' : candidate ? 'Save changes' : 'Add candidate'}
                        </button>
                    </div>
                </form>
            </section>
        </div>
    );
}

function CandidateDetailsModal({
    candidate,
    canEdit,
    error,
    onClose,
    onEdit,
    onApprovalChange,
}: {
    candidate: CandidateData;
    canEdit: boolean;
    error: string;
    onClose: () => void;
    onEdit: () => void;
    onApprovalChange: (isApproved: boolean) => void;
}) {
    return (
        <div className="candidate-modal-backdrop" role="presentation" onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
                onClose();
            }
        }}>
            <section className="candidate-modal candidate-details-modal" role="dialog" aria-modal="true" aria-labelledby="candidate-details-title">
                <div className="candidate-modal-heading">
                    <div><h2 id="candidate-details-title">Candidate profile</h2><p>Review the submitted profile before approving it for the ballot.</p></div>
                    <button type="button" className="candidate-modal-close" onClick={onClose} aria-label="Close dialog"><X aria-hidden="true" /></button>
                </div>
                {error && <p className="candidates-message is-error" role="alert">{error}</p>}
                <div className="candidate-details-content">
                    <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="candidate-details-portrait" />
                    <div className="candidate-details-copy">
                        <h3>{candidate.name}</h3>
                        <p>{candidate.specialty || 'Specialty not specified'}</p>
                        <p><strong>Position:</strong> {candidate.positionName}</p>
                        <div><strong>Status:</strong><CandidateStatus verified={candidate.verified} /></div>
                    </div>
                </div>
                <div className="candidate-modal-actions">
                    <button className="candidate-modal-cancel" type="button" onClick={onClose}>Close</button>
                    {canEdit && <button className="candidate-modal-submit" type="button" onClick={onEdit}><Pencil aria-hidden="true" /> Edit profile</button>}
                    {canEdit && (
                        candidate.verified
                            ? <button className="candidates-unapprove-button" type="button" onClick={() => onApprovalChange(false)}>Unapprove</button>
                            : <button className="candidates-approve-button" type="button" onClick={() => onApprovalChange(true)}><Check aria-hidden="true" /> Approve for ballot</button>
                    )}
                </div>
            </section>
        </div>
    );
}

function CandidateDeleteModal({
    candidate,
    error,
    processing,
    onClose,
    onDelete,
}: {
    candidate: CandidateData;
    error: string;
    processing: boolean;
    onClose: () => void;
    onDelete: () => void;
}) {
    return (
        <div
            className="candidate-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !processing) {
                    onClose();
                }
            }}
        >
            <section className="candidate-modal candidate-delete-modal" role="dialog" aria-modal="true" aria-labelledby="candidate-delete-title">
                <div className="candidate-modal-heading">
                    <div>
                        <h2 id="candidate-delete-title">Delete candidate?</h2>
                        <p>This will permanently remove {candidate.name} from the candidate register and ballot preview.</p>
                    </div>
                    <button type="button" className="candidate-modal-close" onClick={onClose} aria-label="Close dialog" disabled={processing}>
                        <X aria-hidden="true" />
                    </button>
                </div>
                {error && <p className="candidates-message is-error" role="alert">{error}</p>}
                <div className="candidate-details-content">
                    <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="candidate-details-portrait" />
                    <div className="candidate-details-copy">
                        <h3>{candidate.name}</h3>
                        <p>{candidate.positionName}</p>
                    </div>
                </div>
                <div className="candidate-modal-actions">
                    <button className="candidate-modal-cancel" type="button" onClick={onClose} disabled={processing}>Keep candidate</button>
                    <button className="candidate-delete-confirm" type="button" onClick={onDelete} disabled={processing}>
                        <Trash2 aria-hidden="true" /> {processing ? 'Deleting…' : 'Delete candidate'}
                    </button>
                </div>
            </section>
        </div>
    );
}

function BallotPreviewModal({
    positions,
    onClose,
}: {
    positions: CandidatePreviewPosition[];
    onClose: () => void;
}) {
    return (
        <div className="candidate-modal-backdrop" role="presentation" onMouseDown={(event) => {
            if (event.target === event.currentTarget) {
                onClose();
            }
        }}>
            <section className="candidate-modal candidate-preview-modal" role="dialog" aria-modal="true" aria-labelledby="ballot-preview-title">
                <div className="candidate-modal-heading">
                    <div><h2 id="ballot-preview-title">Ballot preview</h2><p>Only approved candidates are shown in this preview.</p></div>
                    <button type="button" className="candidate-modal-close" onClick={onClose} aria-label="Close preview"><X aria-hidden="true" /></button>
                </div>
                <div className="candidate-preview-list">
                    {positions.map((position) => (
                        <section className={`candidate-preview-position ${position.included === false ? 'is-excluded' : ''}`} key={position.id}>
                            <h3>
                                {position.name}
                                <span className="candidate-preview-method">
                                    {position.included === false
                                        ? 'Excluded from ballot'
                                        : position.method === 'approval_vote'
                                            ? 'Yes / No approval'
                                            : position.method === 'candidate_selection'
                                                ? 'Choose one'
                                                : 'Needs an approved candidate'}
                                </span>
                            </h3>
                            {position.candidates.length > 0 ? (
                                <div>
                                    {position.candidates.map((candidate) => (
                                        <article key={candidate.id}>
                                            <CandidatePortrait name={candidate.name} photoUrl={candidate.photoUrl} className="candidate-preview-portrait" />
                                            <span><strong>{candidate.name}</strong><small>{candidate.specialty || 'Specialty not specified'}</small></span>
                                        </article>
                                    ))}
                                </div>
                            ) : (
                                <p className="candidate-preview-empty">No approved candidates for this position yet.</p>
                            )}
                        </section>
                    ))}
                    {positions.length === 0 && (
                        <div className="candidates-empty">
                            <BriefcaseBusiness aria-hidden="true" />
                            <strong>No election positions yet</strong>
                            <span>Add positions before preparing the ballot.</span>
                        </div>
                    )}
                </div>
                <div className="candidate-modal-actions">
                    <button className="candidate-modal-submit" type="button" onClick={onClose}>Close preview</button>
                </div>
            </section>
        </div>
    );
}

function AdminResultsSection({
    section,
    election,
    resultsData,
    resultsReady,
    reportsAvailable,
}: {
    section: string;
    election: ElectionInfo | undefined;
    resultsData: ElectionResultsSummary | null;
    resultsReady: boolean;
    reportsAvailable: boolean;
}) {
    const { start, stop } = usePoll(
        5_000,
        { only: ['resultsReady', 'resultsData', 'reportsAvailable', 'election'] },
        { autoStart: false, keepAlive: true },
    );

    useEffect(() => {
        if (resultsReady) {
            stop();

            return;
        }

        start();

        return stop;
    }, [resultsReady, start, stop]);

    const timezone = election?.timezone || 'Africa/Lagos';
    const closedDate = election?.closesAt
        ? new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(new Date(election.closesAt))
        : 'Election schedule not set';
    const closedTime = election?.closesAt
        ? new Intl.DateTimeFormat('en-GB', {
            timeZone: timezone,
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
            timeZoneName: 'short',
        }).format(new Date(election.closesAt))
        : '';
    const pollStatus = election?.status === 'closed'
        ? 'Poll closed'
        : election?.status === 'suspended'
            ? 'Poll suspended'
            : election?.status === 'scheduled'
                ? 'Poll scheduled'
                : election?.status === 'open'
                    ? 'Poll open'
                    : 'Election not scheduled';
    const integrityFailed = resultsData !== null && !resultsData.integrity.passed;

    return (
        <AdminLayout section={section}>
            <div className="admin-results-page">
                <div className="results-mobile-election-title">
                    <h1>Election 2026</h1>
                    <span aria-hidden="true" />
                </div>
                <div className="results-page-heading">
                    <div>
                        <h2>Results &amp; reports</h2>
                        <p>Final election results and downloadable reports.</p>
                    </div>
                    <div className="results-poll-status">
                        <span className={resultsReady ? 'is-closed' : ''}>
                            {resultsReady ? <Check aria-hidden="true" /> : <Clock3 aria-hidden="true" />}
                            {pollStatus}
                        </span>
                        <time>{closedDate}{closedTime ? ` · ${closedTime}` : ''}</time>
                    </div>
                </div>

                <div className="results-metrics">
                    <ResultsMetric
                        icon={<Users aria-hidden="true" />}
                        label="Members enrolled"
                        value={resultsData?.metrics.membersEnrolled}
                    />
                    <ResultsMetric
                        icon={<UserRound aria-hidden="true" />}
                        label="Eligible voters"
                        value={resultsData?.metrics.eligibleVoters}
                    />
                    <ResultsMetric
                        icon={<BriefcaseBusiness aria-hidden="true" />}
                        label="Ballots cast"
                        value={resultsData?.metrics.ballotsCast}
                        detail={resultsData ? `${resultsData.metrics.notVoted.toLocaleString()} did not vote` : undefined}
                    />
                    <ResultsMetric
                        icon={<Activity aria-hidden="true" />}
                        label="Turnout"
                        value={resultsData?.metrics.turnoutLabel}
                        detail={resultsData ? 'of eligible voters' : undefined}
                    />
                </div>

                {resultsReady && election?.publishedAt && !integrityFailed ? (
                    <div className="results-release-banner">
                        <ShieldCheck aria-hidden="true" />
                        <span>Results published automatically at poll close.</span>
                    </div>
                ) : !resultsReady ? (
                    <div className="results-release-banner is-pending" role="status">
                        <LockKeyhole aria-hidden="true" />
                        <span>Vote totals remain hidden. Results will be published automatically when the poll closes.</span>
                    </div>
                ) : null}

                <section className="results-position-section" id="admin-results-by-position" aria-labelledby="admin-results-position-title">
                    <div className="results-section-heading">
                        <div>
                            <h3 id="admin-results-position-title">Results by position</h3>
                        </div>
                    </div>
                    {resultsReady && resultsData && (resultsData.positions.length > 0 || integrityFailed) ? (
                        <ResultsBoard results={resultsData} />
                    ) : resultsReady ? (
                        <div className="admin-results-empty-panel">
                            <BriefcaseBusiness aria-hidden="true" />
                            <strong>No election positions to report</strong>
                            <span>Position results will appear here once they are added to the election.</span>
                        </div>
                    ) : (
                        <div className="admin-results-empty-panel is-locked">
                            <LockKeyhole aria-hidden="true" />
                            <strong>Results are not available yet</strong>
                            <span>The aggregate vote totals will appear here after the poll closes.</span>
                        </div>
                    )}
                </section>

                <section className="admin-card results-reports-card" aria-labelledby="admin-results-reports-title">
                    <div className="results-reports-copy">
                        <h3 id="admin-results-reports-title">Reports</h3>
                        <p>Election summary, contested positions, approval positions and reconciliation.</p>
                        <a href="#admin-results-by-position">View published results <ChevronRight aria-hidden="true" /></a>
                    </div>
                    <div className="results-report-actions">
                        <ReportDownload
                            available={reportsAvailable}
                            href={appPath('/admin/results/report.pdf')}
                            className="results-report-pdf"
                            icon={<FileText aria-hidden="true" />}
                            label="PDF report"
                        />
                        <ReportDownload
                            available={reportsAvailable}
                            href={appPath('/admin/results/report.xlsx')}
                            className="results-report-excel"
                            icon={<FileSpreadsheet aria-hidden="true" />}
                            label="Excel report"
                        />
                    </div>
                </section>
                {!reportsAvailable && (
                    <p className="results-reports-note">
                        <LockKeyhole aria-hidden="true" />
                        {integrityFailed
                            ? 'Reports are unavailable because the results integrity check did not pass.'
                            : 'Reports can be downloaded after the poll closes and results are published.'}
                    </p>
                )}
            </div>
        </AdminLayout>
    );
}

function ReportDownload({ available, href, className, icon, label }: { available: boolean; href: string; className: string; icon: ReactNode; label: string }) {
    if (!available) {
        return (
            <span className={`${className} is-disabled`} aria-disabled="true">
                {icon}
                <Download aria-hidden="true" />
                {label}
            </span>
        );
    }

    return (
        <a className={className} href={href}>
            {icon}
            <Download aria-hidden="true" />
            {label}
        </a>
    );
}

function ResultsMetric({
    icon,
    label,
    value,
    detail,
}: {
    icon: ReactNode;
    label: string;
    value?: number | string;
    detail?: string;
}) {
    return (
        <div className="results-metric">
            <span className="results-metric-icon">{icon}</span>
            <div>
                <span>{label}</span>
                <strong>{typeof value === 'number' ? value.toLocaleString() : value ?? '—'}</strong>
                {detail && <small>{detail}</small>}
            </div>
        </div>
    );
}

const adminRoles: { value: AdminRole; label: string }[] = [
    { value: 'election_admin', label: 'Election admin' },
    { value: 'support_admin', label: 'Support officer' },
];

const adminPermissions: { key: AdminPermissionKey; label: string }[] = [
    { key: 'members', label: 'View member records' },
    { key: 'support', label: 'Handle support requests' },
    { key: 'recovery', label: 'Send recovery links' },
    { key: 'results', label: 'View published results' },
    { key: 'candidates', label: 'Manage candidates' },
    { key: 'settings', label: 'Change election settings' },
    { key: 'administrators', label: 'Manage administrators' },
];

const adminRolePermissions: Record<AdminRole, Set<AdminPermissionKey>> = {
    election_admin: new Set(['members', 'recovery', 'results', 'candidates']),
    support_admin: new Set(['support', 'results']),
};

function isAdminRole(value: string): value is AdminRole {
    return adminRoles.some((role) => role.value === value);
}

function isAdminAccessRecord(value: unknown): value is AdminAccessRecord {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const record = value as Record<string, unknown>;

    return typeof record.id === 'number'
        && typeof record.name === 'string'
        && typeof record.email === 'string'
        && typeof record.role === 'string'
        && typeof record.status === 'string'
        && (typeof record.two_factor_confirmed_at === 'string' || record.two_factor_confirmed_at === null);
}

function adminRoleLabel(role: string): string {
    return adminRoles.find((item) => item.value === role)?.label
        ?? role.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function adminInitials(name: string): string {
    return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

function AdminAccessSection({
    section,
    rows,
    canManageAdmins,
}: {
    section: string;
    rows: unknown[];
    canManageAdmins: boolean;
}) {
    const [search, setSearch] = useState('');
    const [roleFilter, setRoleFilter] = useState('all');
    const [permissionRole, setPermissionRole] = useState<AdminRole>('support_admin');
    const [addAdminOpen, setAddAdminOpen] = useState(false);
    const [creationNotice, setCreationNotice] = useState('');
    const [editingAdministrator, setEditingAdministrator] = useState<AdminAccessRecord | null>(null);
    const [pendingAction, setPendingAction] = useState<{ administrator: AdminAccessRecord; action: AdminAccountAction } | null>(null);
    const addAdminForm = useForm({
        first_name: '',
        last_name: '',
        username: '',
        email: '',
        password: '',
    });
    const administrators = rows.filter(isAdminAccessRecord).filter((administrator) => administrator.role !== 'super_admin');
    const normalizedSearch = search.trim().toLowerCase();
    const filteredAdministrators = administrators.filter((administrator) => {
        const matchesSearch = !normalizedSearch
            || administrator.name.toLowerCase().includes(normalizedSearch)
            || administrator.email.toLowerCase().includes(normalizedSearch);
        const matchesRole = roleFilter === 'all' || administrator.role === roleFilter;

        return matchesSearch && matchesRole;
    });
    const activeAdministrators = administrators.filter((administrator) => administrator.status === 'active');
    const pendingInvitations = administrators.filter((administrator) => administrator.status === 'invited').length;
    const twoFactorEnabled = activeAdministrators.filter((administrator) => administrator.two_factor_confirmed_at).length;

    const submitAdmin = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        addAdminForm.post(appPath('/admin/admin-access'), {
            preserveScroll: true,
            onSuccess: () => {
                addAdminForm.reset();
                setAddAdminOpen(false);
                setCreationNotice('Admin account added. The new administrator must change their password after signing in.');
            },
        });
    };

    return (
        <AdminLayout section={section}>
            <div className="admin-access-page">
                <header className="admin-access-heading">
                    <div>
                        <h2>Admin access</h2>
                        <p>Manage administrator accounts and role permissions.</p>
                    </div>
                    <div className="admin-access-actions">
                        <button
                            className="admin-access-secondary-action"
                            type="button"
                            onClick={() => router.visit(appPath('/admin/settings-audit'))}
                        >
                            <FileText aria-hidden="true" />
                            View audit log
                        </button>
                        <button
                            className="admin-access-primary-action"
                            type="button"
                            onClick={() => {
                                setCreationNotice('');
                                addAdminForm.reset();
                                addAdminForm.clearErrors();
                                setAddAdminOpen(true);
                            }}
                            disabled={!canManageAdmins}
                            title={canManageAdmins ? 'Create a regular administrator account.' : 'Only a super admin can add administrators.'}
                        >
                            <Plus aria-hidden="true" />
                            Add admin
                        </button>
                    </div>
                </header>
                {creationNotice && <p className="success-notice" role="status">{creationNotice}</p>}

                <div className="admin-access-metrics" aria-label="Administrator account summary">
                    <AdminAccessMetric
                        icon={<Users aria-hidden="true" />}
                        label="Active administrators"
                        value={canManageAdmins ? activeAdministrators.length.toLocaleString() : '—'}
                        tone="green"
                    />
                    <AdminAccessMetric
                        icon={<Mail aria-hidden="true" />}
                        label="Pending invitations"
                        value={canManageAdmins ? pendingInvitations.toLocaleString() : '—'}
                        tone="orange"
                    />
                    <AdminAccessMetric
                        icon={<ShieldCheck aria-hidden="true" />}
                        label="2-step sign-in"
                        value={canManageAdmins ? `${twoFactorEnabled} of ${activeAdministrators.length}` : '—'}
                        detail={canManageAdmins ? 'Active administrators' : 'Super admin only'}
                        tone="green"
                    />
                </div>

                <div className="admin-access-layout">
                    <section className="admin-access-card admin-access-administrators" aria-labelledby="admin-access-list-title">
                        <div className="admin-access-card-heading">
                            <div>
                                <h3 id="admin-access-list-title">Administrators</h3>
                                <p>Review administrator accounts and sign-in status.</p>
                            </div>
                        </div>

                        {canManageAdmins ? (
                            <>
                                <div className="admin-access-toolbar">
                                    <label className="admin-access-search">
                                        <Search aria-hidden="true" />
                                        <span className="sr-only">Search administrators</span>
                                        <input
                                            type="search"
                                            value={search}
                                            onChange={(event) => setSearch(event.currentTarget.value)}
                                            placeholder="Search name or email"
                                        />
                                    </label>
                                    <label className="admin-access-role-filter">
                                        <span className="sr-only">Filter administrators by role</span>
                                        <select value={roleFilter} onChange={(event) => setRoleFilter(event.currentTarget.value)}>
                                            <option value="all">All roles</option>
                                            {adminRoles.map((role) => (
                                                <option key={role.value} value={role.value}>{role.label}</option>
                                            ))}
                                        </select>
                                    </label>
                                </div>

                                <div className="admin-access-table-wrap">
                                    <table className="admin-access-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Administrator</th>
                                                <th scope="col">Role</th>
                                                <th scope="col">2-step sign-in</th>
                                                <th scope="col">Status</th>
                                                <th scope="col" className="admin-access-actions-heading">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {filteredAdministrators.map((administrator) => (
                                                <tr key={administrator.id}>
                                                    <td>
                                                        <AdminAccessIdentity administrator={administrator} />
                                                    </td>
                                                    <td>{adminRoleLabel(administrator.role)}</td>
                                                    <td><AdminAccessStatus enabled={Boolean(administrator.two_factor_confirmed_at)} /></td>
                                                    <td><AdminAccessStatus enabled={administrator.status === 'active'} label={administrator.status === 'active' ? 'Active' : administrator.status === 'invited' ? 'Invited' : 'Inactive'} /></td>
                                                    <td>
                                                        <AdminAccountActions
                                                            administrator={administrator}
                                                            onEdit={() => setEditingAdministrator(administrator)}
                                                            onAction={(action) => setPendingAction({ administrator, action })}
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="admin-access-mobile-list">
                                    {filteredAdministrators.map((administrator) => (
                                        <article className="admin-access-mobile-account" key={administrator.id}>
                                            <div className="admin-access-mobile-identity">
                                                <AdminAccessIdentity administrator={administrator} />
                                                <span className="admin-access-role-tag">{adminRoleLabel(administrator.role)}</span>
                                            </div>
                                            <div className="admin-access-mobile-statuses">
                                                <div>
                                                    <span>2-step sign-in</span>
                                                    <AdminAccessStatus enabled={Boolean(administrator.two_factor_confirmed_at)} />
                                                </div>
                                                <div>
                                                    <span>Account status</span>
                                                    <AdminAccessStatus
                                                        enabled={administrator.status === 'active'}
                                                        label={administrator.status === 'active' ? 'Active' : administrator.status === 'invited' ? 'Invited' : 'Inactive'}
                                                    />
                                                </div>
                                                <AdminAccountActions
                                                    administrator={administrator}
                                                    onEdit={() => setEditingAdministrator(administrator)}
                                                    onAction={(action) => setPendingAction({ administrator, action })}
                                                    showLabels
                                                />
                                            </div>
                                        </article>
                                    ))}
                                </div>

                                {filteredAdministrators.length === 0 && (
                                    <div className="admin-access-empty">
                                        <Users aria-hidden="true" />
                                        <strong>{administrators.length === 0 ? 'No administrator accounts' : 'No matching administrators'}</strong>
                                        <span>{administrators.length === 0 ? 'Administrator accounts will appear here when available.' : 'Try a different name, email, or role filter.'}</span>
                                    </div>
                                )}

                                <p className="admin-access-count">
                                    Showing {filteredAdministrators.length} of {administrators.length} administrator accounts.
                                </p>
                            </>
                        ) : (
                            <div className="admin-access-restricted" role="status">
                                <LockKeyhole aria-hidden="true" />
                                <strong>Administrator accounts are restricted</strong>
                                <span>Only super administrators can view the administrator account register.</span>
                            </div>
                        )}
                    </section>

                    <section className="admin-access-card admin-access-permissions" aria-labelledby="admin-access-permissions-title">
                        <div className="admin-access-card-heading">
                            <div>
                                <h3 id="admin-access-permissions-title">Role permissions</h3>
                                <p>Access available to each administrator role.</p>
                            </div>
                        </div>
                        <label className="admin-access-view-role">
                            <span>View role</span>
                            <select
                                value={permissionRole}
                                onChange={(event) => {
                                    if (isAdminRole(event.currentTarget.value)) {
                                        setPermissionRole(event.currentTarget.value);
                                    }
                                }}
                            >
                                {adminRoles.map((role) => (
                                    <option key={role.value} value={role.value}>{role.label}</option>
                                ))}
                            </select>
                        </label>
                        <p className="admin-access-permission-caption">Permissions are determined by the current role access rules.</p>
                        <ul className="admin-access-permission-list">
                            {adminPermissions.map((permission) => {
                                const enabled = adminRolePermissions[permissionRole].has(permission.key);

                                return (
                                    <li key={permission.key}>
                                        <span>{permission.label}</span>
                                        <span className={`admin-access-permission-state ${enabled ? 'is-enabled' : 'is-disabled'}`}>
                                            {enabled ? <Check aria-label="Available" /> : <X aria-label="Not available" />}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                        <div className="admin-access-privacy-note">
                            <LockKeyhole aria-hidden="true" />
                            <span>Individual ballot choices are never shown.</span>
                        </div>
                        <p className="admin-access-policy-note">Support request handling is not configured in this build.</p>
                    </section>

                    <section className="admin-access-security" aria-labelledby="admin-access-security-title">
                        <span className="admin-access-security-icon"><ShieldCheck aria-hidden="true" /></span>
                        <div>
                            <h3 id="admin-access-security-title">Sign-in security</h3>
                            <p>Two-step sign-in is required for all administrators.</p>
                            {canManageAdmins && (
                                <span>{twoFactorEnabled} of {activeAdministrators.length} active administrators have completed setup.</span>
                            )}
                        </div>
                        <button
                            className="admin-access-sessions-link"
                            type="button"
                            disabled
                            aria-describedby="admin-access-capabilities-note"
                            title="Session management is not available in this build."
                        >
                            View active sessions <ChevronRight aria-hidden="true" />
                        </button>
                    </section>
                </div>

                <p className="admin-access-capabilities-note" id="admin-access-capabilities-note">
                    Only super admins can add, edit, unapprove or delete administrators. Audit history records actions by regular administrators, not super admins.
                </p>
            </div>
            {addAdminOpen && (
                <div
                    className="candidate-modal-backdrop"
                    role="presentation"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !addAdminForm.processing) {
                            setAddAdminOpen(false);
                        }
                    }}
                >
                    <section className="candidate-modal admin-add-modal" role="dialog" aria-modal="true" aria-labelledby="admin-add-title">
                        <div className="candidate-modal-heading">
                            <div>
                                <h2 id="admin-add-title">Add administrator</h2>
                                <p>Create a regular admin account for election operations.</p>
                            </div>
                            <button
                                type="button"
                                className="candidate-modal-close"
                                onClick={() => setAddAdminOpen(false)}
                                aria-label="Close dialog"
                                disabled={addAdminForm.processing}
                            >
                                <X aria-hidden="true" />
                            </button>
                        </div>
                        <div className="admin-add-notice" role="note">
                            <ShieldCheck aria-hidden="true" />
                            <span>This account will have admin access, not super-admin privileges. The administrator must change this temporary password after signing in.</span>
                        </div>
                        <form className="candidate-editor-form" onSubmit={submitAdmin}>
                            <div className="candidate-editor-fields">
                                <label className="candidate-form-field">
                                    <span>First name</span>
                                    <input
                                        type="text"
                                        value={addAdminForm.data.first_name}
                                        onChange={(event) => addAdminForm.setData('first_name', event.currentTarget.value)}
                                        maxLength={100}
                                        autoComplete="given-name"
                                        autoFocus
                                        required
                                    />
                                    {addAdminForm.errors.first_name && <small role="alert">{addAdminForm.errors.first_name}</small>}
                                </label>
                                <label className="candidate-form-field">
                                    <span>Last name</span>
                                    <input
                                        type="text"
                                        value={addAdminForm.data.last_name}
                                        onChange={(event) => addAdminForm.setData('last_name', event.currentTarget.value)}
                                        maxLength={100}
                                        autoComplete="family-name"
                                        required
                                    />
                                    {addAdminForm.errors.last_name && <small role="alert">{addAdminForm.errors.last_name}</small>}
                                </label>
                                <label className="candidate-form-field">
                                    <span>Username</span>
                                    <input
                                        type="text"
                                        value={addAdminForm.data.username}
                                        onChange={(event) => addAdminForm.setData('username', event.currentTarget.value)}
                                        maxLength={64}
                                        autoComplete="username"
                                        required
                                    />
                                    {addAdminForm.errors.username && <small role="alert">{addAdminForm.errors.username}</small>}
                                </label>
                                <label className="candidate-form-field">
                                    <span>Email address</span>
                                    <input
                                        type="email"
                                        value={addAdminForm.data.email}
                                        onChange={(event) => addAdminForm.setData('email', event.currentTarget.value)}
                                        maxLength={255}
                                        autoComplete="email"
                                        required
                                    />
                                    {addAdminForm.errors.email && <small role="alert">{addAdminForm.errors.email}</small>}
                                </label>
                                <label className="candidate-form-field admin-add-password">
                                    <span>Temporary password</span>
                                    <input
                                        type="password"
                                        value={addAdminForm.data.password}
                                        onChange={(event) => addAdminForm.setData('password', event.currentTarget.value)}
                                        minLength={8}
                                        maxLength={128}
                                        autoComplete="new-password"
                                        required
                                    />
                                    {addAdminForm.errors.password && <small role="alert">{addAdminForm.errors.password}</small>}
                                </label>
                            </div>
                            <div className="candidate-modal-actions">
                                <button
                                    className="candidate-modal-cancel"
                                    type="button"
                                    onClick={() => setAddAdminOpen(false)}
                                    disabled={addAdminForm.processing}
                                >
                                    Cancel
                                </button>
                                <button className="candidate-modal-submit" type="submit" disabled={addAdminForm.processing}>
                                    <Plus aria-hidden="true" />
                                    {addAdminForm.processing ? 'Adding admin…' : 'Add admin'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}
            {editingAdministrator && (
                <AdminEditModal
                    administrator={editingAdministrator}
                    onClose={() => setEditingAdministrator(null)}
                    onSaved={(message) => {
                        setEditingAdministrator(null);
                        setCreationNotice(message);
                    }}
                />
            )}
            {pendingAction && (
                <AdminAccountConfirmModal
                    administrator={pendingAction.administrator}
                    action={pendingAction.action}
                    onClose={() => setPendingAction(null)}
                    onDone={(message) => {
                        setPendingAction(null);
                        setCreationNotice(message);
                    }}
                />
            )}
        </AdminLayout>
    );
}

type AdminAccountAction = 'deactivate' | 'reactivate' | 'delete';

function AdminAccountActions({
    administrator,
    onEdit,
    onAction,
    showLabels = false,
}: {
    administrator: AdminAccessRecord;
    onEdit: () => void;
    onAction: (action: AdminAccountAction) => void;
    showLabels?: boolean;
}) {
    const isActive = administrator.status === 'active';

    return (
        <div className={`admin-account-actions ${showLabels ? 'with-labels' : ''}`} role="group" aria-label={`Manage ${administrator.name}`}>
            <button type="button" className="admin-account-action is-edit" onClick={onEdit} title="Edit administrator">
                <Pencil aria-hidden="true" />
                <span className={showLabels ? '' : 'sr-only'}>Edit</span>
            </button>
            <button
                type="button"
                className={`admin-account-action ${isActive ? 'is-suspend' : 'is-restore'}`}
                onClick={() => onAction(isActive ? 'deactivate' : 'reactivate')}
                title={isActive ? 'Remove access (unapprove)' : 'Restore access'}
            >
                {isActive ? <UserRoundX aria-hidden="true" /> : <UserRoundCheck aria-hidden="true" />}
                <span className={showLabels ? '' : 'sr-only'}>{isActive ? 'Unapprove' : 'Approve'}</span>
            </button>
            <button type="button" className="admin-account-action is-delete" onClick={() => onAction('delete')} title="Delete administrator">
                <Trash2 aria-hidden="true" />
                <span className={showLabels ? '' : 'sr-only'}>Delete</span>
            </button>
        </div>
    );
}

function AdminEditModal({
    administrator,
    onClose,
    onSaved,
}: {
    administrator: AdminAccessRecord;
    onClose: () => void;
    onSaved: (message: string) => void;
}) {
    const form = useForm({
        name: administrator.name,
        username: administrator.username ?? '',
        email: administrator.email,
        role: isAdminRole(administrator.role) ? administrator.role : 'election_admin',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(appPath(`/admin/admin-access/${administrator.id}`), {
            preserveScroll: true,
            onSuccess: () => onSaved(`${form.data.name} was updated.`),
        });
    };

    return (
        <div
            className="candidate-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !form.processing) {
                    onClose();
                }
            }}
        >
            <section className="candidate-modal admin-add-modal" role="dialog" aria-modal="true" aria-labelledby="admin-edit-title">
                <div className="candidate-modal-heading">
                    <div>
                        <h2 id="admin-edit-title">Edit administrator</h2>
                        <p>Update account details and role.</p>
                    </div>
                    <button type="button" className="candidate-modal-close" onClick={onClose} aria-label="Close dialog" disabled={form.processing}>
                        <X aria-hidden="true" />
                    </button>
                </div>
                <form className="candidate-editor-form" onSubmit={submit}>
                    <div className="candidate-editor-fields">
                        <label className="candidate-form-field">
                            <span>Full name</span>
                            <input type="text" value={form.data.name} onChange={(event) => form.setData('name', event.currentTarget.value)} maxLength={200} autoFocus required />
                            {form.errors.name && <small role="alert">{form.errors.name}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Username</span>
                            <input type="text" value={form.data.username} onChange={(event) => form.setData('username', event.currentTarget.value)} maxLength={64} autoComplete="off" required />
                            {form.errors.username && <small role="alert">{form.errors.username}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Email address</span>
                            <input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.currentTarget.value)} maxLength={255} autoComplete="off" required />
                            {form.errors.email && <small role="alert">{form.errors.email}</small>}
                        </label>
                        <label className="candidate-form-field">
                            <span>Role</span>
                            <select
                                value={form.data.role}
                                onChange={(event) => {
                                    if (isAdminRole(event.currentTarget.value)) {
                                        form.setData('role', event.currentTarget.value);
                                    }
                                }}
                            >
                                {adminRoles.map((role) => <option key={role.value} value={role.value}>{role.label}</option>)}
                            </select>
                            {form.errors.role && <small role="alert">{form.errors.role}</small>}
                        </label>
                    </div>
                    <div className="candidate-modal-actions">
                        <button className="candidate-modal-cancel" type="button" onClick={onClose} disabled={form.processing}>Cancel</button>
                        <button className="candidate-modal-submit" type="submit" disabled={form.processing}>
                            <Check aria-hidden="true" />
                            {form.processing ? 'Saving…' : 'Save changes'}
                        </button>
                    </div>
                </form>
            </section>
        </div>
    );
}

function AdminAccountConfirmModal({
    administrator,
    action,
    onClose,
    onDone,
}: {
    administrator: AdminAccessRecord;
    action: AdminAccountAction;
    onClose: () => void;
    onDone: (message: string) => void;
}) {
    const [processing, setProcessing] = useState(false);
    const copy = {
        deactivate: {
            title: 'Unapprove administrator?',
            text: `${administrator.name} will be signed out immediately and cannot sign in until access is approved again.`,
            confirm: 'Unapprove access',
            done: `${administrator.name} can no longer sign in.`,
        },
        reactivate: {
            title: 'Approve administrator?',
            text: `${administrator.name} will be able to sign in again with two-step verification.`,
            confirm: 'Approve access',
            done: `${administrator.name} can sign in again.`,
        },
        delete: {
            title: 'Delete administrator?',
            text: `This permanently removes ${administrator.name}'s account. Their past audit entries keep their name.`,
            confirm: 'Delete administrator',
            done: `${administrator.name} was deleted.`,
        },
    }[action];

    const confirm = () => {
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onDone(copy.done),
        };

        if (action === 'delete') {
            router.delete(appPath(`/admin/admin-access/${administrator.id}`), options);

            return;
        }

        router.patch(appPath(`/admin/admin-access/${administrator.id}/status`), {
            status: action === 'reactivate' ? 'active' : 'inactive',
        }, options);
    };

    return (
        <div
            className="candidate-modal-backdrop"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget && !processing) {
                    onClose();
                }
            }}
        >
            <section className="candidate-modal admin-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="admin-confirm-title" aria-describedby="admin-confirm-text">
                <span className={`admin-confirm-icon is-${action}`} aria-hidden="true">
                    {action === 'delete' ? <Trash2 /> : action === 'deactivate' ? <UserRoundX /> : <UserRoundCheck />}
                </span>
                <h2 id="admin-confirm-title">{copy.title}</h2>
                <p id="admin-confirm-text">{copy.text}</p>
                <div className="candidate-modal-actions">
                    <button className="candidate-modal-cancel" type="button" onClick={onClose} disabled={processing} autoFocus>Cancel</button>
                    <button className={`admin-confirm-submit is-${action}`} type="button" onClick={confirm} disabled={processing}>
                        {processing ? 'Working…' : copy.confirm}
                    </button>
                </div>
            </section>
        </div>
    );
}

function AdminAccessMetric({
    icon,
    label,
    value,
    detail,
    tone,
}: {
    icon: ReactNode;
    label: string;
    value: string;
    detail?: string;
    tone: 'green' | 'orange';
}) {
    return (
        <div className={`admin-access-metric is-${tone}`}>
            <span className="admin-access-metric-icon">{icon}</span>
            <div>
                <span>{label}</span>
                <strong>{value}</strong>
                {detail && <small>{detail}</small>}
            </div>
        </div>
    );
}

function AdminAccessIdentity({ administrator }: { administrator: AdminAccessRecord }) {
    return (
        <div className="admin-access-identity">
            <span className="admin-access-avatar" aria-hidden="true">{adminInitials(administrator.name)}</span>
            <span>
                <strong>{administrator.name}</strong>
                <small>{administrator.email}</small>
            </span>
        </div>
    );
}

function AdminAccessStatus({ enabled, label }: { enabled: boolean; label?: string }) {
    return (
        <span className={`admin-access-status ${enabled ? 'is-enabled' : 'is-pending'}`}>
            {enabled ? <Check aria-hidden="true" /> : <Clock3 aria-hidden="true" />}
            {label ?? (enabled ? 'Enabled' : 'Pending')}
        </span>
    );
}

function ElectionSettingsSection({ section, settings }: { section: string; settings: ElectionSettingsData }) {
    const form = useForm({
        title: settings.title,
        timezone: settings.timezone,
        open_date: settings.openDate,
        open_time: settings.openTime,
        close_date: settings.closeDate,
        close_time: settings.closeTime,
        show_countdown: settings.showCountdown,
        approval_rule: settings.approvalRule ?? '',
    });
    const [notice, setNotice] = useState('');
    const [settingsError, setSettingsError] = useState('');
    const [resetModalOpen, setResetModalOpen] = useState(false);
    const openingDateInput = useRef<HTMLInputElement>(null);
    const scheduleForm = useRef<HTMLFormElement>(null);
    const [manualDates, setManualDates] = useState(false);
    const statusLabels = {
        draft: 'Draft · Not scheduled',
        scheduled: 'Poll scheduled',
        open: 'Poll in progress',
        closed: 'Poll closed',
        suspended: 'Poll suspended',
    };
    const timezones = ['Africa/Lagos', 'UTC', 'Europe/London'];
    if (!timezones.includes(form.data.timezone)) {
        timezones.push(form.data.timezone);
    }
    const canEdit = settings.canEdit;
    const validOpeningDate = isValidScheduleDate(form.data.open_date);
    const validClosingDate = isValidScheduleDate(form.data.close_date);
    const closingDateTooEarly = validOpeningDate && validClosingDate && form.data.close_date < form.data.open_date;
    const duration = formatVotingDuration(
        form.data.open_date,
        form.data.open_time,
        form.data.close_date,
        form.data.close_time,
    );

    const validateScheduleInputs = () => {
        setNotice('');
        setSettingsError('');
        if (!isValidScheduleDate(form.data.open_date)) {
            form.setError('open_date', 'Enter a valid opening date in YYYY-MM-DD format.');
            return false;
        }
        if (!isValidScheduleDate(form.data.close_date)) {
            form.setError('close_date', 'Enter a valid closing date in YYYY-MM-DD format.');
            return false;
        }
        if (form.data.close_date < form.data.open_date) {
            form.setError('close_date', 'Closing date cannot be earlier than opening date.');
            return false;
        }
        if (!scheduleForm.current?.reportValidity()) return false;
        form.clearErrors();
        return true;
    };

    const saveDraft = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!validateScheduleInputs()) return;
        setNotice('');
        setSettingsError('');
        form.patch(appPath('/admin/election-settings'), {
            preserveScroll: true,
            onSuccess: () => setNotice('Election draft saved.'),
            onError: (errors) => {
                if (errors.settings) {
                    setSettingsError(errors.settings);
                }
            },
        });
    };

    const schedulePoll = () => {
        if (!validateScheduleInputs()) return;
        setNotice('');
        setSettingsError('');
        form.post(appPath('/admin/election-settings/schedule'), {
            preserveScroll: true,
            onSuccess: () => setNotice('Poll schedule saved.'),
            onError: (errors) => {
                if (errors.settings) {
                    setSettingsError(errors.settings);
                }
            },
        });
    };

    const confirmResetSchedule = () => {
        setNotice('');
        setSettingsError('');
        form.post(appPath('/admin/election-settings/reset'), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((current) => ({ ...current, open_date: '', open_time: '', close_date: '', close_time: '' }));
                form.clearErrors();
                setResetModalOpen(false);
                setNotice('Saved poll schedule cleared. Update the dates and times before scheduling again.');
                openingDateInput.current?.focus();
            },
            onError: (errors) => {
                if (errors.settings) {
                    setSettingsError(errors.settings);
                }
            },
        });
    };

    return (
        <AdminLayout section={section}>
            <div className="election-settings-election-title">
                <h1>Election 2026</h1>
                <span aria-hidden="true" />
            </div>
            <div className="election-settings-heading">
                <div>
                    <div className="election-settings-title-row">
                        <h2>Election settings</h2>
                        <span className="election-settings-setup">Setup</span>
                    </div>
                    <p>Set the poll schedule, voter access and results release.</p>
                </div>
                <span className={`election-settings-stage is-${settings.status}`}>
                    <CalendarDays aria-hidden="true" />
                    {statusLabels[settings.status]}
                </span>
            </div>

            {!settings.configured && (
                <p className="election-settings-message" role="status">
                    No election record is configured for 2026. Saving or scheduling these details will create the election record.
                </p>
            )}
            {!canEdit && (
                <p className="election-settings-message is-locked" role="status">
                    {settings.status === 'suspended'
                        ? 'The poll is suspended. Schedule and ballot settings cannot be changed while it is suspended.'
                        : 'Voting has begun or the poll is closed. Schedule and ballot settings can no longer be changed.'}
                </p>
            )}
            {settingsError && <p className="election-settings-error" role="alert">{settingsError}</p>}
            {notice && <p className="election-settings-success" role="status">{notice}</p>}
            {canEdit && settings.readinessIssues.length > 0 && (
                <div className="election-settings-message is-readiness" role="status">
                    <strong>Before the poll can be scheduled:</strong>
                    <ul>
                        {settings.readinessIssues.map((issue) => <li key={issue}>{issue}</li>)}
                    </ul>
                    <Link href={appPath('/admin/positions')}>Review positions <ChevronRight aria-hidden="true" /></Link>
                </div>
            )}

            <form ref={scheduleForm} className="election-settings-form" onSubmit={saveDraft}>
                <div className="election-settings-grid">
                    <section className="admin-card election-settings-details" aria-labelledby="election-details-title">
                        <h3 id="election-details-title">Election details</h3>
                        <label className="election-settings-field">
                            <span>Election name</span>
                            <input
                                type="text"
                                value={form.data.title}
                                disabled={!canEdit || form.processing}
                                onChange={(event) => form.setData('title', event.currentTarget.value)}
                                maxLength={255}
                                required
                            />
                            {form.errors.title && <small className="election-settings-field-error" role="alert">{form.errors.title}</small>}
                        </label>
                        <label className="election-settings-field">
                            <span>Time zone</span>
                            <select
                                value={form.data.timezone}
                                disabled={!canEdit || form.processing}
                                onChange={(event) => form.setData('timezone', event.currentTarget.value)}
                                required
                            >
                                {timezones.map((timezone) => (
                                    <option key={timezone} value={timezone}>{timezoneLabel(timezone)}</option>
                                ))}
                            </select>
                            {form.errors.timezone && <small className="election-settings-field-error" role="alert">{form.errors.timezone}</small>}
                        </label>
                    </section>

                    <section className="admin-card election-settings-access" aria-labelledby="voter-access-title">
                        <h3 id="voter-access-title">Voter access</h3>
                        <ul>
                            <AccessRule label="Eligible members only" state="Required" />
                            <AccessRule label="One submitted ballot per member" state="Required" />
                            <AccessRule
                                label="First-time password change"
                                state={settings.passwordChangeRequired ? 'Required' : 'Local demo bypass'}
                            />
                            <AccessRule
                                label="Email verification required"
                                state={settings.emailVerificationConfigured ? 'Required' : 'Mail setup required'}
                            />
                        </ul>
                    </section>

                    <section className="admin-card election-settings-schedule" aria-labelledby="poll-schedule-title">
                        <h3 id="poll-schedule-title">Poll schedule</h3>
                        <p className="election-settings-help">Dates and times use {timezoneLabel(form.data.timezone)}. Select a calendar date or enter it manually.</p>
                        <button type="button" className="election-date-mode" disabled={!canEdit || form.processing} onClick={() => {
                            if (manualDates && ((form.data.open_date && !isValidScheduleDate(form.data.open_date)) || (form.data.close_date && !isValidScheduleDate(form.data.close_date)))) {
                                setSettingsError('Correct the date format before switching to the calendar picker.');
                                return;
                            }
                            setSettingsError('');
                            setManualDates((current) => !current);
                        }}>{manualDates ? 'Use calendar picker' : 'Enter dates manually (YYYY-MM-DD)'}</button>
                        <div className="election-schedule-fields">
                            <label className="election-settings-field">
                                <span>Opening date</span>
                                <input
                                    ref={openingDateInput}
                                    type={manualDates ? 'text' : 'date'}
                                    placeholder={manualDates ? 'YYYY-MM-DD' : undefined}
                                    pattern={manualDates ? '[0-9]{4}-[0-9]{2}-[0-9]{2}' : undefined}
                                    maxLength={manualDates ? 10 : undefined}
                                    value={form.data.open_date}
                                    disabled={!canEdit || form.processing}
                                    onChange={(event) => {
                                        form.setData('open_date', event.currentTarget.value);
                                        form.clearErrors('open_date', 'close_date', 'close_time');
                                    }}
                                    required
                                />
                                {form.errors.open_date && <small className="election-settings-field-error" role="alert">{form.errors.open_date}</small>}
                            </label>
                            <label className="election-settings-field">
                                <span>Opening time</span>
                                <input
                                    type="time"
                                    value={form.data.open_time}
                                    disabled={!canEdit || form.processing}
                                    onChange={(event) => form.setData('open_time', event.currentTarget.value)}
                                    required
                                />
                                {form.errors.open_time && <small className="election-settings-field-error" role="alert">{form.errors.open_time}</small>}
                            </label>
                            <label className="election-settings-field">
                                <span>Closing date</span>
                                <input
                                    type={manualDates ? 'text' : 'date'}
                                    placeholder={manualDates ? 'YYYY-MM-DD' : undefined}
                                    pattern={manualDates ? '[0-9]{4}-[0-9]{2}-[0-9]{2}' : undefined}
                                    maxLength={manualDates ? 10 : undefined}
                                    min={!manualDates && validOpeningDate ? form.data.open_date : undefined}
                                    value={form.data.close_date}
                                    disabled={!canEdit || form.processing}
                                    onChange={(event) => {
                                        form.setData('close_date', event.currentTarget.value);
                                        form.clearErrors('close_date', 'close_time');
                                    }}
                                    required
                                />
                                {form.errors.close_date && <small className="election-settings-field-error" role="alert">{form.errors.close_date}</small>}
                            </label>
                            <label className="election-settings-field">
                                <span>Closing time</span>
                                <input
                                    type="time"
                                    value={form.data.close_time}
                                    disabled={!canEdit || form.processing}
                                    onChange={(event) => form.setData('close_time', event.currentTarget.value)}
                                    required
                                />
                                {form.errors.close_time && <small className="election-settings-field-error" role="alert">{form.errors.close_time}</small>}
                            </label>
                        </div>
                        {closingDateTooEarly && <p className="election-settings-field-error" role="alert">Closing date cannot be earlier than opening date.</p>}
                        <div className="election-settings-duration">
                            <Clock3 aria-hidden="true" />
                            <strong>{duration ? `Voting duration: ${duration}` : 'Set a closing time after opening'}</strong>
                        </div>
                        <p className="election-settings-help">Voting opens and closes automatically at the scheduled times.</p>
                    </section>

                    <section className="admin-card election-settings-release" aria-labelledby="results-release-title">
                        <div className="election-settings-card-title">
                            <h3 id="results-release-title">Results release</h3>
                            <span>Automatic</span>
                        </div>
                        <div className="election-settings-release-rule">
                            <CalendarDays aria-hidden="true" />
                            <strong>Publish at poll close</strong>
                        </div>
                        <p>Candidate totals stay hidden until voting ends.</p>
                        <label className={`election-countdown-toggle ${!canEdit || form.processing ? 'is-disabled' : ''}`}>
                            <input
                                type="checkbox"
                                checked={form.data.show_countdown}
                                disabled={!canEdit || form.processing}
                                onChange={(event) => form.setData('show_countdown', event.currentTarget.checked)}
                            />
                            <span className="election-toggle-track" aria-hidden="true"><span /></span>
                            <span>Show countdown to voters</span>
                        </label>
                        <div className="election-settings-release-time">
                            <CalendarDays aria-hidden="true" />
                            <span>{formatSettingsDateTime(form.data.close_date, form.data.close_time, form.data.timezone)}</span>
                        </div>
                    </section>

                    <section className="admin-card election-settings-approval" aria-labelledby="approval-rule-title">
                        <div className="election-settings-card-title">
                            <h3 id="approval-rule-title">Single-candidate approval</h3>
                            <span>{settings.approvalRule ? 'Confirmed' : 'Not confirmed'}</span>
                        </div>
                        <p>
                            {settings.approvalPositions.length > 0
                                ? `${settings.approvalPositions.join(', ')} ${settings.approvalPositions.length === 1 ? 'has' : 'have'} one approved candidate, so voters will vote Yes or No.`
                                : 'Where a position has only one approved candidate, voters vote Yes or No. No position needs this at the moment.'}
                        </p>
                        {settings.approvalRule ? (
                            <div className="election-settings-release-rule">
                                <ShieldCheck aria-hidden="true" />
                                <strong>{settings.approvalRuleOptions.find((option) => option.value === settings.approvalRule)?.label ?? settings.approvalRule}</strong>
                            </div>
                        ) : (
                            settings.approvalRuleOptions.map((option) => (
                                <label key={option.value} className={`election-approval-option ${!canEdit || settings.approvalRuleLocked || form.processing ? 'is-disabled' : ''}`}>
                                    <input
                                        type="checkbox"
                                        checked={form.data.approval_rule === option.value}
                                        disabled={!canEdit || settings.approvalRuleLocked || form.processing}
                                        onChange={(event) => form.setData('approval_rule', event.currentTarget.checked ? option.value : '')}
                                    />
                                    <span>
                                        <strong>Confirm rule: {option.label}</strong>
                                        <small>{option.description} Ties and results at exactly 50% are not approved.</small>
                                    </span>
                                </label>
                            ))
                        )}
                        <p className="election-settings-help">
                            {settings.approvalRule
                                ? 'The confirmed rule is fixed once voting starts. Abstentions are not counted as Yes or No.'
                                : 'Confirm the rule before scheduling if any position has a single candidate. It is saved with the draft or schedule.'}
                        </p>
                        {form.errors.approval_rule && <small className="election-settings-field-error" role="alert">{form.errors.approval_rule}</small>}
                    </section>

                    <section className="admin-card election-settings-summary" aria-labelledby="included-in-ballot-title">
                        <Users aria-hidden="true" />
                        <div className="election-settings-summary-main">
                            <h3 id="included-in-ballot-title">Included in ballot</h3>
                            <div>
                                <span>{settings.eligibleVoters.toLocaleString()} eligible voters</span>
                                <span>{settings.positions.toLocaleString()} positions</span>
                                <span>{settings.approvedCandidates.toLocaleString()} approved candidates</span>
                            </div>
                        </div>
                        <div className="election-settings-pending">
                            <Link href={appPath('/admin/candidates')}>
                                {settings.pendingCandidates > 0
                                    ? `${settings.pendingCandidates.toLocaleString()} candidates pending review`
                                    : 'All candidates reviewed'}
                                <ChevronRight aria-hidden="true" />
                            </Link>
                            <p>{settings.pendingCandidates > 0 ? 'Pending candidates are excluded until approved.' : 'Only approved candidates are included in the ballot.'}</p>
                        </div>
                    </section>
                </div>

                <div className={`election-settings-lock ${!canEdit ? 'is-locked' : ''}`} role="note">
                    <LockKeyhole aria-hidden="true" />
                    <span>
                        Schedule resets are available to super admins. Resetting changes the schedule only; submitted ballots are preserved.
                    </span>
                </div>

                <div className="election-settings-actions">
                    <button
                        className="election-settings-reset-button"
                        type="button"
                        onClick={() => setResetModalOpen(true)}
                        disabled={!settings.canReset || !canEdit || form.processing}
                    >
                        Reset schedule
                    </button>
                    <button className="election-settings-save" type="submit" disabled={!canEdit || form.processing}>
                        {form.processing ? 'Saving…' : 'Save draft'}
                    </button>
                    <button className="election-settings-schedule-button" type="button" onClick={schedulePoll} disabled={!canEdit || form.processing}>
                        {form.processing ? 'Saving…' : 'Schedule poll'}
                    </button>
                </div>
            </form>
            {resetModalOpen && (
                <div
                    className="candidate-modal-backdrop"
                    role="presentation"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !form.processing) {
                            setResetModalOpen(false);
                        }
                    }}
                >
                    <section className="candidate-modal election-settings-reset-modal" role="dialog" aria-modal="true" aria-labelledby="schedule-reset-title">
                        <div className="candidate-modal-heading">
                            <div>
                                <h2 id="schedule-reset-title">Do you wish to reschedule?</h2>
                                <p>Reset the poll schedule before entering the updated opening and closing dates.</p>
                            </div>
                            <button
                                type="button"
                                className="candidate-modal-close"
                                onClick={() => setResetModalOpen(false)}
                                aria-label="Close dialog"
                                disabled={form.processing}
                            >
                                <X aria-hidden="true" />
                            </button>
                        </div>
                        <div className="admin-add-notice is-warning" role="note">
                            <CalendarDays aria-hidden="true" />
                            <span>
                                The current schedule will be cleared and the poll returned to draft. The schedule fields will be ready for editing after confirmation.
                            </span>
                        </div>
                        {settings.submittedBallots > 0 && (
                            <div className="admin-add-notice is-warning" role="alert">
                                <LockKeyhole aria-hidden="true" />
                                <span>
                                    {settings.submittedBallots.toLocaleString()} submitted {settings.submittedBallots === 1 ? 'ballot remains' : 'ballots remain'} in this election. Reset does not delete ballots or clear voter participation.
                                </span>
                            </div>
                        )}
                        {settingsError && <p className="election-settings-error" role="alert">{settingsError}</p>}
                        <div className="candidate-modal-actions">
                            <button
                                className="candidate-modal-cancel"
                                type="button"
                                onClick={() => setResetModalOpen(false)}
                                disabled={form.processing}
                            >
                                Cancel
                            </button>
                            <button
                                className="candidate-modal-submit"
                                type="button"
                                onClick={confirmResetSchedule}
                                disabled={form.processing}
                            >
                                <CalendarDays aria-hidden="true" />
                                {form.processing ? 'Resetting…' : 'Yes, reschedule'}
                            </button>
                        </div>
                    </section>
                </div>
            )}
        </AdminLayout>
    );
}

function SettingsAuditSection({
    section,
    title,
    settings,
    auditEvents,
    isSuperAdmin,
}: {
    section: string;
    title: string;
    settings: SettingsAuditData;
    auditEvents: AuditEventData[];
    isSuperAdmin: boolean;
}) {
    const refreshForm = useForm({ refresh_interval_seconds: settings.refreshIntervalSeconds });
    const [refreshSaved, setRefreshSaved] = useState(false);
    const isRefreshIntervalDirty = refreshForm.data.refresh_interval_seconds !== settings.refreshIntervalSeconds;

    usePoll(
        Math.max(1, settings.refreshIntervalSeconds) * 1000,
        { only: ['auditEvents'] },
        { autoStart: isSuperAdmin },
    );

    useEffect(() => {
        refreshForm.setDefaults({ refresh_interval_seconds: settings.refreshIntervalSeconds });
        refreshForm.setData('refresh_interval_seconds', settings.refreshIntervalSeconds);
    }, [settings.refreshIntervalSeconds]);

    const saveRefreshInterval = () => {
        setRefreshSaved(false);
        refreshForm.patch(appPath('/admin/settings-audit/refresh-interval'), {
            preserveScroll: true,
            onSuccess: () => setRefreshSaved(true),
        });
    };

    const formatAuditTimestamp = (timestamp: string) => {
        const date = new Date(timestamp);
        return Number.isNaN(date.getTime())
            ? '—'
            : new Intl.DateTimeFormat('en-NG', {
                timeZone: 'Africa/Lagos',
                dateStyle: 'medium',
                timeStyle: 'medium',
                hourCycle: 'h23',
            }).format(date);
    };

    return (
        <AdminLayout section={section}>
            <div className="settings-audit-page">
                <div className="settings-audit-heading">
                    <div>
                        <h2>{title}</h2>
                        <p>Manage platform preferences and review administrator activity.</p>
                    </div>
                    <button
                        className="settings-audit-save"
                        type="button"
                        disabled={!settings.canEditRefreshInterval || !isRefreshIntervalDirty || refreshForm.processing}
                        onClick={saveRefreshInterval}
                        title={settings.canEditRefreshInterval ? 'Save the participation refresh interval.' : 'Only a super admin can change preferences.'}
                    >
                        <Check aria-hidden="true" />
                        {refreshForm.processing ? 'Saving…' : 'Save changes'}
                    </button>
                </div>

                <div className="settings-audit-grid">
                    <section className="admin-card settings-audit-preferences" aria-labelledby="settings-preferences-title">
                        <div className="settings-audit-card-heading">
                            <h3 id="settings-preferences-title">General preferences</h3>
                            <span>{settings.canEditRefreshInterval ? 'Refresh interval editable by super admin' : 'Current defaults · read only'}</span>
                        </div>
                        <div className="settings-audit-fields">
                            <label className="settings-audit-field">
                                <span>Association name</span>
                                <div><Building2 aria-hidden="true" /><input value={settings.associationName} readOnly /></div>
                            </label>
                            <label className="settings-audit-field">
                                <span>Support email</span>
                                <div><Mail aria-hidden="true" /><input value={settings.supportEmail} readOnly /></div>
                            </label>
                            <label className="settings-audit-field">
                                <span>Default rows per page</span>
                                <select value={settings.defaultRowsPerPage} disabled>
                                    <option value={settings.defaultRowsPerPage}>{settings.defaultRowsPerPage} rows</option>
                                </select>
                            </label>
                            <label className="settings-audit-field">
                                <span>Participation refresh interval</span>
                                <select
                                    value={refreshForm.data.refresh_interval_seconds}
                                    disabled={!settings.canEditRefreshInterval || refreshForm.processing}
                                    onChange={(event) => {
                                        setRefreshSaved(false);
                                        refreshForm.setData('refresh_interval_seconds', Number(event.currentTarget.value));
                                    }}
                                >
                                    {settings.refreshIntervalOptions.map((seconds) => (
                                        <option key={seconds} value={seconds}>{seconds} {seconds === 1 ? 'second' : 'seconds'}</option>
                                    ))}
                                </select>
                                {refreshForm.errors.refresh_interval_seconds && <small className="settings-audit-field-error" role="alert">{refreshForm.errors.refresh_interval_seconds}</small>}
                                {refreshSaved && !isRefreshIntervalDirty && <small className="settings-audit-field-success" role="status">Saved. Live views use the new interval on their next refresh.</small>}
                            </label>
                        </div>
                    </section>

                    <section className="admin-card settings-audit-security" aria-labelledby="settings-security-title">
                        <h3 id="settings-security-title">Security policy</h3>
                        <div className="settings-audit-policy">
                            <div>
                                <ShieldCheck aria-hidden="true" />
                                <strong>2-step sign-in</strong>
                                <span className={`settings-audit-status ${settings.mfaRequired ? 'is-enabled' : 'is-attention'}`}>
                                    {settings.mfaRequired ? 'Required' : 'Not required'}
                                </span>
                            </div>
                            <div>
                                <Clock3 aria-hidden="true" />
                                <strong>Idle session timeout</strong>
                                <span className="settings-audit-policy-value">{settings.sessionLifetimeMinutes} minutes</span>
                            </div>
                            <div>
                                <LockKeyhole aria-hidden="true" />
                                <strong>Audit logging</strong>
                                <span className={`settings-audit-status ${settings.auditLoggingConfigured ? 'is-enabled' : 'is-attention'}`}>
                                    {settings.auditLoggingConfigured ? 'Configured' : 'Not configured'}
                                </span>
                            </div>
                        </div>
                        <p className="settings-audit-policy-note">
                            Admin MFA is enforced. The audit log records user and regular administrator activity; super-admin activity is excluded.
                        </p>
                    </section>
                </div>

                <section className="admin-card settings-audit-log" aria-labelledby="settings-audit-log-title">
                    <div className="settings-audit-log-heading">
                        <h3 id="settings-audit-log-title">
                            Audit log
                            {isSuperAdmin && (
                                <span className="settings-audit-live" role="status">
                                    <i aria-hidden="true" />
                                    Live · every {settings.refreshIntervalSeconds}s
                                </span>
                            )}
                        </h3>
                        <button className="settings-audit-export" type="button" disabled>
                            <Download aria-hidden="true" />
                            Export log
                        </button>
                    </div>
                    <div className="settings-audit-toolbar" aria-label="Audit log filters unavailable">
                        <label className="settings-audit-search">
                            <Search aria-hidden="true" />
                            <input type="search" placeholder="Search activity or record" disabled />
                        </label>
                        <select aria-label="Filter by actor" disabled><option>All actors</option></select>
                        <select aria-label="Filter by action" disabled><option>All actions</option></select>
                        <input aria-label="Filter by date" type="date" disabled />
                    </div>
                    <div className="settings-audit-table-wrap">
                        <table className="settings-audit-table">
                            <thead>
                                <tr>
                                    <th scope="col">Time (WAT)</th>
                                    <th scope="col">Actor</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Record</th>
                                    <th scope="col">Outcome</th>
                                    <th scope="col">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                {auditEvents.length > 0 ? auditEvents.map((event) => (
                                    <tr key={event.id}>
                                        <td><time dateTime={event.timestamp}>{formatAuditTimestamp(event.timestamp)}</time></td>
                                        <td>{event.actorType}: {event.actor}</td>
                                        <td>{event.action}</td>
                                        <td>{event.record}</td>
                                        <td><span className={`settings-audit-outcome ${event.outcome === 'Success' ? 'is-success' : 'is-failed'}`}>{event.outcome}</span></td>
                                        <td>{event.details}</td>
                                    </tr>
                                )) : (
                                    <tr><td colSpan={6}>
                                        <div className="settings-audit-empty">
                                            <FileText aria-hidden="true" />
                                            <strong>No user or regular-admin activity recorded</strong>
                                            <span>User and regular-admin actions will appear here. Super-admin actions are not included.</span>
                                        </div>
                                    </td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    {auditEvents.length > 0 ? (
                        <div className="settings-audit-mobile-list">
                            {auditEvents.map((event) => (
                                <article className="settings-audit-mobile-event" key={event.id}>
                                    <div>
                                        <strong>{event.action}</strong>
                                        <span className={`settings-audit-outcome ${event.outcome === 'Success' ? 'is-success' : 'is-failed'}`}>{event.outcome}</span>
                                    </div>
                                    <span>{event.actorType}: {event.actor} · {event.record}</span>
                                    <time dateTime={event.timestamp}>{formatAuditTimestamp(event.timestamp)}</time>
                                    <small>{event.details}</small>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <div className="settings-audit-mobile-empty">
                            <FileText aria-hidden="true" />
                            <strong>No user or regular-admin activity recorded</strong>
                            <span>User and regular-admin actions will appear here. Super-admin actions are not included.</span>
                        </div>
                    )}
                    <div className="settings-audit-footer">
                        <span>Showing {auditEvents.length} {auditEvents.length === 1 ? 'event' : 'events'}</span>
                        <span>User and system administrator activity is included</span>
                    </div>
                    <div className="settings-audit-note" role="note">
                        <LockKeyhole aria-hidden="true" />
                        <span>Settings shown here are read-only application defaults.</span>
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}

function AccessRule({ label, state }: { label: string; state: string }) {
    return (
        <li>
            <ShieldCheck aria-hidden="true" />
            <span>{label}</span>
            <strong className={state === 'Required' ? '' : 'is-attention'}>{state}</strong>
        </li>
    );
}

function timezoneLabel(timezone: string): string {
    if (timezone === 'Africa/Lagos') {
        return 'Africa/Lagos (WAT, UTC+1)';
    }

    return timezone === 'UTC' ? 'UTC (Coordinated Universal Time)' : timezone;
}

function isValidScheduleDate(value: string): boolean {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(value + 'T00:00:00Z');
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function formatVotingDuration(openDate: string, openTime: string, closeDate: string, closeTime: string): string | null {
    if (!isValidScheduleDate(openDate) || !openTime || !isValidScheduleDate(closeDate) || !closeTime) {
        return null;
    }

    const toWallClockTimestamp = (date: string, time: string) => new Date(`${date}T${time}:00Z`).getTime();
    const durationMinutes = Math.floor((toWallClockTimestamp(closeDate, closeTime) - toWallClockTimestamp(openDate, openTime)) / 60_000);
    if (!Number.isFinite(durationMinutes) || durationMinutes <= 0) {
        return null;
    }

    const hours = Math.floor(durationMinutes / 60);
    const minutes = durationMinutes % 60;

    return [hours > 0 ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : '', minutes > 0 ? `${minutes} minutes` : '']
        .filter(Boolean)
        .join(' ');
}

function formatSettingsDateTime(date: string, time: string, timezone: string): string {
    if (!isValidScheduleDate(date) || !time) {
        return 'Closing time not scheduled';
    }

    const value = new Date(`${date}T${time}:00Z`);
    if (!Number.isFinite(value.getTime())) {
        return 'Closing time unavailable';
    }

    return `${new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(value)} · ${time} ${timezone === 'Africa/Lagos' ? 'WAT' : timezone}`;
}

function ParticipationSection({
    section,
    participants,
    metrics,
    filters,
    election,
    serverNow,
    refreshIntervalSeconds,
}: {
    section: string;
    participants: PaginatedParticipation | null;
    metrics?: ParticipationMetrics;
    filters?: ParticipationFilters;
    election?: ElectionInfo;
    serverNow?: string;
    refreshIntervalSeconds: number;
}) {
    usePoll(Math.max(1, refreshIntervalSeconds) * 1000, { only: ['participants', 'metrics', 'election', 'serverNow', 'refreshIntervalSeconds'] }, { keepAlive: true });

    const [search, setSearch] = useState(filters?.q ?? '');
    const [clockNow, setClockNow] = useState(() => {
        const timestamp = Date.parse(serverNow ?? '');

        return Number.isFinite(timestamp) ? timestamp : Date.now();
    });
    const currentFilters = {
        q: filters?.q ?? '',
        voting: filters?.voting ?? 'all',
        perPage: filters?.perPage ?? 10,
    };
    const eligible = metrics?.eligible ?? 0;
    const voted = metrics?.voted ?? 0;
    const notVoted = metrics?.notVoted ?? 0;
    const turnout = metrics?.turnout ?? 0;
    const voters = participants?.data ?? [];
    const timezone = election?.timezone ?? 'Africa/Lagos';
    const isSuspended = Boolean(election?.suspended);
    const nowMilliseconds = clockNow;
    const opensAtMilliseconds = election?.opensAt ? new Date(election.opensAt).getTime() : Number.NaN;
    const closesAtMilliseconds = election?.closesAt ? new Date(election.closesAt).getTime() : Number.NaN;
    const isScheduled = Number.isFinite(nowMilliseconds)
        && Number.isFinite(opensAtMilliseconds)
        && opensAtMilliseconds > nowMilliseconds;
    const isExpired = Number.isFinite(nowMilliseconds)
        && Number.isFinite(closesAtMilliseconds)
        && closesAtMilliseconds <= nowMilliseconds;
    const isClosed = election?.lifecycle === 'closed' || isExpired;
    const isOpen = election?.lifecycle === 'open' && !isSuspended && !isScheduled && !isExpired;
    const stage = isSuspended
        ? { label: 'Poll suspended', className: 'is-suspended' }
        : isOpen
            ? { label: 'Poll in progress', className: 'is-open' }
            : isClosed
                ? { label: 'Poll closed', className: 'is-closed' }
                : isScheduled
                    ? { label: 'Poll scheduled', className: 'is-draft' }
                    : { label: 'Poll not started', className: 'is-draft' };
    const remainingTime = isOpen ? formatRemainingTime(election?.closesAt, clockNow) : null;

    useEffect(() => {
        setSearch(currentFilters.q);
    }, [currentFilters.q]);

    useEffect(() => {
        const serverTimestamp = Date.parse(serverNow ?? '');
        const clientTimestamp = Date.now();
        const initialTimestamp = Number.isFinite(serverTimestamp) ? serverTimestamp : clientTimestamp;
        const updateClock = () => setClockNow(initialTimestamp + Date.now() - clientTimestamp);

        updateClock();
        const interval = window.setInterval(updateClock, 1000);

        return () => window.clearInterval(interval);
    }, [serverNow]);

    const queryParticipation = (next: Partial<ParticipationFilters>) => {
        router.get(appPath('/admin/participation'), {
            ...currentFilters,
            q: search,
            ...next,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        queryParticipation({ q: search });
    };

    const refresh = () => {
        router.reload({ only: ['participants', 'metrics', 'election', 'serverNow'] });
    };

    return (
        <AdminLayout section={section}>
            <div className="participation-heading">
                <div>
                    <h2>Participation</h2>
                    <p>Track eligible voters and submitted ballots during the election.</p>
                </div>
                <div className="participation-heading-status">
                    <span className={`participation-stage ${stage.className}`}>
                        <span aria-hidden="true" />
                        {stage.label}
                    </span>
                    <span className="participation-updated">
                        <Activity aria-hidden="true" />
                        Updated {formatTime(serverNow, timezone)} {timezone === 'Africa/Lagos' ? 'WAT' : timezone} · register refreshes every {refreshIntervalSeconds} sec
                    </span>
                </div>
            </div>

            <div className="participation-metrics">
                <ParticipationMetric icon={<Users />} label="Eligible voters" value={eligible} />
                <ParticipationMetric icon={<Check />} label="Voted" value={voted} />
                <ParticipationMetric icon={<Clock3 />} label="Not yet voted" value={notVoted} />
                <ParticipationMetric icon={<Activity />} label="Turnout" value={`${turnout}%`} />
            </div>

            <div className="participation-dashboard-grid">
                <section className="admin-card participation-register" aria-labelledby="participation-register-title">
                    <div className="participation-register-heading">
                        <div>
                            <h3 id="participation-register-title">Participation register</h3>
                            <p>Only eligible voters are listed. Ballot selections are never shown here.</p>
                        </div>
                        <span className="participation-count">{eligible.toLocaleString()} eligible</span>
                    </div>

                    <div className="participation-filters">
                        <form className="participation-search" onSubmit={submitSearch}>
                            <Search aria-hidden="true" />
                            <label className="sr-only" htmlFor="participation-search">Search eligible voters</label>
                            <input
                                id="participation-search"
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.currentTarget.value)}
                                placeholder="Search name, email or member ID"
                            />
                        </form>
                        <label className="participation-filter">
                            <span className="sr-only">Filter by voting status</span>
                            <select
                                value={currentFilters.voting}
                                onChange={(event) => queryParticipation({ voting: event.currentTarget.value })}
                            >
                                <option value="all">All voting status</option>
                                <option value="voted">Voted</option>
                                <option value="not_voted">Not voted</option>
                            </select>
                        </label>
                        <button className="participation-refresh" type="button" onClick={refresh}>
                            <RefreshCw aria-hidden="true" />
                            Refresh
                        </button>
                    </div>

                    <div className="participation-desktop-table">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Member</th>
                                    <th scope="col">Specialty</th>
                                    <th scope="col">Voting status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {voters.map((voter) => (
                                    <tr key={voter.id}>
                                        <td>
                                            <div className="participation-identity">
                                                <span className="participation-avatar" aria-hidden="true">{initials(voter.name)}</span>
                                                <span><strong>{voter.name}</strong><small>{voter.email}</small></span>
                                            </div>
                                        </td>
                                        <td>{voter.specialty || '—'}</td>
                                        <td><ParticipationStatus status={voter.votingStatus} /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {voters.length === 0 && <ParticipationEmpty eligible={eligible} />}
                    </div>

                    <div className="participation-mobile-list">
                        {voters.map((voter) => (
                            <article className="participation-mobile-card" key={voter.id}>
                                <div className="participation-mobile-identity">
                                    <span className="participation-avatar" aria-hidden="true">{initials(voter.name)}</span>
                                    <span><strong>{voter.name}</strong><small>{voter.email}</small></span>
                                </div>
                                <div className="participation-mobile-details">
                                    <span>Specialty</span>
                                    <strong>{voter.specialty || 'Not specified'}</strong>
                                </div>
                                <div className="participation-mobile-details">
                                    <span>Voting status</span>
                                    <ParticipationStatus status={voter.votingStatus} />
                                </div>
                            </article>
                        ))}
                        {voters.length === 0 && <ParticipationEmpty eligible={eligible} />}
                    </div>

                    <div className="participation-pagination">
                        <span>
                            Showing {participants?.from ?? 0}–{participants?.to ?? 0} of {participants?.total ?? 0} eligible voters
                        </span>
                        <label>
                            Rows per page
                            <select
                                value={currentFilters.perPage}
                                onChange={(event) => queryParticipation({ perPage: Number(event.currentTarget.value) })}
                            >
                                {[5, 10, 25, 50].map((size) => <option value={size} key={size}>{size}</option>)}
                            </select>
                        </label>
                        <nav aria-label="Participation register pages">
                            {participants?.prev_page_url
                                ? <Link href={participants.prev_page_url} preserveScroll aria-label="Previous page"><ChevronLeft /></Link>
                                : <span className="disabled"><ChevronLeft aria-hidden="true" /></span>}
                            <span className="participation-page-number">
                                Page {participants?.current_page ?? 1} of {participants?.last_page ?? 1}
                            </span>
                            {participants?.next_page_url
                                ? <Link href={participants.next_page_url} preserveScroll aria-label="Next page"><ChevronRight /></Link>
                                : <span className="disabled"><ChevronRight aria-hidden="true" /></span>}
                        </nav>
                    </div>
                </section>

                <section className="admin-card participation-poll-card" aria-labelledby="participation-poll-title">
                    <div className="participation-card-heading">
                        <CalendarDays aria-hidden="true" />
                        <div><span>Election schedule</span><h3 id="participation-poll-title">{election?.title ?? 'Election schedule'}</h3></div>
                    </div>
                    <div className="participation-schedule">
                        <div><span>Opens</span><strong>{formatDateTime(election?.opensAt, timezone)}</strong></div>
                        <div><span>Closes</span><strong>{formatDateTime(election?.closesAt, timezone)}</strong></div>
                    </div>
                    <div className="participation-countdown">
                        <Clock3 aria-hidden="true" />
                        <div>
                            <span>{isOpen ? 'Time remaining' : 'Poll status'}</span>
                            <strong>{isOpen ? remainingTime ?? 'Closing time unavailable' : stage.label}</strong>
                        </div>
                    </div>
                </section>

                <section className="admin-card participation-privacy-card" aria-labelledby="participation-privacy-title">
                    <LockKeyhole aria-hidden="true" />
                    <div>
                        <h3 id="participation-privacy-title">Ballot privacy</h3>
                        <p>This register records whether a ballot was submitted, not how anyone voted. Individual selections remain private.</p>
                    </div>
                </section>

                <div className="participation-lock-notice" role="note">
                    <LockKeyhole aria-hidden="true" />
                    <span><strong>Read-only register.</strong> Participation status is recorded automatically from submitted ballots and cannot be changed here.</span>
                </div>
            </div>
        </AdminLayout>
    );
}

function ParticipationMetric({ icon, label, value }: { icon: ReactNode; label: string; value: string | number }) {
    return (
        <div className="participation-metric">
            <span className="participation-metric-icon">{icon}</span>
            <span className="participation-metric-copy"><span>{label}</span><strong>{typeof value === 'number' ? value.toLocaleString() : value}</strong></span>
        </div>
    );
}

function ParticipationStatus({ status }: { status: ParticipationRow['votingStatus'] }) {
    return (
        <span className={`participation-status ${status === 'voted' ? 'is-voted' : 'is-not-voted'}`}>
            {status === 'voted' ? 'Voted' : 'Not voted'}
        </span>
    );
}

function ParticipationEmpty({ eligible }: { eligible: number }) {
    return (
        <div className="participation-empty">
            <Users aria-hidden="true" />
            <strong>{eligible === 0 ? 'No eligible voters yet' : 'No members match these filters'}</strong>
            <span>{eligible === 0 ? 'Eligible members will appear here once they are enrolled for this election.' : 'Try a different search or voting-status filter.'}</span>
        </div>
    );
}

function initials(name: string): string {
    return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || '?';
}

function formatDateTime(value: string | null | undefined, timezone: string): string {
    if (!value) {
        return 'Not scheduled';
    }

    const date = new Date(value);
    if (!Number.isFinite(date.getTime())) {
        return 'Schedule unavailable';
    }

    return new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(date);
}

function formatTime(value: string | undefined, timezone: string): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);
    if (!Number.isFinite(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        timeZone: timezone,
    }).format(date);
}

function formatRemainingTime(closesAt: string | null | undefined, nowMilliseconds: number): string | null {
    if (!closesAt || !Number.isFinite(nowMilliseconds)) {
        return null;
    }

    const closingTimestamp = new Date(closesAt).getTime();
    if (!Number.isFinite(closingTimestamp)) {
        return null;
    }

    const remainingSeconds = Math.max(0, Math.ceil((closingTimestamp - nowMilliseconds) / 1000));
    const hours = Math.floor(remainingSeconds / 3600);
    const minutes = Math.floor((remainingSeconds % 3600) / 60);
    const seconds = remainingSeconds % 60;

    return `${String(hours).padStart(2, '0')}h ${String(minutes).padStart(2, '0')}m ${String(seconds).padStart(2, '0')}s`;
}

function PositionsSection({
    section,
    rows,
    election,
    admin,
    management,
}: {
    section: string;
    rows: unknown[];
    election?: ElectionInfo;
    admin?: { role?: string } | null;
    management: PositionsManagement;
}) {
    const positions = rows.filter(isPositionRow).sort((left, right) => left.display_order - right.display_order);
    const includedPositions = positions.filter((position) => position.included);
    const approvedCandidates = includedPositions.reduce((total, position) => total + position.approved_candidates_count, 0);
    const emptyIncludedPositions = includedPositions.filter((position) => position.approved_candidates_count === 0);
    const [inclusionProcessingId, setInclusionProcessingId] = useState<string | null>(null);
    const [inclusionError, setInclusionError] = useState('');
    const canToggleInclusion = management.canManage && !management.locked;
    const toggleInclusion = (position: PositionRow) => {
        setInclusionError('');
        setInclusionProcessingId(position.id);
        router.patch(appPath(`/admin/positions/${position.id}/inclusion`), { included: !position.included }, {
            preserveScroll: true,
            onError: (errors) => setInclusionError(errors.included ?? errors.position ?? 'The position could not be updated.'),
            onFinish: () => setInclusionProcessingId(null),
        });
    };
    const [scopeProcessingId, setScopeProcessingId] = useState<string | null>(null);
    const toggleScope = (position: PositionRow) => {
        setInclusionError('');
        setScopeProcessingId(position.id);
        const nextScope = (position.voting_scope ?? 'general') === 'house_officers_only' ? 'general' : 'house_officers_only';
        router.patch(appPath(`/admin/positions/${position.id}/scope`), { voting_scope: nextScope }, {
            preserveScroll: true,
            onError: (errors) => setInclusionError(errors.voting_scope ?? errors.position ?? 'The position could not be updated.'),
            onFinish: () => setScopeProcessingId(null),
        });
    };
    const totalCandidates = positions.reduce((total, position) => total + position.candidates_count, 0);
    const pendingCandidates = totalCandidates - approvedCandidates;
    const [search, setSearch] = useState('');
    const [candidateFilter, setCandidateFilter] = useState('all');
    const [sortOrder, setSortOrder] = useState('ballot');
    const [expandedPositionId, setExpandedPositionId] = useState<string | null>(null);
    const [mobilePage, setMobilePage] = useState(1);
    const positionsLocked = management.locked || election?.lifecycle === 'open' || election?.lifecycle === 'closed';
    const electionStage = election?.status === 'scheduled'
        ? { label: 'Poll scheduled', className: 'is-draft' }
        : election?.status === 'open'
            ? { label: 'Poll in progress', className: 'is-open' }
            : election?.status === 'closed'
                ? { label: 'Poll closed', className: 'is-closed' }
                : election?.status === 'suspended'
                    ? { label: 'Poll suspended', className: 'is-closed' }
                    : election?.lifecycle === 'open'
                        ? { label: 'Poll in progress', className: 'is-open' }
                        : election?.lifecycle === 'closed'
                            ? { label: 'Poll closed', className: 'is-closed' }
                            : { label: 'Draft · Not scheduled', className: 'is-draft' };
    const filteredPositions = positions
        .filter((position) => position.name.toLowerCase().includes(search.trim().toLowerCase()))
        .filter((position) => {
            if (candidateFilter === 'has_candidates') {
                return position.candidates_count > 0;
            }

            if (candidateFilter === 'needs_review') {
                return position.candidates_count > position.approved_candidates_count;
            }

            if (candidateFilter === 'no_candidates') {
                return position.candidates_count === 0;
            }

            return true;
        })
        .sort((left, right) => {
            if (sortOrder === 'most_candidates') {
                return right.candidates_count - left.candidates_count || left.display_order - right.display_order;
            }

            if (sortOrder === 'name') {
                return left.name.localeCompare(right.name);
            }

            return left.display_order - right.display_order;
        });
    const mobilePageCount = Math.max(1, Math.ceil(filteredPositions.length / 4));
    const visibleMobilePositions = filteredPositions.slice((mobilePage - 1) * 4, mobilePage * 4);
    const mobilePageStart = filteredPositions.length > 0 ? (mobilePage - 1) * 4 + 1 : 0;
    const mobilePageEnd = Math.min(mobilePage * 4, filteredPositions.length);

    return (
        <AdminLayout section={section}>
            <div className="positions-heading">
                <div>
                    <h2>Positions</h2>
                    <p>Review the ballot order and candidate readiness for each position.</p>
                </div>
                <div className="positions-heading-status">
                    <span className={`positions-stage ${electionStage.className}`}>
                        <span aria-hidden="true" />
                        {electionStage.label}
                    </span>
                </div>
            </div>

            <div className="positions-metrics">
                <PositionMetric icon={<BriefcaseBusiness />} label="Ballot positions" value={positions.length} />
                <PositionMetric icon={<Users />} label="Candidate profiles" value={totalCandidates} />
                <PositionMetric icon={<ShieldCheck />} label="Approved candidates" value={approvedCandidates} />
                <PositionMetric icon={<Clock3 />} label="Pending review" value={pendingCandidates} />
            </div>

            <div className="positions-dashboard-grid">
                <section className="admin-card positions-register-card" aria-labelledby="positions-register-title">
                <div className="positions-register-heading">
                    <div>
                        <h3 id="positions-register-title">Position register</h3>
                        <p><ShieldCheck aria-hidden="true" /> Review the order and candidate readiness for each ballot position.</p>
                    </div>
                    <span className="positions-count">{positions.length} {positions.length === 1 ? 'position' : 'positions'}</span>
                </div>

                {inclusionError && <p className="positions-inclusion-error" role="alert">{inclusionError}</p>}
                {emptyIncludedPositions.length > 0 && (
                    <p className="positions-readiness-warning" role="status">
                        <Info aria-hidden="true" />
                        <span>
                            {emptyIncludedPositions.map((position) => position.name).join(', ')} {emptyIncludedPositions.length === 1 ? 'has' : 'have'} no approved candidate.
                            {' '}Approve a candidate or exclude the position before the election can be scheduled.
                        </span>
                    </p>
                )}

                <div className="positions-filters">
                    <label className="positions-search">
                        <Search aria-hidden="true" />
                        <span className="sr-only">Search positions</span>
                        <input
                            type="search"
                            value={search}
                            onChange={(event) => {
                                setSearch(event.currentTarget.value);
                                setMobilePage(1);
                            }}
                            placeholder="Search position name"
                        />
                    </label>
                    <label className="positions-filter">
                        <span className="sr-only">Filter by candidate status</span>
                        <select
                            value={candidateFilter}
                            onChange={(event) => {
                                setCandidateFilter(event.currentTarget.value);
                                setMobilePage(1);
                            }}
                        >
                            <option value="all">All positions</option>
                            <option value="has_candidates">Has candidates</option>
                            <option value="needs_review">Pending review</option>
                            <option value="no_candidates">No candidates</option>
                        </select>
                    </label>
                    <label className="positions-filter positions-sort-filter">
                        <span className="sr-only">Sort positions</span>
                        <select
                            value={sortOrder}
                            onChange={(event) => {
                                setSortOrder(event.currentTarget.value);
                                setMobilePage(1);
                            }}
                        >
                            <option value="ballot">Ballot order</option>
                            <option value="most_candidates">Most candidates</option>
                            <option value="name">Position name</option>
                        </select>
                    </label>
                </div>

                <div className="positions-mobile-summary">
                    <strong>{filteredPositions.length} {filteredPositions.length === 1 ? 'position' : 'positions'}</strong>
                    <span>Sorted by {sortOrder === 'most_candidates' ? 'candidate count' : sortOrder === 'name' ? 'name' : 'ballot order'}</span>
                </div>

                {filteredPositions.length > 0 ? (
                    <>
                        <div className="positions-table-wrap">
                            <table className="positions-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Order</th>
                                        <th scope="col">Position</th>
                                        <th scope="col">Candidates</th>
                                        <th scope="col">Approved</th>
                                        <th scope="col">Voting method</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Details</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filteredPositions.map((position) => {
                                        const status = positionStatus(position);
                                        const isExpanded = expandedPositionId === position.id;

                                        return (
                                            <Fragment key={position.id}>
                                                <tr className={isExpanded ? 'selected' : ''}>
                                                    <td><span className="positions-order">{position.display_order}</span></td>
                                                    <th scope="row" className="positions-name">{position.name}</th>
                                                    <td>{position.candidates_count}</td>
                                                    <td>{position.approved_candidates_count}</td>
                                                    <td><span className="positions-method">{votingMethodLabel(position)}</span></td>
                                                    <td><span className={`positions-status ${status.className}`}>{status.label}</span></td>
                                                    <td>
                                                        <div className="positions-row-actions">
                                                            <button
                                                                type="button"
                                                                className="positions-edit-link"
                                                                aria-expanded={isExpanded}
                                                                onClick={() => setExpandedPositionId(isExpanded ? null : position.id)}
                                                            >
                                                                {isExpanded ? 'Hide details' : 'View details'}
                                                            </button>
                                                            {canToggleInclusion && (
                                                                <PositionInclusionButton
                                                                    position={position}
                                                                    processing={inclusionProcessingId === position.id}
                                                                    onToggle={() => toggleInclusion(position)}
                                                                />
                                                            )}
                                                            {canToggleInclusion && position.included && (
                                                                <PositionScopeButton
                                                                    position={position}
                                                                    processing={scopeProcessingId === position.id}
                                                                    onToggle={() => toggleScope(position)}
                                                                />
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                                {isExpanded && (
                                                    <tr className="positions-details-row">
                                                        <td colSpan={7}><PositionDetails position={position} /></td>
                                                    </tr>
                                                )}
                                            </Fragment>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div className="positions-mobile-list">
                            {visibleMobilePositions.map((position) => {
                                const status = positionStatus(position);
                                const isExpanded = expandedPositionId === position.id;

                                return (
                                    <article className="positions-mobile-card" key={position.id}>
                                        <div className="positions-mobile-card-heading">
                                            <span className="positions-order">{position.display_order}</span>
                                            <div>
                                                <strong>{position.name}</strong>
                                                <span>{position.candidates_count} candidates · {position.approved_candidates_count} approved</span>
                                            </div>
                                            <span className={`positions-status ${status.className}`}>{status.label}</span>
                                        </div>
                                        <div className="positions-mobile-card-meta">
                                            <span>Voting method</span>
                                            <strong>{votingMethodLabel(position)}</strong>
                                        </div>
                                        <div className="positions-mobile-card-meta">
                                            <span>Who votes</span>
                                            <strong>{votingScopeLabel(position)}</strong>
                                        </div>
                                        <button
                                            type="button"
                                            className="positions-details-button"
                                            aria-expanded={isExpanded}
                                            onClick={() => setExpandedPositionId(isExpanded ? null : position.id)}
                                        >
                                            {isExpanded ? 'Hide details' : 'View details'}
                                        </button>
                                        {canToggleInclusion && (
                                            <PositionInclusionButton
                                                position={position}
                                                processing={inclusionProcessingId === position.id}
                                                onToggle={() => toggleInclusion(position)}
                                            />
                                        )}
                                        {canToggleInclusion && position.included && (
                                            <PositionScopeButton
                                                position={position}
                                                processing={scopeProcessingId === position.id}
                                                onToggle={() => toggleScope(position)}
                                            />
                                        )}
                                        {isExpanded && <PositionDetails position={position} />}
                                    </article>
                                );
                            })}
                        </div>
                        {filteredPositions.length > 0 && (
                            <nav className="positions-mobile-pagination" aria-label="Position pages">
                                <span>Showing {mobilePageStart}–{mobilePageEnd} of {filteredPositions.length} positions</span>
                                <div>
                                    <button
                                        type="button"
                                        className="positions-page-button"
                                        aria-label="Previous page"
                                        disabled={mobilePage === 1}
                                        onClick={() => setMobilePage((page) => page - 1)}
                                    >
                                        <ChevronLeft aria-hidden="true" />
                                    </button>
                                    <span>Page {mobilePage} of {mobilePageCount}</span>
                                    <button
                                        type="button"
                                        className="positions-page-button"
                                        aria-label="Next page"
                                        disabled={mobilePage === mobilePageCount}
                                        onClick={() => setMobilePage((page) => page + 1)}
                                    >
                                        <ChevronRight aria-hidden="true" />
                                    </button>
                                </div>
                            </nav>
                        )}
                    </>
                ) : (
                    <div className="positions-empty" role="status">
                        <BriefcaseBusiness aria-hidden="true" />
                        <strong>{positions.length === 0 ? 'No positions have been added' : 'No matching positions'}</strong>
                        <span>
                            {positions.length === 0
                                ? 'Positions will appear here once they are added to the election.'
                                : 'Try a different search or candidate-status filter.'}
                        </span>
                    </div>
                )}

                <div className="positions-register-footer">
                    <span>Showing {filteredPositions.length} of {positions.length} {positions.length === 1 ? 'position' : 'positions'}</span>
                    <span>{sortOrder === 'most_candidates' ? 'Ordered by candidate count' : sortOrder === 'name' ? 'Ordered by position name' : 'Ordered by ballot sequence'}</span>
                </div>
                </section>

                <aside className="positions-sidebar" aria-label="Ballot overview">
                    <section className="admin-card positions-ballot-summary" aria-labelledby="positions-ballot-title">
                        <h3 id="positions-ballot-title">Ballot readiness</h3>
                        <div className="positions-ballot-included">
                            <Users aria-hidden="true" />
                            <div>
                                <strong>Included in ballot</strong>
                                <span>
                                    {includedPositions.length} {includedPositions.length === 1 ? 'position' : 'positions'} · {approvedCandidates} approved {approvedCandidates === 1 ? 'candidate' : 'candidates'}
                                    {positions.length > includedPositions.length && ` · ${positions.length - includedPositions.length} excluded`}
                                </span>
                            </div>
                        </div>
                        <div className="positions-ballot-review">
                            {pendingCandidates > 0 ? (
                                <Link href={appPath('/admin/candidates')}>
                                    {pendingCandidates} {pendingCandidates === 1 ? 'candidate' : 'candidates'} pending review
                                    <ChevronRight aria-hidden="true" />
                                </Link>
                            ) : (
                                <span className="positions-all-reviewed"><ShieldCheck aria-hidden="true" /> All candidates reviewed</span>
                            )}
                            <p>{pendingCandidates > 0 ? 'Pending candidates are excluded until approved.' : 'Approved candidates are ready for the ballot.'}</p>
                        </div>
                    </section>

                    <section className="admin-card positions-rules-card" aria-labelledby="positions-rules-title">
                        <h3 id="positions-rules-title">Ballot rules</h3>
                        <div className="positions-rule">
                            <ShieldCheck aria-hidden="true" />
                            <span>Voters choose one candidate where two or more are approved.</span>
                        </div>
                        <div className="positions-rule">
                            <Check aria-hidden="true" />
                            <span>Where only one candidate is approved, voters vote Yes or No, or abstain.</span>
                        </div>
                        <div className="positions-rule">
                            <LockKeyhole aria-hidden="true" />
                            <span>{positionsLocked ? 'Position names and order cannot change after voting starts.' : 'Position names and order lock when voting begins.'}</span>
                        </div>
                        {admin?.role === 'super_admin' && (
                            <Link href={appPath('/admin/election-settings')} className="positions-settings-link">
                                Election settings <ChevronRight aria-hidden="true" />
                            </Link>
                        )}
                    </section>
                </aside>

                <div className="positions-lock-notice">
                    <LockKeyhole aria-hidden="true" />
                    <span>
                        {positionsLocked
                            ? 'Position names and ballot order cannot change after voting starts.'
                            : canToggleInclusion
                                ? 'Positions can be included or excluded until voting starts. Names and ballot order are read-only here.'
                                : 'Position details are read-only here.'}
                    </span>
                </div>
            </div>
        </AdminLayout>
    );
}

function PositionDetails({ position }: { position: PositionRow }) {
    return (
        <div className="positions-details">
            <h4>{position.name} details</h4>
            <div><span>Ballot order</span><strong>{position.display_order}</strong></div>
            <div><span>Candidates</span><strong>{position.candidates_count}</strong></div>
            <div><span>Approved candidates</span><strong>{position.approved_candidates_count}</strong></div>
            <div><span>Voting method</span><strong>{votingMethodLabel(position)}</strong></div>
            <p><Info aria-hidden="true" /> Position names and ballot order are read-only in this view.</p>
        </div>
    );
}

function PositionMetric({ icon, label, value }: { icon: React.ReactNode; label: string; value: number }) {
    return (
        <section className="positions-metric">
            <span className="positions-metric-icon">{icon}</span>
            <div><span>{label}</span><strong>{value}</strong></div>
        </section>
    );
}

function votingMethodLabel(position: PositionRow): string {
    if (!position.included) {
        return 'Excluded from ballot';
    }

    if (position.approved_candidates_count >= 2) {
        return 'Choose one candidate';
    }

    return position.approved_candidates_count === 1 ? 'Yes / No approval' : 'Needs an approved candidate';
}

function votingScopeLabel(position: PositionRow): string {
    return (position.voting_scope ?? 'general') === 'house_officers_only' ? 'House Officers only' : 'All members';
}

function PositionScopeButton({ position, processing, onToggle }: { position: PositionRow; processing: boolean; onToggle: () => void }) {
    const houseOfficersOnly = (position.voting_scope ?? 'general') === 'house_officers_only';

    return (
        <button
            type="button"
            className={`positions-scope-button ${houseOfficersOnly ? 'is-restricted' : 'is-general'}`}
            onClick={onToggle}
            disabled={processing}
            aria-label={houseOfficersOnly
                ? `Open ${position.name} to all members`
                : `Restrict ${position.name} to House Officers only`}
        >
            {processing ? 'Saving…' : houseOfficersOnly ? 'House Officers only' : 'All members'}
        </button>
    );
}

function PositionInclusionButton({ position, processing, onToggle }: { position: PositionRow; processing: boolean; onToggle: () => void }) {
    return (
        <button
            type="button"
            className={`positions-inclusion-button ${position.included ? 'is-included' : 'is-excluded'}`}
            onClick={onToggle}
            disabled={processing}
            aria-label={`${position.included ? 'Exclude' : 'Include'} ${position.name} ${position.included ? 'from' : 'on'} the ballot`}
        >
            {processing ? 'Saving…' : position.included ? 'Exclude' : 'Include'}
        </button>
    );
}

function positionStatus(position: PositionRow): { label: string; className: string } {
    if (!position.included) {
        return { label: 'Excluded', className: 'is-empty' };
    }

    if (position.candidates_count === 0) {
        return { label: 'No candidates', className: 'is-empty' };
    }

    if (position.approved_candidates_count === 0) {
        return { label: 'Pending review', className: 'is-pending' };
    }

    if (position.approved_candidates_count < position.candidates_count) {
        return { label: 'In review', className: 'is-pending' };
    }

    return { label: 'Ready', className: 'is-ready' };
}

function isPositionRow(row: unknown): row is PositionRow {
    if (typeof row !== 'object' || row === null) {
        return false;
    }

    const position = row as Record<string, unknown>;

    return typeof position.id === 'string'
        && typeof position.name === 'string'
        && typeof position.display_order === 'number'
        && typeof position.candidates_count === 'number'
        && typeof position.approved_candidates_count === 'number'
        && typeof position.included === 'boolean';
}

function DataList({ rows }: { rows: unknown[] }) {
    return (
        <div className="admin-record-list">
            {rows.slice(0, 25).map((row, index) => {
                const record = row as Record<string, unknown>;
                return (
                    <div className="admin-record" key={String(record.id || index)}>
                        <strong>{String(record.name || record.first_name || record.title || `Record ${index + 1}`)}</strong>
                        <span>{String(record.email || record.specialty || record.status || record.role || '')}</span>
                    </div>
                );
            })}
        </div>
    );
}

function sectionDescription(section: string) {
    const descriptions: Record<string, string> = {
        members: 'Search, eligibility and account setup.',
        positions: 'Manage ballot positions and selection rules.',
        candidates: 'Review profiles and ballot approval.',
        'election-settings': 'Configure the election schedule and access rules.',
        participation: 'Read-only voter participation register.',
        results: 'Published aggregate election results and reports.',
        // 'voter-support': 'Member recovery requests and support activity.',
        'admin-access': 'Administrator roles, MFA and sessions.',
        'settings-audit': 'General security settings and read-only audit records.',
    };
    return descriptions[section] || 'Administration tools.';
}

