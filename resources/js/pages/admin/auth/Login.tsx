import { Form, Link } from '@inertiajs/react';
import { LockKeyhole, ShieldCheck } from 'lucide-react';
import { appPath } from '../../../utils/appPath';

export default function Login() {
    return (
        <main className="admin-auth-shell">
            <section className="admin-auth-card">
                <div className="admin-auth-brand"><img src={`${import.meta.env.BASE_URL}../images/admin-logo.png`} alt="ARD-UUTH" /><div><strong>ARD-UUTH</strong><span>Election administration</span></div></div>
                <h1>Administrator sign in</h1>
                <p>Sign in with an approved administrator account.</p>
                <Form action={appPath('/admin/login')} method="post" className="admin-auth-form">
                    {({ errors, processing }) => (
                        <>
                            <label>Username<input name="username" type="text" autoComplete="username" required /></label>
                            {errors.username && <span className="admin-field-error">{errors.username}</span>}
                            <label>Password<input name="password" type="password" autoComplete="current-password" required /></label>
                            <label className="admin-check"><input type="checkbox" name="remember" value="1" /> Remember this device</label>
                            <button className="admin-auth-submit" type="submit" disabled={processing}><LockKeyhole /> {processing ? 'Signing in...' : 'Sign in securely'}</button>
                        </>
                    )}
                </Form>
                <div className="admin-auth-note"><ShieldCheck /> Administrator access is protected with mandatory two-step verification.</div>
                <Link href={appPath('/')} className="admin-auth-back">Return to voter portal</Link>
            </section>
        </main>
    );
}
