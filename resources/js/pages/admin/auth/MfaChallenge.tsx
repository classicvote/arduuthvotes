import { Form, Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { appPath } from '../../../utils/appPath';

export default function MfaChallenge({ developmentCode }: { developmentCode?: string }) {
    return (
        <main className="admin-auth-shell">
            <section className="admin-auth-card">
                <h1>Two-step verification</h1>
                <p>Enter the verification code for this sign-in.</p>
                {developmentCode && <div className="admin-mfa-code"><strong>Local development code</strong><code>{developmentCode}</code></div>}
                <Form action={appPath('/admin/mfa/verify')} method="post" className="admin-auth-form">
                    {({ errors, processing }) => (
                        <>
                            <label>Verification code<input name="code" inputMode="numeric" required /></label>
                            {errors.code && <span className="admin-field-error">{errors.code}</span>}
                            <button className="admin-auth-submit" type="submit" disabled={processing}><ShieldCheck /> Verify and continue</button>
                        </>
                    )}
                </Form>
                <Link href={appPath('/')} className="admin-auth-back">Cancel</Link>
            </section>
        </main>
    );
}
