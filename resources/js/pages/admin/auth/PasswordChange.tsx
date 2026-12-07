import { Form, Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { appPath } from '../../../utils/appPath';

export default function PasswordChange() {
    return (
        <main className="admin-auth-shell">
            <section className="admin-auth-card">
                <h1>Change your password</h1>
                <p>Set a permanent password before continuing.</p>
                <Form action={appPath('/admin/password/change')} method="post" className="admin-auth-form">
                    {({ errors, processing }) => (
                        <>
                            <label>Temporary password<input name="current_password" type="password" required /></label>
                            {errors.current_password && <span className="admin-field-error">{errors.current_password}</span>}
                            <label>New password<input name="password" type="password" minLength={8} required /></label>
                            {errors.password && <span className="admin-field-error">{errors.password}</span>}
                            <label>Confirm new password<input name="password_confirmation" type="password" required /></label>
                            <button className="admin-auth-submit" type="submit" disabled={processing}><KeyRound /> {processing ? 'Saving...' : 'Update password'}</button>
                        </>
                    )}
                </Form>
            </section>
        </main>
    );
}
