export type ElectionStatus = 'draft' | 'scheduled' | 'open' | 'suspended' | 'closed' | 'published';

export type CandidateStandingStatus = 'leading' | 'trailing' | 'tied' | 'awaiting';

export type CandidateStanding = {
    id: string;
    name: string;
    specialty?: string | null;
    photoUrl: string | null;
    votes: number;
    percentage: number;
    percentageLabel: string;
    status: CandidateStandingStatus;
    rank: number;
};

export type ApprovalStanding = {
    candidate: { id: string; name: string; specialty: string | null; photoUrl?: string | null };
    yesVotes: number;
    noVotes: number;
    yesPercentage: number;
    noPercentage: number;
    yesLabel: string;
    noLabel: string;
};

export type PositionStanding = {
    id: string;
    name: string;
    method: 'candidate_selection' | 'approval_vote';
    validVotes: number;
    voidVotes: number;
    /** Null while standings are provisional: no final decision is shown before the poll closes. */
    outcome: string | null;
    outcomeLabel: string | null;
    approval: ApprovalStanding | null;
    candidates: CandidateStanding[];
};

export type StandingsState = 'available' | 'no_positions' | 'no_election' | 'integrity_failure';

export type LiveStandings = {
    state: StandingsState;
    phase: 'provisional' | 'official';
    batchSize: number;
    reportedBallots: number;
    pendingBallots: number;
    positions: PositionStanding[];
};

export type OverviewElection = {
    id: string;
    title: string;
    heading: string;
    timezone: string;
    status: ElectionStatus;
    opensAt: string | null;
    closesAt: string | null;
};

export type OverviewMetrics = {
    membersEnrolled: number;
    eligibleVoters: number;
    ballotsCast: number;
    turnout: number;
    turnoutLabel: string;
};

export type OverviewParticipation = {
    voted: number;
    notVoted: number;
    turnout: number;
    turnoutLabel: string;
    reconciled: boolean;
    issues: string[];
};

export type SuperAdminSnapshot = {
    serverNow: string;
    refreshIntervalSeconds: number;
    election: OverviewElection | null;
    metrics: OverviewMetrics;
    participation: OverviewParticipation;
    standings: LiveStandings;
};

export type ConnectionState = 'loading' | 'live' | 'reconnecting' | 'paused' | 'expired' | 'forbidden';
