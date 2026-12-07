import { ArrowRight, KeyRound, MailCheck } from 'lucide-react';
import { Form, Link } from '@inertiajs/react';
import Alert from '../../components/Alert';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type Props = {
    emailAddress: string;
    developmentCode?: string | null;
};

export default function LoginVerification({ emailAddress, developmentCode }: Props) {
    return (
        <ElectionLayout>
            <main className="desktop-auth desktop-auth-centered">
                <section className="auth-card recovery-card" aria-labelledby="verification-title">
                    <p className="eyebrow">ACCOUNT SECURITY</p>
                    <h2 id="verification-title">Two-step verification</h2>
                    <p className="intro">
                        {developmentCode
                            ? <>Enter the local testing code for <strong>{emailAddress}</strong>.</>
                            : <>Enter the 6-digit code sent to your registered email address <strong>{emailAddress}</strong>.</>}
                    </p>
                    {developmentCode && (
                        <div className="admin-mfa-code" role="status">
                            <strong>Local development code (not emailed)</strong>
                            <code>{developmentCode}</code>
                        </div>
                    )}
                    <div className="notice first-login-notice">
                        <MailCheck aria-hidden="true" />
                        <div>The code expires in five minutes and can only be used once.</div>
                    </div>
                    <Form action={appPath('/login/verify-code')} method="post" className="admin-auth-form">
                        {({ errors, processing }) => (
                            <>
                                {errors.code && <Alert>{errors.code}</Alert>}
                                <label className="field">
                                    <span>Verification code</span>
                                    <input
                                        name="code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        pattern="[0-9]{6}"
                                        minLength={6}
                                        maxLength={6}
                                        aria-label="Six-digit verification code"
                                        required
                                    />
                                </label>
                                <button className="primary-button" type="submit" disabled={processing}>
                                    {processing ? 'Verifying...' : 'Verify and continue'} <ArrowRight />
                                </button>
                            </>
                        )}
                    </Form>
                    <Link href={appPath('/')} className="auth-back-link"><KeyRound aria-hidden="true" /> Back to sign in</Link>
                </section>
            </main>
        </ElectionLayout>
    );
}
