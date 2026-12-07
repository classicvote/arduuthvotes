import { useEffect, useState } from 'react';
import { appPath } from '../../utils/appPath';

type PollCountdownProps = {
    serverNow: string;
    closesAt: string;
};

export default function PollCountdown({ serverNow, closesAt }: PollCountdownProps) {
    const [remaining, setRemaining] = useState(() =>
        Math.max(0, new Date(closesAt).getTime() - new Date(serverNow).getTime()),
    );

    useEffect(() => {
        const serverTimeOffset = new Date(serverNow).getTime() - Date.now();
        const closeTime = new Date(closesAt).getTime();
        const updateRemaining = () => {
            setRemaining(Math.max(0, closeTime - (Date.now() + serverTimeOffset)));
        };

        updateRemaining();
        const interval = window.setInterval(updateRemaining, 1000);
        return () => window.clearInterval(interval);
    }, [serverNow, closesAt]);

    useEffect(() => {
        if (remaining > 0) return;
        const redirect = window.setTimeout(() => { window.location.href = appPath('/results'); }, 800);
        return () => window.clearTimeout(redirect);
    }, [remaining]);

    const totalSeconds = Math.ceil(remaining / 1000);
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;
    const units = [
        { value: days, label: 'DAYS' },
        { value: hours, label: 'HOURS' },
        { value: minutes, label: 'MINUTES' },
        { value: seconds, label: 'SECONDS' },
    ];

    return (
        <div className="countdown" role="timer" aria-label={`${days} days, ${hours} hours, ${minutes} minutes, ${seconds} seconds`}>
            {units.map(({ value, label }) => (
                <div className="countdown-unit" key={label}>
                    <strong>{String(value).padStart(2, '0')}</strong>
                    <span>{label}</span>
                </div>
            ))}
        </div>
    );
}
