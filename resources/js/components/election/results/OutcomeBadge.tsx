import { CircleCheck, CircleMinus, CircleX, Scale, Trophy } from 'lucide-react';
import type { ResultOutcome } from './types';

const tones: Partial<Record<ResultOutcome, string>> = {
    winner: 'is-success',
    approved: 'is-success',
    not_approved: 'is-warning',
    tie: 'is-neutral',
    no_valid_votes: 'is-neutral',
    rule_not_confirmed: 'is-neutral',
};

export default function OutcomeBadge({ outcome, label }: { outcome: ResultOutcome | null; label: string | null }) {
    if (!outcome || !label || outcome === 'provisional') return null;

    const Icon = outcome === 'winner' ? Trophy
        : outcome === 'approved' ? CircleCheck
            : outcome === 'not_approved' ? CircleX
                : outcome === 'tie' ? Scale
                    : CircleMinus;

    return (
        <span className={`rs-outcome ${tones[outcome] ?? 'is-neutral'}`}>
            <Icon aria-hidden="true" /> {label}
        </span>
    );
}
