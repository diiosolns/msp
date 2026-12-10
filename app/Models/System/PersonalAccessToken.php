<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class PersonalAccessToken extends Model
{
    protected $table = 'sys_personal_access_tokens';
    protected $hidden = ['token'];
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'last_used_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
    ]; }

}
