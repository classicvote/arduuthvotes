import { Check, Hourglass, ArrowRight, LockKeyhole } from 'lucide-react';
import { Link } from '@inertiajs/react';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

export default function Success() {
    return (
        <ElectionLayout showSignOut>
            <main className="success-card">
                <div className="success-icon"><Check size={58}/></div>
                <p className="eyebrow">VOTING COMPLETE</p>
                <h1 className="serif" style={{color:'var(--green-900)',fontSize:48,margin:'8px 0'}}>Ballot submitted successfully</h1>
                <p style={{fontSize:22}}>Thank you for participating. Your ballot has been recorded.</p>
                <p>You have completed voting for this election. Your submitted ballot cannot be changed.</p>
                <div className="notice awaiting-notice"><Hourglass className="animated-hourglass" size={42} aria-hidden="true" /><div><strong>Awaiting results</strong><br />Results will be available after the election closes and reconciliation passes.</div></div>
                <Link className="primary-button" style={{maxWidth:430,margin:'0 auto'}} href={appPath('/results/status')}>View results status <ArrowRight /></Link>
                <p className="success-privacy"><LockKeyhole size={22} strokeWidth={2.25} aria-hidden="true" /> Your ballot is private.</p>
            </main>
        </ElectionLayout>
    );
}
