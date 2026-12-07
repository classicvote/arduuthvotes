import { HelpCircle, LogOut } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type PropsWithChildren } from 'react';
import { appPath } from '../utils/appPath';

type ElectionLayoutProps = PropsWithChildren<{ showSignOut?: boolean }>;

export default function ElectionLayout({ children, showSignOut = false }: ElectionLayoutProps) {
    const [supportOpen, setSupportOpen] = useState(false);
    const supportDialog = useRef<HTMLDialogElement>(null);
    const supportButton = useRef<HTMLButtonElement>(null);
    const supportUrl = document.querySelector<HTMLMetaElement>('meta[name="election-support-url"]')?.content
        || 'https://wa.me/2347084706289?text=Hello%20ARD-UUTH%20Election%20Support';

    useEffect(() => {
        const dialog = supportDialog.current;
        if (!dialog) return;

        if (supportOpen && !dialog.open) dialog.showModal();
        if (!supportOpen && dialog.open) dialog.close();
    }, [supportOpen]);

    return (
        <div className="shell">
            <header className="brand-header">
                <div className="brand">
                    <img src={`${import.meta.env.BASE_URL}../images/logo.png`} alt="ARD-UUTH association" />
                    <div>
                        <div className="brand-name">ARD-UUTH</div>
                        <div className="brand-subtitle">Association of Resident Doctors<br />University of Uyo Teaching Hospital</div>
                    </div>
                </div>
                <div className="election-title serif">Election 2026</div>
                <nav className="header-actions" aria-label="Election actions">
                    <button ref={supportButton} className="text-button support-button" type="button" aria-label="Election support" onClick={() => setSupportOpen(true)}><HelpCircle size={20} /> <span className="support-label">Election support</span></button>
                    {showSignOut && (
                        <>
                            <span className="header-action-divider" aria-hidden="true" />
                            <Link href={appPath('/logout')} method="post" as="button" className="text-button sign-out-button" aria-label="Sign out">
                                <LogOut size={20} /> <span className="sign-out-label">Sign out</span>
                            </Link>
                        </>
                    )}
                </nav>
            </header>
            {children}
            <footer className="footer">© 2026 ARD-UUTH. All rights reserved.</footer>
            <dialog
                ref={supportDialog}
                className="support-dialog"
                aria-labelledby="support-dialog-title"
                onCancel={() => setSupportOpen(false)}
                onClose={() => {
                    setSupportOpen(false);
                    supportButton.current?.focus();
                }}
            >
                <h2 id="support-dialog-title">Leaving the election portal</h2>
                <p>You are about to connect with the Election Support team via WhatsApp. WhatsApp will open in a new tab.</p>
                <div className="support-dialog-actions">
                    <button className="secondary-button" type="button" onClick={() => setSupportOpen(false)}>Stay here</button>
                    <a className="primary-button" href={supportUrl} target="_blank" rel="noopener noreferrer" onClick={() => setSupportOpen(false)}>Continue to WhatsApp</a>
                </div>
            </dialog>
        </div>
    );
}
