import { ArrowRight, ShieldCheck } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Alert from '../../components/Alert';
import ElectionLayout from '../../layouts/ElectionLayout';
import { appPath } from '../../utils/appPath';

const electionRules = [
    'Each eligible member may submit one ballot. A submitted ballot cannot be changed.',
    'Select one candidate or abstain for each position, then review your choices before submitting.',
    'Keep your sign-in details private. Do not vote using another member’s account.',
    'Election results will be published after voting closes and reconciliation is complete.',
];

export default function ElectionRules() {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const dialog = dialogRef.current;
        if (dialog && !dialog.open) {
            dialog.showModal();
        }

        return () => {
            if (dialog?.open) {
                dialog.close();
            }
        };
    }, []);

    const acknowledgeRules = () => {
        setError('');
        router.post(appPath('/election-rules/accept'), {}, {
            onStart: () => setProcessing(true),
            onError: () => setError('We could not continue. Please try again.'),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <ElectionLayout showSignOut>
            <main className="election-main rules-main">
                <dialog
                    ref={dialogRef}
                    className="rules-dialog"
                    aria-labelledby="election-rules-title"
                    aria-describedby="election-rules-intro"
                    onCancel={(event) => event.preventDefault()}
                >
                    <div className="rules-dialog-heading">
                        <span className="rules-icon"><ShieldCheck size={24} aria-hidden="true" /></span>
                        <div>
                            <p className="rules-eyebrow">BEFORE YOU VOTE</p>
                            <h1 id="election-rules-title">Election rules</h1>
                        </div>
                    </div>
                    <p id="election-rules-intro" className="rules-intro">Please review these guidelines before continuing to your ballot.</p>
                    <ol className="rules-list">
                        {electionRules.map((rule) => <li key={rule}>{rule}</li>)}
                    </ol>
                    {error && <Alert>{error}</Alert>}
                    <button className="primary-button rules-accept-button" type="button" onClick={acknowledgeRules} disabled={processing}>
                        {processing ? 'Continuing…' : 'Understood'} {!processing && <ArrowRight size={20} aria-hidden="true" />}
                    </button>
                </dialog>
            </main>
        </ElectionLayout>
    );
}
