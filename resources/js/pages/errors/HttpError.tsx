import { ArrowLeft } from 'lucide-react';
import { Link } from '@inertiajs/react';
import Alert from '../../components/Alert';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

type HttpErrorProps = { error?: { status?: number; message?: string } };

export default function HttpError({ error }: HttpErrorProps) {
    const message = error?.message || 'You do not have permission to access this page.';

    return (
        <ElectionLayout showSignOut>
            <main className="election-main">
                <section className="http-error-card" aria-labelledby="http-error-title">
                    <p className="eyebrow">REQUEST NOT COMPLETED</p>
                    <h1 id="http-error-title" className="page-title serif">We couldn’t process this request</h1>
                    <Alert>{message}</Alert>
                    <Link href={appPath('/review')} className="back-to-ballot"><ArrowLeft size={18} aria-hidden="true" /> Return to ballot review</Link>
                </section>
            </main>
        </ElectionLayout>
    );
}
