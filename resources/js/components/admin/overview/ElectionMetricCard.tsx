import type { ReactNode } from 'react';

type ElectionMetricCardProps = {
    icon: ReactNode;
    label: string;
    value: string | null;
    detail?: string;
};

export default function ElectionMetricCard({ icon, label, value, detail }: ElectionMetricCardProps) {
    return (
        <section className="sa-metric" aria-busy={value === null}>
            <span className="sa-metric-icon" aria-hidden="true">{icon}</span>
            <div>
                <span className="sa-metric-label">{label}</span>
                {value === null ? <span className="sa-skeleton sa-skeleton-number" /> : <strong>{value}</strong>}
                {detail && <small>{detail}</small>}
            </div>
        </section>
    );
}
