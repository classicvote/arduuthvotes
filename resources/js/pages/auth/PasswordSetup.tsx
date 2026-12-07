import { ArrowRight } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import Alert from '../../components/Alert';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type PasswordSetupProps = { errors?: Record<string, string> | null };

export default function PasswordSetup() {
    const errors = usePage<PasswordSetupProps>().props.errors ?? {};

    return (
        <ElectionLayout showSignOut>
            <main className="desktop-auth">
                <AuthPanel description="Complete your account setup to access your ballot." />
                <section className="auth-card">
                    <p className="eyebrow">ACCOUNT SETUP</p>
                    <h2 className="serif">Set your new password</h2>
                    <p className="intro">Replace your temporary password to continue to voting.</p>
                    {Object.keys(errors).length > 0 && <Alert>{Object.values(errors).join(' ')}</Alert>}
                    <form method="POST" action={appPath('/password/setup')}>
                        <input type="hidden" name="_token" value={(document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || ''} />
                        <div className="field"><label htmlFor="current">Current temporary password</label><input id="current" name="current" type="password" autoComplete="current-password" placeholder="Enter your temporary password" required /></div>
                        <div className="field"><label htmlFor="new">New password</label><input id="new" name="new" type="password" autoComplete="new-password" minLength={8} placeholder="Create a new password" required /></div>
                        <div className="field"><label htmlFor="confirm">Confirm new password</label><input id="confirm" name="new_confirmation" type="password" autoComplete="new-password" minLength={8} placeholder="Re-enter your new password" required /></div>
                        <p style={{ color:'#536064', margin:'12px 0' }}>Use at least 8 characters and choose a unique password.</p>
                        <button className="primary-button" type="submit">Save and continue <ArrowRight /></button>
                    </form>
                </section>
            </main>
        </ElectionLayout>
    );
}
