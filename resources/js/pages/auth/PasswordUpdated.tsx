import { Check, ArrowRight } from 'lucide-react';
import { Link } from '@inertiajs/react';
import AuthPanel from './AuthPanel';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

export default function PasswordUpdated() {
    return (
        <ElectionLayout>
            <main className="desktop-auth">
                <AuthPanel description="You're one step closer to casting your ballot." />
                <section className="auth-card" style={{ textAlign:'center' }}>
                    <div className="success-icon"><Check size={58} /></div>
                    <p className="eyebrow">PASSWORD UPDATED</p>
                    <h2 className="serif">Password updated<br />successfully</h2>
                    <p className="intro">Your email is verified. Continue to sign in with your email and new password.</p>
                    <Link className="primary-button" href={appPath('/login')}>Continue to sign in <ArrowRight aria-hidden="true" /></Link>
                </section>
            </main>
        </ElectionLayout>
    );
}
