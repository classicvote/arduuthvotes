import { Info, ShieldAlert } from 'lucide-react';
import ApprovalResultCard from './ApprovalResultCard';
import CompetitiveResultCard from './CompetitiveResultCard';
import type { ElectionResultsSummary } from './types';

/**
 * Position-by-position published results, shared by the voter results page and
 * the administrator's Results & reports page.
 */
export default function ResultsBoard({ results }: { results: ElectionResultsSummary }) {
    if (!results.integrity.passed) {
        return (
            <section className="rs-withheld" role="alert">
                <ShieldAlert aria-hidden="true" />
                <div>
                    <strong>Results are withheld</strong>
                    <span>The results integrity check did not pass, so no position results are shown. The election administrators have been notified.</span>
                </div>
            </section>
        );
    }

    const contested = results.positions.filter((position) => position.method === 'candidate_selection');
    const approvals = results.positions.filter((position) => position.method === 'approval_vote');

    if (results.positions.length === 0) {
        return <p className="rs-empty">No position results are available.</p>;
    }

    return (
        <div className="rs-board">
            {contested.length > 0 && (
                <section aria-labelledby="contested-results">
                    <h2 id="contested-results" className="rs-section-title">Contested positions</h2>
                    <p className="rs-section-note">Percentages are of valid votes and exclude abstentions.</p>
                    <div className="rs-grid">
                        {contested.map((position) => <CompetitiveResultCard key={position.id} position={position} />)}
                    </div>
                </section>
            )}
            {approvals.length > 0 && (
                <section aria-labelledby="approval-results">
                    <h2 id="approval-results" className="rs-section-title">Single-candidate approval positions</h2>
                    <p className="rs-section-note">Percentages are of valid Yes and No votes and exclude abstentions.</p>
                    <div className="rs-grid">
                        {approvals.map((position) => <ApprovalResultCard key={position.id} position={position} />)}
                    </div>
                    {results.approvalRule && (
                        <p className="rs-rule"><Info aria-hidden="true" /><span><strong>Approval rule:</strong> {results.approvalRule.description}</span></p>
                    )}
                </section>
            )}
        </div>
    );
}
