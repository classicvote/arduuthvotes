<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Election extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'suspended' => 'boolean',
            'show_countdown' => 'boolean',
            'participation_refresh_seconds' => 'integer',
            'approval_rule_confirmed_at' => 'immutable_datetime',
            'ballot_definition' => 'array',
            'ballot_definition_frozen_at' => 'immutable_datetime',
        ];
    }

    public function refreshIntervalSeconds(): int
    {
        $interval = (int) ($this->participation_refresh_seconds ?? 0);

        return in_array($interval, config('election.refresh_interval_options'), true)
            ? $interval
            : (int) config('election.default_refresh_interval_seconds');
    }

    public function resultsArePublished(): bool
    {
        return $this->closes_at !== null && ! $this->closes_at->isFuture();
    }

    /**
     * Whether voting is accepted right now under the server clock.
     */
    public function isAcceptingBallots(): bool
    {
        return ! $this->suspended
            && $this->lifecycle === 'open'
            && $this->opens_at !== null
            && $this->closes_at !== null
            && ! $this->opens_at->isFuture()
            && $this->closes_at->isFuture();
    }

    public function hasStoredBallots(): bool
    {
        return $this->ballotEnvelopes()->exists();
    }

    /**
     * Ballot configuration (positions, candidates, approval rule) is locked once
     * voting has started or any ballot has been stored.
     */
    public function ballotConfigurationIsLocked(): bool
    {
        return $this->suspended
            || $this->lifecycle === 'closed'
            || ($this->opens_at !== null && ! $this->opens_at->isFuture())
            || ($this->closes_at !== null && ! $this->closes_at->isFuture())
            || $this->hasStoredBallots()
            || $this->participations()->where('status', 'submitted')->exists();
    }

    public function pollStatus(): string
    {
        if ($this->suspended) {
            return 'suspended';
        }

        if ($this->lifecycle === 'closed') {
            return 'closed';
        }

        if ($this->opens_at === null || $this->closes_at === null) {
            return 'draft';
        }

        if (! $this->closes_at->isFuture()) {
            return 'closed';
        }

        if ($this->lifecycle === 'open') {
            return $this->opens_at->isFuture() ? 'scheduled' : 'open';
        }

        return 'draft';
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class)->orderBy('display_order');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(Participation::class);
    }

    public function electorEntries(): HasMany
    {
        return $this->hasMany(ElectorEntry::class);
    }

    public function ballotEnvelopes(): HasMany
    {
        return $this->hasMany(BallotEnvelope::class);
    }
}
