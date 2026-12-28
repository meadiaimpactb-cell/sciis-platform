<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\MembershipStatus;
use App\Enums\OpportunityStatus;
use App\Models\Event;
use App\Models\Faq;
use App\Models\KnowledgeResource;
use App\Models\Listing;
use App\Models\ListingUpdate;
use App\Models\Membership;
use App\Models\NewsPost;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Partner;
use App\Models\PortfolioProject;
use App\Models\Setting;
use App\Models\Story;
use App\Models\TaxonomyTerm;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** A short fingerprint of everything the public site shows: it changes whenever something a visitor sees was edited. */
class ContentVersion
{
    public static function current(): string
    {
        // Only what visitors see: logins (users.updated_at) and draft edits must not invalidate every visitor's page.
        $cms = [Page::class, NewsPost::class, Event::class, Faq::class, Story::class, Partner::class, KnowledgeResource::class, PortfolioProject::class, Setting::class, TaxonomyTerm::class];
        $parts = array_map(fn (string $model): string => $model::query()->max('updated_at').'#'.$model::query()->count(), $cms);
        // Pages are told apart by what they hold, not only by the time of the newest one: an editor that stores its
        // parts together (the join window: look, switches, words) saves several pages within one second.
        $parts[] = 'pages:'.sha1(serialize(Page::query()->toBase()->orderBy('id')->get(['id', 'slug', 'title_ar', 'title_en', 'body_ar', 'body_en', 'is_published', 'published_at', 'sort', 'meta'])->map(fn (object $row): array => (array) $row)->all()));
        // an article or event with a publishing date ahead appears by itself when its time comes
        foreach ([NewsPost::class, Event::class] as $model) {
            $parts[] = 'live:'.$model::query()->published()->count();
            // moving an article is not an edit of it (MediaOrder), so its place is counted here
            $parts[] = 'order:'.$model::query()->toBase()->selectRaw('COALESCE(SUM(id * sort), 0) as a, COALESCE(SUM(id * sort * sort), 0) as b')->get()->map(fn (object $r): string => "{$r->a}#{$r->b}")->first();
        }
        $listed = Opportunity::query()->where('status', OpportunityStatus::Eligible->value)->where('is_listed', true);
        $parts[] = 'featured:'.(clone $listed)->max('updated_at').'#'.$listed->count();
        $parts[] = 'stats:'.json_encode(self::stats());
        $profiles = Listing::query()->published();
        $parts[] = 'listings:'.(clone $profiles)->max('data_updated_at').'#'.(clone $profiles)->max('updated_at').'#'.$profiles->count();
        $parts[] = 'listing_updates:'.ListingUpdate::query()->published()->max('updated_at').'#'.ListingUpdate::query()->published()->count();
        // the founding seats taken, drawn on the membership page
        $parts[] = 'founding:'.Membership::query()->where('is_founding_partner', true)->count();

        return substr(sha1(implode('|', $parts)), 0, 16);
    }

    /**
     * Aggregated, non-personal figures (CMS-01).
     *
     * @return array<string, int>
     */
    public static function stats(): array
    {
        return Cache::remember('public.stats', 300, fn (): array => [
            'approved_investors' => Membership::query()->where('status', MembershipStatus::Approved->value)->count(),
            'registered_entrepreneurs' => User::query()->entrepreneurs()->count(),
            'opportunities_submitted' => Opportunity::query()->whereNotNull('submitted_at')->count(),
            'opportunities_eligible' => Opportunity::query()->whereIn('status', [OpportunityStatus::Eligible->value, ...array_map(fn ($s) => $s->value, OpportunityStatus::connectedOrLater())])->count(),
            'connections' => Opportunity::query()->whereIn('status', array_map(fn ($s) => $s->value, OpportunityStatus::connectedOrLater()))->count(),
            'sectors_covered' => Opportunity::query()->whereNotNull('submitted_at')->distinct('sector_id')->count('sector_id'),
        ]);
    }
}
