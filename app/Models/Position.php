<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    public const SCOPE_GENERAL = 'general';

    public const SCOPE_HOUSE_OFFICERS_ONLY = 'house_officers_only';

    /**
     * Who may vote on a position. A general position is on every ballot; a
     * house-officers-only position is only on House Officers' ballots and is
     * not shown to other members.
     *
     * @var array<string, string>
     */
    public const VOTING_SCOPES = [
        self::SCOPE_GENERAL => 'All members',
        self::SCOPE_HOUSE_OFFICERS_ONLY => 'House Officers only',
    ];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['included' => 'boolean'];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class)->orderBy('display_order');
    }
}
