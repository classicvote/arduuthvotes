<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['email', 'temporary_link', 'token_hash', 'expires_at', 'used_at'])]
class TestUserTemporaryLink extends Model
{
    protected $table = 'test_user_temp_table';

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }
}
