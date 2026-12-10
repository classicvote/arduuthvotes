type VoteProgressBarProps = {
    /** Unrounded percentage between 0 and 100; the width always matches the reported value. */
    percentage: number;
    tone: 'leading' | 'trailing' | 'tied' | 'awaiting' | 'participation' | 'yes' | 'no';
    label: string;
    valueText: string;
};

export default function VoteProgressBar({ percentage, tone, label, valueText }: VoteProgressBarProps) {
    const width = Number.isFinite(percentage) ? Math.min(100, Math.max(0, percentage)) : 0;

    return (
        <div
            className={`sa-progress is-${tone}`}
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Number(width.toFixed(2))}
            aria-valuetext={valueText}
        >
            <span style={{ width: `${width}%` }} />
        </div>
    );
}
