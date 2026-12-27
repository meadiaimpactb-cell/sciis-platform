<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DealStatus;
use App\Enums\EntityType;
use App\Enums\ListingCategory;
use App\Enums\ListingInstrument;
use App\Enums\ListingStage;
use App\Enums\ListingStatus;
use App\Enums\ListingType;
use App\Enums\RoundType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * DIR — a directory entry: the published profile of an application (startup or impact opportunity).
 *
 * @property int $id
 * @property string $uuid
 * @property int $opportunity_id
 * @property ListingType $type
 * @property ?ListingCategory $category
 * @property string $slug
 * @property ListingStatus $status
 * @property DealStatus $deal_status
 * @property string $audience
 * @property ?array<string, mixed> $content
 * @property ?array<string, mixed> $draft
 * @property ?array<string, string> $visibility
 * @property ?array<string, mixed> $verifications
 * @property ?array<string, mixed> $availability
 * @property-read Opportunity $opportunity
 */
class Listing extends Model
{
    use HasUuid, SoftDeletes;

    public const AUDIENCE_ALL = 'all_members';

    public const AUDIENCE_PARTNERS = 'partners_only';

    protected $fillable = [
        'opportunity_id', 'type', 'category', 'slug', 'status', 'audience', 'deal_status',
        'name_ar', 'name_en', 'tagline_ar', 'tagline_en', 'logo_path', 'cover_path', 'sector_id', 'region_id', 'stage', 'city',
        'entity_type', 'founded_year', 'team_size', 'is_raising', 'round_type', 'instrument', 'amount_sought', 'amount_committed',
        'min_ticket', 'max_ticket', 'expected_return_min', 'expected_return_max', 'tenor_months', 'closes_on', 'opens_on', 'total_raised',
        'last_round_on', 'last_round_type', 'last_round_amount', 'impact_areas', 'search_text',
        'score', 'score_readiness', 'score_feasibility', 'score_impact', 'evaluation_summary_ar', 'evaluation_summary_en', 'evaluated_on',
        'content', 'draft', 'visibility', 'verifications', 'availability',
        'review_note', 'submitted_at', 'owner_approved_at', 'published_by', 'published_at', 'early_access_until', 'data_updated_at', 'stale_reminded_at',
    ];

    protected $attributes = ['status' => 'draft', 'deal_status' => 'open', 'audience' => self::AUDIENCE_ALL, 'is_raising' => false];

    protected function casts(): array
    {
        return [
            'type' => ListingType::class,
            'category' => ListingCategory::class,
            'status' => ListingStatus::class,
            'deal_status' => DealStatus::class,
            'stage' => ListingStage::class,
            'entity_type' => EntityType::class,
            'round_type' => RoundType::class,
            'last_round_type' => RoundType::class,
            'instrument' => ListingInstrument::class,
            'founded_year' => 'integer',
            'team_size' => 'integer',
            'is_raising' => 'boolean',
            'amount_sought' => 'float',
            'amount_committed' => 'float',
            'min_ticket' => 'float',
            'max_ticket' => 'float',
            'expected_return_min' => 'float',
            'expected_return_max' => 'float',
            'tenor_months' => 'integer',
            'total_raised' => 'float',
            'last_round_amount' => 'float',
            'score' => 'float',
            'score_readiness' => 'float',
            'score_feasibility' => 'float',
            'score_impact' => 'float',
            'closes_on' => 'date',
            'opens_on' => 'date',
            'last_round_on' => 'date',
            'evaluated_on' => 'date',
            'impact_areas' => 'array',
            'content' => 'array',
            'draft' => 'array',
            'visibility' => 'array',
            'verifications' => 'array',
            'availability' => 'array',
            'submitted_at' => 'datetime',
            'owner_approved_at' => 'datetime',
            'published_at' => 'datetime',
            'early_access_until' => 'datetime',
            'data_updated_at' => 'datetime',
            'stale_reminded_at' => 'datetime',
        ];
    }

    // ---------------------------------------------------------------- relations

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'sector_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'region_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ListingUpdate::class);
    }

    public function listingDocuments(): HasMany
    {
        return $this->hasMany(ListingDocument::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ListingRequest::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(ListingBookmark::class);
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    public function newsPosts(): HasMany
    {
        return $this->hasMany(NewsPost::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    // ---------------------------------------------------------------- scopes

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('listings.status', ListingStatus::Published->value)->whereNotNull('listings.published_at');
    }

    public function scopeOfType(Builder $query, ListingType $type): Builder
    {
        return $query->where('listings.type', $type->value);
    }

    /** Open for new requests: neither funded nor closed, closing date not passed. */
    public function scopeOpenDeals(Builder $query): Builder
    {
        return $query->where('deal_status', DealStatus::Open->value)
            ->where(fn (Builder $q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }

    /** What the home page may show: open now, or announced as coming soon. */
    public function scopeUpcomingOrOpen(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('deal_status', DealStatus::ComingSoon->value)->orWhere(fn (Builder $w) => $w->openDeals()));
    }

    /** Open first, then coming soon, then everything that takes no requests any more. */
    public function scopeLiveFirst(Builder $query): Builder
    {
        return $query->orderByRaw("CASE deal_status WHEN 'open' THEN 0 WHEN 'coming_soon' THEN 1 WHEN 'negotiating' THEN 2 WHEN 'paused' THEN 3 ELSE 4 END");
    }

    // ---------------------------------------------------------------- helpers

    public function isPublished(): bool
    {
        return $this->status === ListingStatus::Published && $this->published_at !== null;
    }

    public function displayName(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name_ar;
    }

    public function tagline(?string $locale = null): ?string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->tagline_en) ? $this->tagline_en : $this->tagline_ar;
    }

    /** Public path of the profile on the website (no locale prefix). */
    public function path(): string
    {
        return $this->type === ListingType::Startup
            ? '/startups/'.$this->slug
            : '/opportunities/'.($this->category?->slug() ?? 'real-estate').'/'.$this->slug;
    }

    /** Status chip, with the computed «تُغلق قريبًا» and an expired closing date counted as closed. */
    public function effectiveDealStatus(): DealStatus
    {
        if ($this->deal_status !== DealStatus::Open) {
            return $this->deal_status;
        }
        if ($this->closes_on !== null && $this->closes_on->lt(today())) {
            return DealStatus::Closed;
        }
        if ($this->closes_on !== null && $this->closes_on->lte(today()->addDays((int) setting('directory.closing_soon_days', 14)))) {
            return DealStatus::ClosingSoon;
        }

        return DealStatus::Open;
    }

    /** The numbers are older than the configured limit. */
    public function isStale(): bool
    {
        $days = (int) setting('directory.stale_after_days', 120);

        return $days > 0 && $this->data_updated_at !== null && $this->data_updated_at->lt(now()->subDays($days));
    }

    public function isEarlyAccess(): bool
    {
        return $this->early_access_until !== null && $this->early_access_until->isFuture();
    }
}
