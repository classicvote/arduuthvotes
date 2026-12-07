import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { appPath } from '../../../utils/appPath';

export default function MfaEnroll({ secret, developmentCode, deliveryError }: { secret: string; developmentCode?: string; deliveryError?: string | null }) {
    return (
        <main className="admin-auth-shell">
            <section className="admin-auth-card">
                <h1>Set up two-step verification</h1>
                <p>Enter the six-digit code sent to your registered administrator email address to confirm setup.</p>
                {deliveryError && <p role="alert" className="admin-field-error">{deliveryError} Refresh the page to retry.</p>}
                <div className="admin-mfa-secret"><span>Setup secret</span><code>{secret}</code></div>
                {developmentCode && <div className="admin-mfa-code"><strong>Local development code</strong><code>{developmentCode}</code></div>}
                <Form action={appPath('/admin/mfa/confirm')} method="post" className="admin-auth-form">
                    {({ errors, processing }) => (
                        <>
                            <label>Verification code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required /></label>
                            {errors.code && <span className="admin-field-error">{errors.code}</span>}
                            <button className="admin-auth-submit" type="submit" disabled={processing}><ShieldCheck /> Confirm setup</button>
                        </>
                    )}
                </Form>
            </section>
        </main>
    );
}
