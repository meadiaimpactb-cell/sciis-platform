<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * «طلبات اللقاءات التعريفية» — a visitor asked for a meeting that introduces one project of «مشاريعنا» and left a mobile
 * number and an e-mail. `status` is the team's own record of what happened next; `times` counts a visitor who asked
 * again about the same project before anyone answered (one row, not several).
 */
class ProjectMeetingRequest extends Model
{
    /** new → the team called or wrote → the meeting took place, or the request was closed without one. */
    public const STATUSES = ['new', 'contacted', 'met', 'closed'];

    /** The button of the public site that opens the form (web utils/siteButtons.ts): switched off, the form is closed. */
    public const BUTTON = 'portfolio.meeting';

    /** Who may read and answer the requests: the people who run the site's content, and the call desk. */
    public const PERMISSIONS = ['settings.manage', 'calls.manage'];

    protected $fillable = ['portfolio_project_id', 'project_name', 'phone', 'email', 'locale', 'status', 'note', 'times', 'requested_at', 'handled_by', 'handled_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'new', 'times' => 1, 'locale' => 'ar'];

    protected function casts(): array
    {
        return [
            'times' => 'integer',
            'requested_at' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(PortfolioProject::class, 'portfolio_project_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
