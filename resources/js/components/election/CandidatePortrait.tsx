import { useState } from 'react';

type CandidatePortraitProps = {
    name: string;
    photoUrl?: string | null;
    className?: string;
};

export default function CandidatePortrait({ name, photoUrl, className = '' }: CandidatePortraitProps) {
    const initials = name.replace(/^Dr\.\s*/i, '').split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    const [failedPhotoUrl, setFailedPhotoUrl] = useState<string | null>(null);
    const showPhoto = photoUrl !== null && photoUrl !== undefined && photoUrl !== failedPhotoUrl;

    return (
        <span className={`candidate-photo ${className}`} aria-hidden="true">
            {showPhoto
                ? <img src={photoUrl} alt="" loading="lazy" onError={() => setFailedPhotoUrl(photoUrl)} />
                : <span>{initials}</span>}
        </span>
    );
}
