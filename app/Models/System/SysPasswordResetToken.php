<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SysPasswordResetToken extends Model
{
    protected $table = 'sys_password_reset_tokens';
    protected $hidden = ['token'];
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'created_at' => 'immutable_datetime',
    ]; }

}
