import { ArrowLeft, ArrowRight, Eye, EyeOff } from 'lucide-react';
import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type LoginProps = {
    email: string;
};

export default function Login({ email }: LoginProps) {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <ElectionLayout>
            <main className="desktop-auth">
                <AuthPanel description="Your verified account is ready. Sign in securely to continue to the ballot." />
                <section className="auth-card" aria-labelledby="login-title">
                    <p className="eyebrow">SECURE SIGN IN</p>
                    <h2 id="login-title">Welcome back, Doctor.</h2>
                    <p className="intro">Enter your password. We’ll email a one-time code to verify your sign-in.</p>
                    <Form method="post" action={appPath('/login')}>
                        {({ errors, processing }) => (
                            <>
                                {Object.keys(errors).length > 0 && <Alert>{Object.values(errors).join(' ')}</Alert>}
                                <div className="field">
                                    <label htmlFor="email">Email address</label>
                                    <input
                                        id="email"
                                        name="email"
                                        type="email"
                                        autoComplete="username"
                                        value={email}
                                        readOnly
                                        required
                                    />
                                    {errors.email && <p className="field-error">{errors.email}</p>}
                                </div>
                                <div className="field">
                                    <label htmlFor="password">Password</label>
                                    <div className="password-input-wrap">
                                        <input
                                            id="password"
                                            name="password"
                                            type={showPassword ? 'text' : 'password'}
                                            autoComplete="current-password"
                                            placeholder="Enter your password"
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
                                    {errors.password && <p className="field-error">{errors.password}</p>}
                                </div>
                                <div className="forgot"><Link href={appPath('/recover')}>Forgot password?</Link></div>
                                <button className="primary-button" type="submit" disabled={processing}>
                                    {processing ? 'Signing in…' : 'Sign in'} <ArrowRight aria-hidden="true" />
                                </button>
                            </>
                        )}
                    </Form>
                    <Link className="auth-back-link" href={appPath('/')}>
                        <ArrowLeft aria-hidden="true" /> Back to account setup
                    </Link>
                    <p className="approved">Your email was verified when you set your password.</p>
                </section>
            </main>
        </ElectionLayout>
    );
}
