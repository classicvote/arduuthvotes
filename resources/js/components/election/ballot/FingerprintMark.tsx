import { Fingerprint } from 'lucide-react';

type FingerprintMarkProps = { marked: boolean; size?: 'regular' | 'small' };

/**
 * The ballot-paper mark shown inside a selected box. It is a drawing only:
 * nothing biometric is requested, captured or stored.
 */
export default function FingerprintMark({ marked, size = 'regular' }: FingerprintMarkProps) {
    return (
        <span className={`vb-box vb-box-${size} ${marked ? 'is-marked' : ''}`} aria-hidden="true">
            {marked && <Fingerprint className="vb-fingerprint" strokeWidth={1.7} />}
        </span>
    );
}
