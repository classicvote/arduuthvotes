import { CircleAlert } from 'lucide-react';
import type { PropsWithChildren } from 'react';

type AlertProps = PropsWithChildren<{ className?: string }>;

export default function Alert({ children, className = '' }: AlertProps) {
    return (
        <div className={`app-alert ${className}`.trim()} role="alert" aria-live="assertive">
            <CircleAlert className="app-alert-icon" size={21} aria-hidden="true" />
            <div>{children}</div>
        </div>
    );
}
