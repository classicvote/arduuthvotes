import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Check, ChevronDown, ChevronLeft, ChevronRight, Download, LockKeyhole,
    Pencil, Search, Trash2, UserPlus, UserRound, UserRoundX, Users, Vote, X,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import AdminLayout from '../../layouts/AdminLayout';
import { appPath } from '../../utils/appPath';

type Member = {
    id: number;
    firstName: string;
    lastName: string;
    email: string;
    memberId: string | null;
    specialty: string | null;
    memberType: 'member' | 'house_officer' | null;
    memberTypeLabel: string | null;
    emailPending: boolean;
    eligible: boolean;
    votingStatus: 'voted' | 'not_voted';
    canDelete: boolean;
    canEditEmail: boolean;
    deleteBlockReason: string | null;
};

type PageLink = { url: string | null; label: string; active: boolean };
type PaginatedMembers = {
    data: Member[];
    links: PageLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

type ImportRow = {
    first_name: string;
    last_name: string;
    email: string;
    member_id: string;
    specialty: string | null;
    existing: boolean;
    rowNumber: number;
};

type ImportPreview = {
    token: string;
    rows: ImportRow[];
    errors: { row: number; message: string }[];
    duplicateCount: number;
};

type Props = {
    members: PaginatedMembers;
    metrics: { enrolled: number; eligible: number; ineligible: number; voted: number };
    filters: { q: string; eligibility: string; voting: string; category: string; perPage: number };
    importPreview: ImportPreview | null;
    importResult: { created: number; updated: number } | null;
    electionOpen: boolean;
    canManageIdentity: boolean;
    memberMessage: string | null;
};

export default function Members({ members, metrics, filters, importPreview, importResult, electionOpen, canManageIdentity, memberMessage }: Props) {
    const [search, setSearch] = useState(filters.q);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [eligibilityMenuOpen, setEligibilityMenuOpen] = useState(false);
    const [editingMember, setEditingMember] = useState<Member | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Member | null>(null);
    const [deleteError, setDeleteError] = useState('');
    const deleteDialog = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const dialog = deleteDialog.current;
        if (!dialog) return;
        if (deleteTarget && !dialog.open) dialog.showModal();
        if (!deleteTarget && dialog.open) dialog.close();
    }, [deleteTarget]);
    const [addingMember, setAddingMember] = useState(false);
    const addMemberButton = useRef<HTMLButtonElement>(null);
    const importDialog = useRef<HTMLDialogElement>(null);
    const { props } = usePage();
    const errors = props.errors as Record<string, string> | undefined;

    useEffect(() => {
        const dialog = importDialog.current;
        if (!dialog) return;
        if (importPreview && !dialog.open) dialog.showModal();
        if (!importPreview && dialog.open) dialog.close();
    }, [importPreview]);

    const queryMembers = (next: Partial<Props['filters']>) => {
        router.get(appPath('/admin/members'), { ...filters, ...next }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        queryMembers({ q: search });
    };

    const closeAddMember = () => {
        setAddingMember(false);
        addMemberButton.current?.focus();
    };

    const toggleMember = (id: number) => {
        setSelectedIds((current) => current.includes(id) ? current.filter((value) => value !== id) : [...current, id]);
    };

    const selectCurrentPage = () => {
        const currentPageIds = members.data.map((member) => member.id);
        const allSelected = currentPageIds.every((id) => selectedIds.includes(id));
        setSelectedIds((current) => allSelected
            ? current.filter((id) => !currentPageIds.includes(id))
            : [...new Set([...current, ...currentPageIds])]);
    };

    const setEligibility = (eligible: boolean) => {
        router.post(appPath('/admin/members/eligibility'), {
            user_ids: selectedIds,
            eligible,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedIds([]);
                setEligibilityMenuOpen(false);
            },
        });
    };

    const deleteMember = (member: Member) => {
        if (deletingId !== null) return;
        setDeleteError('');
        setDeleteTarget(member);
    };

    const confirmDelete = () => {
        if (!deleteTarget?.canDelete || deletingId !== null) return;
        const id = deleteTarget.id;
        setDeletingId(id);
        setDeleteError('');
        router.delete(appPath(`/admin/members/${id}`), {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedIds((ids) => ids.filter((value) => value !== id));
                setDeleteTarget(null);
            },
            onError: (errors) => setDeleteError(errors.member || 'Deletion failed. Refresh the register and try again.'),
            onFinish: () => setDeletingId(null),
        });
    };

    return (
        <AdminLayout section="members">
            <div className="members-heading">
                <div>
                    <h2>Members</h2>
                    <p>Manage the voter register and eligibility.</p>
                </div>
                <div className="members-heading-actions">
                    <button
                        ref={addMemberButton}
                        type="button"
                        className="members-upload-button"
                        onClick={() => setAddingMember(true)}
                        aria-haspopup="dialog"
                    >
                        <UserPlus aria-hidden="true" />
                        <span>Add Member</span>
                    </button>
                    <a className="members-template-button" href={appPath('/admin/members/export')}>
                        <Download aria-hidden="true" /> Download list
                    </a>
                </div>
            </div>

            {memberMessage && <p className="members-feedback success" role="status">{memberMessage}</p>}
            {errors?.member && <p className="members-feedback error" role="alert">{errors.member}</p>}
            {importResult && (
                <p className="members-feedback success" role="status">
                    Import complete: {importResult.created} added, {importResult.updated} existing member records updated.
                </p>
            )}
            {electionOpen && <span className="members-poll-lock">Eligibility is locked while the poll is open.</span>}
            {errors?.file && <p className="members-feedback error" role="alert">{errors.file}</p>}
            {errors?.eligible && <p className="members-feedback error" role="alert">{errors.eligible}</p>}
            {errors?.user_ids && <p className="members-feedback error" role="alert">{errors.user_ids}</p>}
            {errors?.token && <p className="members-feedback error" role="alert">{errors.token}</p>}
            {errors?.member && <p className="members-feedback error" role="alert">{errors.member}</p>}

            <div className="members-metrics">
                <Metric icon={<Users />} label="Members enrolled" value={metrics.enrolled} />
                <Metric icon={<UserRound />} label="Eligible voters" value={metrics.eligible} />
                <Metric icon={<UserRoundX />} label="Ineligible members" value={metrics.ineligible} />
                <Metric icon={<Vote />} label="Voted" value={metrics.voted} />
            </div>

            <section className="admin-card members-register">
                <h3>Member register</h3>
                <p className="members-register-note"><LockKeyhole aria-hidden="true" /> Voting status updates automatically.</p>

                <div className="members-filters">
                    <form className="members-search" onSubmit={submitSearch}>
                        <Search aria-hidden="true" />
                        <label className="sr-only" htmlFor="member-search">Search name, email or member ID</label>
                        <input id="member-search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search name or email" />
                    </form>
                    <label>
                        <span className="sr-only">Category filter</span>
                        <select value={filters.category} onChange={(event) => queryMembers({ category: event.target.value })}>
                            <option value="all">All categories</option>
                            <option value="member">Members</option>
                            <option value="house_officer">House Officers</option>
                            <option value="none">No category</option>
                        </select>
                    </label>
                    <label>
                        <span className="sr-only">Eligibility filter</span>
                        <select value={filters.eligibility} onChange={(event) => queryMembers({ eligibility: event.target.value })}>
                            <option value="all">All eligibility</option>
                            <option value="eligible">Eligible</option>
                            <option value="ineligible">Ineligible</option>
                        </select>
                    </label>
                    <label>
                        <span className="sr-only">Voting status filter</span>
                        <select value={filters.voting} onChange={(event) => queryMembers({ voting: event.target.value })}>
                            <option value="all">All voting status</option>
                            <option value="voted">Voted</option>
                            <option value="not_voted">Not voted</option>
                        </select>
                    </label>
                </div>

                <div className="members-selection-summary">
                    <strong>{selectedIds.length ? `${selectedIds.length} members selected` : `${members.total} members`}</strong>
                    <label className="members-select-page">
                        <input
                            type="checkbox"
                            checked={members.data.length > 0 && members.data.every((member) => selectedIds.includes(member.id))}
                            onChange={selectCurrentPage}
                            aria-label="Select all members on this page"
                        />
                        Select page
                    </label>
                    {selectedIds.length > 0 && !electionOpen && (
                        <div className="members-eligibility-action">
                            <button type="button" className="members-set-eligibility" onClick={() => setEligibilityMenuOpen((open) => !open)} aria-expanded={eligibilityMenuOpen}>
                                Set eligibility <ChevronDown aria-hidden="true" />
                            </button>
                            {eligibilityMenuOpen && (
                                <div className="members-eligibility-menu">
                                    <button type="button" onClick={() => setEligibility(true)}>Set eligible</button>
                                    <button type="button" onClick={() => setEligibility(false)}>Set ineligible</button>
                                </div>
                            )}
                        </div>
                    )}
                    {selectedIds.length > 0 && (
                        <button className="members-clear-selection" type="button" onClick={() => setSelectedIds([])}>Clear selection</button>
                    )}
                    {selectedIds.length > 0 && electionOpen && <span className="members-poll-lock">Eligibility locked during the poll.</span>}
                </div>

                <div className="members-desktop-table">
                    <table>
                        <thead>
                            <tr>
                                <th><span className="sr-only">Select member</span></th>
                                <th>Member</th>
                                <th>Specialty</th>
                                <th>Eligibility</th>
                                <th>Voting status</th>
                                <th className="members-actions-heading">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {members.data.map((member) => (
                                <tr key={member.id} className={selectedIds.includes(member.id) ? 'selected' : ''}>
                                    <td><MemberCheckbox member={member} checked={selectedIds.includes(member.id)} onChange={() => toggleMember(member.id)} /></td>
                                    <td><MemberIdentity member={member} /></td>
                                    <td>{member.specialty || '—'}</td>
                                    <td><StatusBadge kind={member.eligible ? 'eligible' : 'ineligible'} /></td>
                                    <td><StatusBadge kind={member.votingStatus} /></td>
                                    <td><MemberActions member={member} canDelete={canManageIdentity} busy={deletingId !== null} deleting={deletingId === member.id} onEdit={() => setEditingMember(member)} onDelete={() => deleteMember(member)} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {members.data.length === 0 && <div className="members-empty">No members match these filters.</div>}
                </div>

                <div className="members-mobile-list">
                    {members.data.map((member) => (
                        <article key={member.id} className={`members-mobile-card ${selectedIds.includes(member.id) ? 'selected' : ''}`}>
                            <div className="members-mobile-identity">
                                <MemberCheckbox member={member} checked={selectedIds.includes(member.id)} onChange={() => toggleMember(member.id)} />
                                <MemberIdentity member={member} />
                                <MemberActions member={member} canDelete={canManageIdentity} busy={deletingId !== null} deleting={deletingId === member.id} onEdit={() => setEditingMember(member)} onDelete={() => deleteMember(member)} compact />
                            </div>
                            <div className="members-mobile-details">
                                <div><span>Eligibility</span><StatusBadge kind={member.eligible ? 'eligible' : 'ineligible'} /></div>
                                <div><span>Voting status</span><StatusBadge kind={member.votingStatus} /></div>
                                {member.specialty && <div className="members-mobile-specialty">{member.specialty}</div>}
                            </div>
                        </article>
                    ))}
                    {members.data.length === 0 && <div className="members-empty">No members match these filters.</div>}
                </div>

                <div className="members-pagination">
                    <span>Showing {members.from ?? 0}–{members.to ?? 0} of {members.total} members</span>
                    <label>Rows per page
                        <select value={filters.perPage} onChange={(event) => queryMembers({ perPage: Number(event.target.value) })}>
                            {[5, 10, 25, 50].map((size) => <option value={size} key={size}>{size}</option>)}
                        </select>
                    </label>
                    <nav aria-label="Member register pages">
                        {members.links.filter((link) => ['&laquo; Previous', 'Next &raquo;'].includes(link.label) || /^\d+$/.test(link.label)).map((link) => (
                            link.url
                                ? <Link key={link.label} href={link.url} preserveScroll className={link.active ? 'active' : ''} aria-current={link.active ? 'page' : undefined}>
                                    {link.label.includes('Previous') ? <ChevronLeft aria-label="Previous page" /> : link.label.includes('Next') ? <ChevronRight aria-label="Next page" /> : link.label}
                                </Link>
                                : <span key={link.label} className="disabled">{link.label.includes('Previous') ? <ChevronLeft aria-hidden="true" /> : <ChevronRight aria-hidden="true" />}</span>
                        ))}
                    </nav>
                </div>
            </section>

            {selectedIds.length > 0 && (
                <div className="members-mobile-selection-bar">
                    <strong>{selectedIds.length} selected</strong>
                    <button type="button" className="members-set-eligibility" disabled={electionOpen} onClick={() => setEligibilityMenuOpen((open) => !open)} aria-expanded={eligibilityMenuOpen}>
                        Set eligibility <ChevronDown aria-hidden="true" />
                    </button>
                    {eligibilityMenuOpen && !electionOpen && (
                        <div className="members-eligibility-menu mobile">
                            <button type="button" onClick={() => setEligibility(true)}>Set eligible</button>
                            <button type="button" onClick={() => setEligibility(false)}>Set ineligible</button>
                        </div>
                    )}
                    <button type="button" className="members-clear-selection" onClick={() => setSelectedIds([])}>Clear</button>
                </div>
            )}

            <dialog ref={importDialog} className="members-import-dialog" aria-labelledby="members-import-title" onCancel={(event) => {
                event.preventDefault();
                router.post(appPath('/admin/members/import/cancel'));
            }}>
                {importPreview && (
                    <>
                        <div className="members-dialog-heading">
                            <div><h2 id="members-import-title">Review member import</h2><p>{importPreview.rows.length} valid member rows, {importPreview.duplicateCount} existing records matched.</p></div>
                            <button type="button" aria-label="Cancel import" onClick={() => router.post(appPath('/admin/members/import/cancel'))}><X /></button>
                        </div>
                        {importPreview.errors.length > 0 && (
                            <div className="members-import-errors" role="alert">
                                <strong>{importPreview.errors.length} issue(s) need correction before importing:</strong>
                                <ul>{importPreview.errors.slice(0, 25).map((error, index) => <li key={`${error.row}-${index}`}>Row {error.row}: {error.message}</li>)}</ul>
                                {importPreview.errors.length > 25 && <p>Showing the first 25 issues.</p>}
                            </div>
                        )}
                        <div className="members-import-preview-table">
                            <table>
                                <thead><tr><th>Name</th><th>Email</th><th>Member ID</th><th>Record</th></tr></thead>
                                <tbody>
                                    {importPreview.rows.slice(0, 10).map((row) => (
                                        <tr key={row.rowNumber}>
                                            <td>{row.first_name} {row.last_name}</td>
                                            <td>{row.email}</td>
                                            <td>{row.member_id}</td>
                                            <td>{row.existing ? 'Update existing' : 'New member'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {importPreview.rows.length > 10 && <p>Previewing 10 of {importPreview.rows.length} valid rows.</p>}
                        </div>
                        <div className="members-dialog-actions">
                            <button type="button" className="members-cancel-button" onClick={() => router.post(appPath('/admin/members/import/cancel'))}>Cancel</button>
                            <button
                                type="button"
                                className="members-upload-button"
                                disabled={importPreview.errors.length > 0 || importPreview.rows.length === 0}
                                onClick={() => router.post(appPath('/admin/members/import/confirm'), { token: importPreview.token })}
                            >
                                <Check /> Confirm import
                            </button>
                        </div>
                    </>
                )}
            </dialog>

            <dialog ref={deleteDialog} className="members-import-dialog edit-member-dialog" aria-labelledby="delete-member-title" onCancel={(event) => { event.preventDefault(); if (deletingId === null) setDeleteTarget(null); }}>
                {deleteTarget && <>
                    <div className="members-dialog-heading">
                        <div><h2 id="delete-member-title">{deleteTarget.canDelete ? 'Delete member permanently?' : 'Member record protected'}</h2><p>{deleteTarget.firstName} {deleteTarget.lastName} · {deleteTarget.email}</p></div>
                        <button type="button" disabled={deletingId !== null} aria-label="Close delete dialog" onClick={() => setDeleteTarget(null)}><X /></button>
                    </div>
                    {deleteTarget.canDelete ? <p>This removes the member, their place on the voter register and any unfinished (not submitted) voting records. It cannot be undone.</p> : <p className="members-feedback error" role="alert">{deleteTarget.deleteBlockReason || 'This member cannot be removed without affecting election records.'} No data has been deleted.</p>}
                    {deleteError && <p className="members-feedback error" role="alert">{deleteError}</p>}
                    <div className="members-dialog-actions">
                        <button type="button" className="members-cancel-button" disabled={deletingId !== null} onClick={() => setDeleteTarget(null)}>{deleteTarget.canDelete ? 'Cancel' : 'Close'}</button>
                        {deleteTarget.canDelete && <button type="button" className="members-upload-button" disabled={deletingId !== null} onClick={confirmDelete}>{deletingId !== null ? 'Deleting…' : 'Delete permanently'}</button>}
                    </div>
                </>}
            </dialog>
            {addingMember && <AddMemberDialog electionOpen={electionOpen} onClose={closeAddMember} />}
            {editingMember && (
                <EditMemberDialog member={editingMember} canManageIdentity={canManageIdentity} onClose={() => setEditingMember(null)} />
            )}
            {errors?.file && <div className="sr-only" role="alert">{errors.file}</div>}
            <div className="sr-only" aria-live="polite">
                {electionOpen ? 'The poll is open. Eligibility changes are unavailable.' : ''}
            </div>
        </AdminLayout>
    );
}

function MemberActions({
    member,
    canDelete,
    busy,
    deleting,
    onEdit,
    onDelete,
    compact = false,
}: {
    member: Member;
    canDelete: boolean;
    busy: boolean;
    deleting: boolean;
    onEdit: () => void;
    onDelete: () => void;
    compact?: boolean;
}) {
    const fullName = `Dr. ${member.firstName} ${member.lastName}`;
    const deleteLabel = deleting ? 'Deleting…' : 'Delete';

    return <div className={`members-row-actions ${compact ? 'compact' : ''}`} role="group" aria-label={`Actions for ${fullName}`}>
        <button className="members-action-button edit" type="button" onClick={onEdit} title={`Edit ${fullName}`}>
            <Pencil aria-hidden="true" />
            <span className={compact ? 'sr-only' : ''}>Edit</span>
        </button>
        {canDelete && (
            <button
                className={`members-action-button delete ${member.canDelete ? '' : 'is-protected'}`}
                type="button"
                onClick={onDelete}
                disabled={busy}
                title={member.canDelete ? `Permanently delete ${fullName}` : (member.deleteBlockReason || 'Protected election record')}
            >
                <Trash2 aria-hidden="true" />
                <span className={compact ? 'sr-only' : ''}>{deleteLabel}</span>
            </button>
        )}
    </div>;
}

function Metric({ icon, label, value }: { icon: React.ReactNode; label: string; value: number }) {
    return <section className="members-metric-card">
        <span className="members-metric-icon">{icon}</span>
        <div><span>{label}</span><strong>{value.toLocaleString()}</strong></div>
    </section>;
}

function MemberCheckbox({ member, checked, onChange }: { member: Member; checked: boolean; onChange: () => void }) {
    return <input
        className="members-checkbox"
        type="checkbox"
        checked={checked}
        onChange={onChange}
        aria-label={`Select ${member.firstName} ${member.lastName}`}
    />;
}

function MemberIdentity({ member }: { member: Member }) {
    const initials = `${member.firstName[0] || ''}${member.lastName[0] || ''}`.toUpperCase();
    return <div className="members-identity">
        <span className="members-avatar" aria-hidden="true">{initials}</span>
        <span className="members-identity-copy">
            <strong>Dr. {member.firstName} {member.lastName}</strong>
            {member.emailPending ? <span className="members-email-pending">Email pending: sign-in blocked</span> : <span>{member.email}</span>}
            {member.memberTypeLabel && <span className={`members-type-badge ${member.memberType}`}>{member.memberTypeLabel}</span>}
        </span>
    </div>;
}

function StatusBadge({ kind }: { kind: 'eligible' | 'ineligible' | 'voted' | 'not_voted' }) {
    const label = kind === 'not_voted' ? 'Not voted' : kind === 'eligible' ? 'Eligible' : kind === 'ineligible' ? 'Ineligible' : 'Voted';
    return <span className={`members-status-badge ${kind}`}>{label}</span>;
}

function AddMemberDialog({ electionOpen, onClose }: { electionOpen: boolean; onClose: () => void }) {
    const dialog = useRef<HTMLDialogElement>(null);
    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        member_type: 'member' as 'member' | 'house_officer',
        eligible: true,
    });

    useEffect(() => {
        dialog.current?.showModal();
    }, []);

    const close = () => {
        dialog.current?.close();
        onClose();
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(appPath('/admin/members'), {
            preserveScroll: true,
            onSuccess: close,
        });
    };

    return <dialog ref={dialog} className="members-import-dialog edit-member-dialog" aria-labelledby="add-member-title" onCancel={(event) => {
        event.preventDefault();
        if (!form.processing) close();
    }}>
        <div className="members-dialog-heading">
            <div><h2 id="add-member-title">Add member</h2><p>A member ID is assigned automatically. The member sets a password on first sign-in.</p></div>
            <button type="button" aria-label="Close add member form" disabled={form.processing} onClick={close}><X /></button>
        </div>
        {electionOpen && <p className="members-feedback error" role="alert">The poll is open. New members cannot be added to the register.</p>}
        <form className="members-edit-form" onSubmit={submit} noValidate>
            <label>First name
                <input value={form.data.first_name} onChange={(event) => form.setData('first_name', event.target.value)} autoComplete="off" required autoFocus aria-invalid={Boolean(form.errors.first_name)} />
            </label>
            {form.errors.first_name && <span className="members-feedback error" role="alert">{form.errors.first_name}</span>}
            <label>Last name
                <input value={form.data.last_name} onChange={(event) => form.setData('last_name', event.target.value)} autoComplete="off" required aria-invalid={Boolean(form.errors.last_name)} />
            </label>
            {form.errors.last_name && <span className="members-feedback error" role="alert">{form.errors.last_name}</span>}
            <label>Email
                <input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} autoComplete="off" required aria-invalid={Boolean(form.errors.email)} />
            </label>
            {form.errors.email && <span className="members-feedback error" role="alert">{form.errors.email}</span>}
            <label>Category
                <select value={form.data.member_type} onChange={(event) => form.setData('member_type', event.target.value as 'member' | 'house_officer')}>
                    <option value="member">Member</option>
                    <option value="house_officer">House Officer</option>
                </select>
            </label>
            {form.errors.member_type && <span className="members-feedback error" role="alert">{form.errors.member_type}</span>}
            <label>Eligibility
                <select value={form.data.eligible ? 'eligible' : 'ineligible'} onChange={(event) => form.setData('eligible', event.target.value === 'eligible')}>
                    <option value="eligible">Eligible</option>
                    <option value="ineligible">Not eligible</option>
                </select>
            </label>
            {form.errors.eligible && <span className="members-feedback error" role="alert">{form.errors.eligible}</span>}
            <div className="members-dialog-actions">
                <button type="button" className="members-cancel-button" disabled={form.processing} onClick={close}>Cancel</button>
                <button type="submit" className="members-upload-button" disabled={form.processing || electionOpen}>{form.processing ? 'Adding…' : 'Add member'}</button>
            </div>
        </form>
    </dialog>;
}

function EditMemberDialog({ member, canManageIdentity, onClose }: { member: Member; canManageIdentity: boolean; onClose: () => void }) {
    const dialog = useRef<HTMLDialogElement>(null);
    const form = useForm({
        first_name: member.firstName,
        last_name: member.lastName,
        specialty: member.specialty || '',
        email: member.email,
    });

    useEffect(() => {
        dialog.current?.showModal();
    }, []);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (member.canEditEmail && form.data.email.trim().toLowerCase() !== member.email.toLowerCase() && !window.confirm('Changing this email resets the member’s sign-in credentials. Continue?')) return;
        form.transform(({ email, ...details }) => member.canEditEmail ? { ...details, email } : details);
        form.patch(appPath(`/admin/members/${member.id}`), {
            preserveScroll: true,
            onSuccess: () => {
                dialog.current?.close();
                onClose();
            },
        });
    };

    return <dialog ref={dialog} className="members-import-dialog edit-member-dialog" aria-labelledby="edit-member-title" onCancel={(event) => {
        event.preventDefault();
        dialog.current?.close();
        onClose();
    }}>
        <div className="members-dialog-heading">
            <div><h2 id="edit-member-title">Edit member</h2><p>{member.email}</p></div>
            <button type="button" aria-label="Close edit form" onClick={() => { dialog.current?.close(); onClose(); }}><X /></button>
        </div>
        <form className="members-edit-form" onSubmit={submit}>
            <label>First name<input value={form.data.first_name} onChange={(event) => form.setData('first_name', event.target.value)} required /></label>
            {form.errors.first_name && <span className="members-feedback error">{form.errors.first_name}</span>}
            <label>Last name<input value={form.data.last_name} onChange={(event) => form.setData('last_name', event.target.value)} required /></label>
            {form.errors.last_name && <span className="members-feedback error">{form.errors.last_name}</span>}
            {canManageIdentity && <><label>Email<input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} required disabled={!member.canEditEmail} /></label>{form.errors.email && <span className="members-feedback error">{form.errors.email}</span>}<p>{member.canEditEmail ? 'Changing the email requires new password setup. Existing voting records remain unchanged.' : 'Email changes are locked during an active or suspended election.'}</p></>}
            <label>Specialty<input value={form.data.specialty} onChange={(event) => form.setData('specialty', event.target.value)} /></label>
            {form.errors.specialty && <span className="members-feedback error">{form.errors.specialty}</span>}
            <div className="members-dialog-actions">
                <button type="button" className="members-cancel-button" onClick={() => { dialog.current?.close(); onClose(); }}>Cancel</button>
                <button type="submit" className="members-upload-button" disabled={form.processing}>Save changes</button>
            </div>
        </form>
    </dialog>;
}
