import { ArrowLeft, ArrowRight, Mail, ShieldCheck } from 'lucide-react';
import { Form, Link, usePage } from '@inertiajs/react';
import Alert from '../../components/Alert';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type ForgotPasswordProps = {
    errors?: Record<string, string> | null;
    linkRequested: boolean;
};

export default function ForgotPassword() {
    const { errors = {}, linkRequested } = usePage<ForgotPasswordProps>().props;

    return (
        <ElectionLayout>
            <main className="desktop-auth">
                <AuthPanel description="Securely restore access to your ARD-UUTH election account." />
                <section className="auth-card recovery-card" aria-labelledby="forgot-password-title">
                    <p className="eyebrow">ACCOUNT RECOVERY</p>
                    <h2 id="forgot-password-title">Forgot your password?</h2>
                    <p className="intro">Enter the email address registered to your voter account. We’ll send you a secure link to choose a new password.</p>
                    {linkRequested && (
                        <div className="success-notice" role="status">
                            <ShieldCheck aria-hidden="true" />
                            If that email belongs to an account, a password reset link has been sent. The link expires in 5 minutes.
                        </div>
                    )}
                    {Object.keys(errors).length > 0 && <Alert>{Object.values(errors).join(' ')}</Alert>}
                    <Form method="post" action={appPath('/recover')} resetOnSuccess>
                        {({ errors: formErrors, processing }) => (
                            <>
                                <div className="field">
                                    <label htmlFor="email">Registered email</label>
                                    <div className="input-with-icon">
                                        <Mail aria-hidden="true" />
                                        <input id="email" name="email" type="email" autoComplete="email" placeholder="Enter your registered email" required />
                                    </div>
                                    {formErrors.email && <p className="field-error">{formErrors.email}</p>}
                                </div>
                                <button className="primary-button recovery-submit" type="submit" disabled={processing}>
                                    {processing ? 'Sending link…' : 'Send reset link'} <ArrowRight aria-hidden="true" />
                                </button>
                            </>
                        )}
                    </Form>
                    <Link className="auth-back-link" href={appPath('/')}>
                        <ArrowLeft aria-hidden="true" /> Back to sign in
                    </Link>
                    <p className="approved">For your security, reset links can only be used once.</p>
                </section>
            </main>
        </ElectionLayout>
    );
}
