<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** CALL — a staff member's own shortlist: 1 = on the list, -1 = left out. */
class CallMark extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'value'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'value' => 'integer'];
    }
}
