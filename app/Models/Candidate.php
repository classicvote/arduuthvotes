<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Candidate extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified' => 'boolean'];
    }

    public function getNameAttribute(string $value): string
    {
        return Str::title(Str::squish($value));
    }

    public function setNameAttribute(string $value): void
    {
        $this->attributes['name'] = Str::title(Str::squish($value));
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        if (config('filesystems.disks.public.driver') === 'local') {
            return url('storage/'.$this->photo_path);
        }

        return Storage::disk('public')->url($this->photo_path);
    }
}
