import ElectionLayout from '../../layouts/ElectionLayout';
import ElectionStatistics from '../../components/election/results/ElectionStatistics';
import ResultsBoard from '../../components/election/results/ResultsBoard';
import { formatElectionTime, type ElectionResultsSummary } from '../../components/election/results/types';

type ResultsProps = { results: ElectionResultsSummary };

export default function Results({ results }: ResultsProps) {
    return (
        <ElectionLayout showSignOut>
            <main className="election-main rs-main">
                <header className="rs-heading">
                    <h1 className="vb-title">Election results</h1>
                    <p className="vb-subtitle">
                        {results.electionTitle && <>{results.electionTitle} · </>}
                        Poll closed {formatElectionTime(results.closesAt, results.timezone)} WAT
                    </p>
                </header>
                <ElectionStatistics metrics={results.metrics} />
                <ResultsBoard results={results} />
            </main>
        </ElectionLayout>
    );
}
