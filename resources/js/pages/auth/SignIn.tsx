import { ArrowRight, CheckCircle2, KeyRound, ShieldCheck } from 'lucide-react';
import { Form, usePage } from '@inertiajs/react';
import Alert from '../../components/Alert';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type SignInProps = {
    errors?: Record<string, string> | null;
    setupNotice?: string | null;
    welcomeNotice?: string | null;
};

export default function SignIn() {
    const { errors = {}, setupNotice, welcomeNotice } = usePage<SignInProps>().props;

    return (
        <ElectionLayout>
            <main className="desktop-auth">
                <AuthPanel description="Securely set up your account and take part in the ARD-UUTH election 2026." />
                <section className="auth-card" aria-labelledby="sign-in-title">
                    <p className="eyebrow">VOTER ACCESS</p>
                    <h2 id="sign-in-title">Welcome, Doctor.</h2>
                    <p className="intro">Enter the email address registered to your voter account.</p>
                    {welcomeNotice && (
                        <div className="success-notice" role="status">
                            <CheckCircle2 aria-hidden="true" />
                            <span>{welcomeNotice}</span>
                        </div>
                    )}
                    {setupNotice && (
                        <div className="success-notice" role="status">
                            <ShieldCheck aria-hidden="true" />
                            <span>{setupNotice}</span>
                        </div>
                    )}
                    {Object.keys(errors).length > 0 && <Alert>{Object.values(errors).join(' ')}</Alert>}
                    <Form method="post" action={appPath('/account/start')}>
                        {({ processing }) => (
                            <>
                                <div className="field">
                                    <label htmlFor="email">Email address</label>
                                    <input
                                        id="email"
                                        name="email"
                                        type="email"
                                        autoComplete="email"
                                        placeholder="Enter your registered email"
                                        required
                                    />
                                </div>
                                <button className="primary-button recovery-submit" type="submit" disabled={processing}>
                                    {processing ? 'Checking email…' : 'Continue'} <ArrowRight aria-hidden="true" />
                                </button>
                            </>
                        )}
                    </Form>
                    <div className="notice first-login-notice">
                        <KeyRound aria-hidden="true" />
                        <div><strong>No default password</strong><br />We’ll email you a secure, one-time link to set your own password.</div>
                    </div>
                    <p className="approved">If your account is already set up, you’ll continue to sign in.</p>
                </section>
            </main>
        </ElectionLayout>
    );
}
