import { ArrowLeft, ArrowRight, Eye, EyeOff, KeyRound } from 'lucide-react';
import { Form, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type PasswordResetProps = {
    email: string;
    errors?: Record<string, string> | null;
    token: string;
    validToken: boolean;
};

const strengthLabels = ['Not entered', 'Very weak', 'Weak', 'Fair', 'Good', 'Strong'];

export default function PasswordReset() {
    const { email, errors = {}, token, validToken } = usePage<PasswordResetProps>().props;
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);

    const strength = password.length === 0
        ? 0
        : [
            password.length >= 8,
            /[a-z]/.test(password),
            /[A-Z]/.test(password),
            /\d/.test(password),
            /[^A-Za-z0-9]/.test(password),
        ].filter(Boolean).length;

    return (
        <ElectionLayout>
            <main className="desktop-auth">
                <AuthPanel description="Set a secure password to complete your ARD-UUTH election account." />
                <section className="auth-card recovery-card" aria-labelledby="reset-password-title">
                    <p className="eyebrow">SECURE ACCOUNT RECOVERY</p>
                    <h2 id="reset-password-title">Set your password</h2>
                    <p className="intro">Confirm your email and choose a strong password to complete your account.</p>
                    {Object.keys(errors).length > 0 && <Alert>{Object.values(errors).join(' ')}</Alert>}

                    {!validToken ? (
                        <div className="expired-reset">
                            <div className="reset-key-icon"><KeyRound aria-hidden="true" /></div>
                            <h3>This reset link is no longer valid</h3>
                            <p>Reset links expire after 5 minutes and can only be used once. Request a new link to continue.</p>
                            <Link className="primary-button" href={appPath('/recover')}>Request a new link <ArrowRight aria-hidden="true" /></Link>
                        </div>
                    ) : (
                        <Form method="post" action={appPath('/reset-password')} resetOnSuccess>
                            {({ errors: formErrors, processing }) => (
                                <>
                                    <input type="hidden" name="token" value={token} />
                                    <div className="field">
                                        <label htmlFor="email">Email address</label>
                                        <input id="email" name="email" type="email" value={email} autoComplete="email" readOnly required />
                                        {formErrors.email && <p className="field-error">{formErrors.email}</p>}
                                    </div>
                                    <div className="field">
                                        <label htmlFor="password">Enter new password</label>
                                        <div className="password-input-wrap">
                                            <input
                                                id="password"
                                                name="password"
                                                type={showPassword ? 'text' : 'password'}
                                                autoComplete="new-password"
                                                minLength={8}
                                                placeholder="Create a new password"
                                                value={password}
                                                onChange={(event) => setPassword(event.currentTarget.value)}
                                                required
                                            />
                                            <button
                                                className="password-visibility"
                                                type="button"
                                                aria-label={showPassword ? 'Hide password' : 'Show password'}
                                                onClick={() => setShowPassword(!showPassword)}
                                            >
                                                {showPassword ? <EyeOff aria-hidden="true" /> : <Eye aria-hidden="true" />}
                                            </button>
                                        </div>
                                        <div className="password-strength">
                                            <div className="strength-meter" role="meter" aria-valuemin={0} aria-valuemax={5} aria-valuenow={strength} aria-label="Password strength">
                                                {Array.from({ length: 5 }, (_, index) => (
                                                    <span key={index} className={index < strength ? `strength-filled strength-${strength}` : ''} />
                                                ))}
                                            </div>
                                            <span>{strengthLabels[strength]}</span>
                                        </div>
                                        <p className="password-hint">Minimum length: 8 characters.</p>
                                        {formErrors.password && <p className="field-error">{formErrors.password}</p>}
                                    </div>
                                    <div className="field">
                                        <label htmlFor="password_confirmation">Confirm new password</label>
                                        <input id="password_confirmation" name="password_confirmation" type="password" autoComplete="new-password" minLength={8} placeholder="Enter the new password again" required />
                                        {formErrors.password_confirmation && <p className="field-error">{formErrors.password_confirmation}</p>}
                                    </div>
                                    <button className="primary-button recovery-submit" type="submit" disabled={processing}>
                                        {processing ? 'Updating password…' : 'Save new password'} <ArrowRight aria-hidden="true" />
                                    </button>
                                </>
                            )}
                        </Form>
                    )}
                    <Link className="auth-back-link" href={appPath('/')}>
                        <ArrowLeft aria-hidden="true" /> Back to sign in
                    </Link>
                </section>
            </main>
        </ElectionLayout>
    );
}
