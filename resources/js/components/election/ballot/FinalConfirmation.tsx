import { ArrowRight, Check, LockKeyhole } from 'lucide-react';
import Alert from '../../Alert';

type FinalConfirmationProps = {
    completed: number;
    total: number;
    confirmed: boolean;
    processing: boolean;
    error: string;
    onConfirmedChange: (confirmed: boolean) => void;
    onSubmit: () => void;
};

export default function FinalConfirmation({ completed, total, confirmed, processing, error, onConfirmedChange, onSubmit }: FinalConfirmationProps) {
    const complete = total > 0 && completed === total;

    return (
        <aside className="vb-confirm" aria-labelledby="final-confirmation">
            <h2 id="final-confirmation">Final confirmation</h2>
            <p className={`vb-confirm-status ${complete ? '' : 'is-incomplete'}`}><Check aria-hidden="true" /> {completed} of {total} positions completed</p>
            <p className="vb-confirm-warning">Once submitted, your ballot cannot be changed.</p>
            <label className="vb-confirm-check">
                <input type="checkbox" checked={confirmed} disabled={!complete || processing} onChange={(event) => onConfirmedChange(event.target.checked)} />
                <span>I confirm these are my choices.</span>
            </label>
            {error && <Alert>{error}</Alert>}
            <button className="primary-button vb-submit" type="button" disabled={!confirmed || !complete || processing} onClick={onSubmit} aria-busy={processing}>
                {processing ? <><span className="vb-spinner" aria-hidden="true" /> Submitting your ballot…</> : <>Submit ballot <ArrowRight aria-hidden="true" /></>}
            </button>
            <p className="vb-private is-centered"><LockKeyhole aria-hidden="true" /><span>Your ballot is private.</span></p>
        </aside>
    );
}
