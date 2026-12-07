import { ShieldCheck, Vote } from 'lucide-react';

type AuthPanelProps = {
    description: string;
};

export default function AuthPanel({ description }: AuthPanelProps) {
    return (
        <section className="auth-panel" aria-label="About the association election">
            <div className="auth-panel-content">
                <h1>Our Association.<br /><span>Our Voice.</span></h1>
                <p className="auth-subhead">{description}</p>
                <img className="hospital-photo" src={`${import.meta.env.BASE_URL}../images/uuth-bulding.png`} alt="University of Uyo Teaching Hospital" />
                <div className="auth-benefits">
                    <span><ShieldCheck aria-hidden="true" /> Verified member access</span>
                    <span><Vote aria-hidden="true" /> One ballot per member</span>
                </div>
            </div>
        </section>
    );
}
