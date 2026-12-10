export type VotingMethod = 'candidate_selection' | 'approval_vote';

export type BallotCandidate = { id: string; name: string; specialty: string | null; photoUrl?: string | null };

export type BallotPositionData = {
    id: string;
    name: string;
    method: VotingMethod;
    allowsAbstention: boolean;
    candidates: BallotCandidate[];
    question: string | null;
};

export type BallotData = {
    version: string;
    approvalRule: { key: string; label: string; description: string } | null;
    positions: BallotPositionData[];
};

/** One response per position. "No" is an explicit answer, never an empty value. */
export type BallotResponse =
    | { type: 'candidate'; candidateId: string }
    | { type: 'approval'; answer: 'yes' | 'no' }
    | { type: 'abstain' };

export type BallotResponses = Record<string, BallotResponse>;

type BallotDraft = { version: string; responses: BallotResponses; submissionToken: string };

/**
 * Choices live only in this tab's memory while the voter moves between the
 * ballot and review pages. They are never written to the URL, browser history
 * or browser storage.
 */
let draft: BallotDraft | null = null;
let pendingFocusPositionId: string | null = null;

const legacyStorageKey = 'ard-uuth-election-ballot';
if (typeof window !== 'undefined') {
    window.sessionStorage.removeItem(legacyStorageKey);
}

function newSubmissionToken(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function readBallotResponses(version: string): BallotResponses {
    return draft?.version === version ? { ...draft.responses } : {};
}

export function saveBallotResponses(version: string, responses: BallotResponses): void {
    // A changed ballot is a new submission attempt; an unchanged retry keeps its token.
    draft = { version, responses: { ...responses }, submissionToken: newSubmissionToken() };
}

export function submissionTokenFor(version: string): string {
    if (draft?.version !== version) {
        draft = { version, responses: {}, submissionToken: newSubmissionToken() };
    }

    return draft.submissionToken;
}

export function clearBallotResponses(): void {
    draft = null;
    pendingFocusPositionId = null;
}

export function requestPositionFocus(positionId: string): void {
    pendingFocusPositionId = positionId;
}

export function takePositionFocusRequest(): string | null {
    const positionId = pendingFocusPositionId;
    pendingFocusPositionId = null;

    return positionId;
}

export function isResponseValidFor(position: BallotPositionData, response: BallotResponse | undefined): boolean {
    if (!response) return false;
    if (response.type === 'abstain') return position.allowsAbstention;
    if (response.type === 'candidate') {
        return position.method === 'candidate_selection' && position.candidates.some((candidate) => candidate.id === response.candidateId);
    }

    return position.method === 'approval_vote' && (response.answer === 'yes' || response.answer === 'no');
}

export function countCompleted(positions: BallotPositionData[], responses: BallotResponses): number {
    return positions.filter((position) => isResponseValidFor(position, responses[position.id])).length;
}

/** The server request body: explicit response types, no totals or eligibility. */
export function toSubmissionResponses(positions: BallotPositionData[], responses: BallotResponses) {
    return positions.map((position) => {
        const response = responses[position.id];
        if (response?.type === 'candidate') {
            return { position_id: position.id, type: 'candidate', candidate_id: response.candidateId };
        }

        if (response?.type === 'approval') {
            return { position_id: position.id, type: 'approval', answer: response.answer };
        }

        return { position_id: position.id, type: 'abstain' };
    });
}

export function describeResponse(position: BallotPositionData, response: BallotResponse | undefined): { label: string; candidate: BallotCandidate | null } {
    if (!response || !isResponseValidFor(position, response)) return { label: 'Not yet selected', candidate: null };
    if (response.type === 'abstain') return { label: 'Abstained', candidate: null };
    if (response.type === 'candidate') {
        return { label: 'Selected', candidate: position.candidates.find((candidate) => candidate.id === response.candidateId) ?? null };
    }

    return { label: response.answer === 'yes' ? 'Yes' : 'No', candidate: position.candidates[0] ?? null };
}
