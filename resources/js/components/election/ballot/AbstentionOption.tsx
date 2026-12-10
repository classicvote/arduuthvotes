import { Check } from 'lucide-react';

type AbstentionOptionProps = { groupName: string; selected: boolean; onSelect: () => void };

export default function AbstentionOption({ groupName, selected, onSelect }: AbstentionOptionProps) {
    return (
        <label className={`vb-abstain ${selected ? 'is-selected' : ''}`}>
            <input className="vb-radio" type="radio" name={groupName} value="abstain" checked={selected} onChange={onSelect} />
            <span className="vb-abstain-box" aria-hidden="true">{selected && <Check strokeWidth={3} />}</span>
            <span>Abstain for this position</span>
        </label>
    );
}
