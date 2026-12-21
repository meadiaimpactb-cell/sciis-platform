<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** INV — a bilateral meeting one member asks for; the council talks to the other member and arranges it. */
class MemberIntroduction extends Model
{
    use HasUuid;

    public const STATUSES = ['requested', 'arranged', 'declined'];

    protected $fillable = ['requester_user_id', 'target_user_id', 'note', 'status', 'council_note', 'handled_by'];

    protected $attributes = ['status' => 'requested'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
