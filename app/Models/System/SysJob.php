<?php

namespace App\Models\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SysJob extends Model
{
    protected $table = 'sys_jobs';
    protected $guarded = ['id'];
    protected function casts(): array { return [
        'attempts' => 'integer',
    ]; }

}
