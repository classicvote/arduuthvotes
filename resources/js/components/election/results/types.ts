export type ResultOutcome = 'winner' | 'tie' | 'no_valid_votes' | 'approved' | 'not_approved' | 'rule_not_confirmed' | 'provisional';

export type ResultCandidate = {
    id: string;
    name: string;
    specialty: string | null;
    photoUrl?: string | null;
    votes: number;
    percentage: number;
    percentageLabel: string;
    isWinner: boolean;
    isTied: boolean;
};

export type ApprovalResult = {
    candidate: { id: string; name: string; specialty: string | null; photoUrl?: string | null };
    yesVotes: number;
    noVotes: number;
    yesPercentage: number;
    noPercentage: number;
    yesLabel: string;
    noLabel: string;
};

export type ResultPosition = {
    id: string;
    name: string;
    method: 'candidate_selection' | 'approval_vote';
    validVotes: number;
    voidVotes: number;
    outcome: ResultOutcome | null;
    outcomeLabel: string | null;
    outcomeNote: string | null;
    candidates: ResultCandidate[];
    approval: ApprovalResult | null;
};

export type ResultMetrics = {
    membersEnrolled: number;
    eligibleVoters: number;
    ballotsCast: number;
    notVoted: number;
    turnout: number;
    turnoutLabel: string;
};

export type ElectionResultsSummary = {
    electionTitle: string | null;
    reference: string | null;
    opensAt: string | null;
    closesAt: string | null;
    timezone: string;
    publishedAt: string | null;
    approvalRule: { key: string; label: string; description: string } | null;
    metrics: ResultMetrics;
    integrity: { passed: boolean; issues: string[] };
    positions: ResultPosition[];
};

export function formatElectionTime(iso: string | null, timeZone = 'Africa/Lagos'): string {
    if (!iso) return '—';

    return new Intl.DateTimeFormat('en-GB', {
        timeZone,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    }).format(new Date(iso));
}
