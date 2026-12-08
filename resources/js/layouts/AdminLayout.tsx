import { Link, usePage } from '@inertiajs/react';
import {
    Bell, ChartNoAxesCombined, CircleCheck, ClipboardList, FileText,
    Menu, Settings, ShieldCheck, Users, BriefcaseBusiness,
    UserRoundCheck, LogOut, X,
} from 'lucide-react';
import { useState, type PropsWithChildren } from 'react';
import { appPath } from '../utils/appPath';

type AdminLayoutProps = PropsWithChildren<{ section: string; electionHeading?: string }>;

const navigation = [
    { label: 'Overview', href: appPath('/admin/overview'), section: 'overview', icon: ChartNoAxesCombined },
    { label: 'Members', href: appPath('/admin/members'), section: 'members', icon: Users },
    { label: 'Positions', href: appPath('/admin/positions'), section: 'positions', icon: BriefcaseBusiness },
    { label: 'Candidates', href: appPath('/admin/candidates'), section: 'candidates', icon: UserRoundCheck },
    { label: 'Election settings', href: appPath('/admin/election-settings'), section: 'election-settings', icon: Settings },
    { label: 'Participation', href: appPath('/admin/participation'), section: 'participation', icon: ClipboardList },
    { label: 'Results & reports', href: appPath('/admin/results'), section: 'results', icon: FileText },
    // { label: 'Voter support', href: appPath('/admin/voter-support'), section: 'voter-support', icon: Headphones },
    { label: 'Admin access', href: appPath('/admin/admin-access'), section: 'admin-access', icon: ShieldCheck },
    { label: 'Settings & audit', href: appPath('/admin/settings-audit'), section: 'settings-audit', icon: Settings },
];

export default function AdminLayout({ children, section, electionHeading = 'Election 2026' }: AdminLayoutProps) {
    const [drawerOpen, setDrawerOpen] = useState(false);
    const { props } = usePage();
    const admin = (props.admin as { name?: string; role?: string } | undefined);
    const isSuperAdmin = admin?.role === 'super_admin';
    const initials = isSuperAdmin ? 'SA' : admin?.name?.split(' ').map((part) => part[0]).join('').slice(0, 2).toUpperCase() || 'EA';
    const roleLabel = isSuperAdmin ? 'Super Admin' : 'Admin';
    const visibleNavigation = navigation.filter((item) => item.section !== 'election-settings' || admin?.role === 'super_admin');

    const links = (
        <>
            {visibleNavigation.map((item) => {
                const Icon = item.icon;
                return (
                    <Link
                        key={item.section}
                        href={item.href}
                        className={`admin-nav-link ${section === item.section ? 'active' : ''}`}
                        aria-current={section === item.section ? 'page' : undefined}
                        onClick={() => setDrawerOpen(false)}
                    >
                        <Icon size={20} aria-hidden="true" />
                        <span>{item.label}</span>
                    </Link>
                );
            })}
        </>
    );

    return (
        <div className="admin-shell">
            <aside className="admin-sidebar" aria-label="Administration navigation">
                <Link href={appPath('/admin/overview')} className="admin-brand">
                    <img src={`${import.meta.env.BASE_URL}../images/admin-logo.png`} alt="" />
                    <div>
                        <strong>ARD-UUTH</strong>
                        <span>Election administration</span>
                    </div>
                </Link>
                <nav className="admin-nav">{links}</nav>
                <Link href={appPath('/admin/logout')} method="post" as="button" className="admin-signout">
                    <LogOut size={20} /> <span>Sign out</span>
                </Link>
            </aside>

            {drawerOpen && (
                <button className="admin-drawer-backdrop" type="button" aria-label="Close navigation" onClick={() => setDrawerOpen(false)} />
            )}
            <aside className={`admin-drawer ${drawerOpen ? 'open' : ''}`} aria-label="Mobile administration navigation" aria-hidden={!drawerOpen}>
                <div className="admin-drawer-head">
                    <span>Administration</span>
                    <button type="button" onClick={() => setDrawerOpen(false)} aria-label="Close navigation"><X /></button>
                </div>
                <nav className="admin-nav">{links}</nav>
            </aside>

            <div className="admin-workspace">
                <header className="admin-mobile-header">
                    <button type="button" aria-label="Open navigation" onClick={() => setDrawerOpen(true)}><Menu /></button>
                    <img src={`${import.meta.env.BASE_URL}../images/admin-logo.png`} alt="ARD-UUTH" />
                    <span>ARD-UUTH<br /><small>{isSuperAdmin ? 'Administration' : `${roleLabel} · Administration`}</small></span>
                    <button type="button" aria-label="Notifications"><Bell /></button>
                    <span className="admin-avatar" title={roleLabel}>{initials}</span>
                </header>
                <header className="admin-desktop-header">
                    <nav className="admin-breadcrumb" aria-label="Breadcrumb">Administration</nav>
                    <h1 className="admin-election-title">{electionHeading}</h1>
                    <div className="admin-header-actions">
                        <button type="button" aria-label="Notifications"><Bell /></button>
                        <span className="admin-header-divider" />
                        <div className="admin-header-admin">
                            <span className="admin-avatar">{initials}</span>
                            {isSuperAdmin ? (
                                <span className="admin-header-identity is-role-only">{roleLabel}</span>
                            ) : (
                                <span className="admin-header-identity">
                                    <span>{admin?.name || 'Election admin'}</span>
                                    <small>{roleLabel}</small>
                                </span>
                            )}
                        </div>
                    </div>
                </header>
                <main className="admin-main">{children}</main>
                <footer className="admin-copyright">© {new Date().getFullYear()} ARD-UUTH. All rights reserved.</footer>
            </div>
        </div>
    );
}
