import type { ElectionStatus } from './types';

const statusLabels: Record<ElectionStatus, string> = {
    draft: 'Election not scheduled',
    scheduled: 'Election scheduled',
    open: 'Poll in progress',
    suspended: 'Poll suspended',
    closed: 'Poll closed',
    published: 'Results published',
};

export default function ElectionStatusBadge({ status }: { status: ElectionStatus | null }) {
    if (status === null) {
        return <span className="sa-status-badge is-loading"><i aria-hidden="true" />Checking status…</span>;
    }

    return (
        <span className={`sa-status-badge is-${status}`} role="status">
            <i aria-hidden="true" />
            {statusLabels[status]}
        </span>
    );
}
