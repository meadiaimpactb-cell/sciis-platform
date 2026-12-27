<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\DealStatus;
use App\Enums\ListingDocumentType;
use App\Enums\ListingInstrument;
use App\Enums\ListingType;
use App\Enums\RoundType;
use App\Models\Event;
use App\Models\Listing;
use App\Models\ListingBookmark;
use App\Models\ListingUpdate;
use App\Models\NewsPost;
use App\Models\TaxonomyTerm;
use App\Support\ListingFields;
use App\Support\TicketBand;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * DIR — what each viewer gets of a listing. A restricted value leaves the API either as its value or as
 * `{"locked": true, "reason": "members|pending|partners|request"}`; nothing else about it is sent.
 */
class ListingPresenter
{
    /** @var array<string, array<string, TaxonomyTerm>> */
    private array $terms = [];

    /** @var array<int, array<int, string>>|null user's bookmarks: listing id → kinds */
    private ?array $bookmarks = null;

    public function __construct(private readonly ListingMatcher $matcher) {}

    // ---------------------------------------------------------------- cards

    /** @param iterable<Listing> $listings @return array<int, array<string, mixed>> */
    public function cards(iterable $listings, ListingViewer $viewer): array
    {
        $rows = [];
        foreach ($listings as $listing) {
            $rows[] = $this->card($listing, $viewer);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function card(Listing $listing, ListingViewer $viewer): array
    {
        $startup = $listing->type === ListingType::Startup;
        $member = $viewer->isMember();
        $lock = $viewer->lockReason(ListingFields::MEMBERS, $listing);
        $hidden = $startup && ! $member && ! setting('directory.startups_public', true);
        $gate = fn (mixed $value): mixed => $lock === null ? $value : ListingViewer::locked($lock);

        $card = [
            'id' => $listing->uuid,
            'type' => $listing->type->value,
            'slug' => $hidden ? null : $listing->slug,
            'path' => $hidden ? null : $listing->path(),
            'name' => $hidden ? ListingViewer::locked($lock ?? 'members') : $listing->displayName(),
            'tagline' => $hidden ? null : $listing->tagline(),
            'logo_url' => $hidden ? null : $this->fileUrl($listing->logo_path),
            'cover_url' => $hidden ? null : $this->fileUrl($listing->cover_path),
            'category' => $listing->category !== null ? ['key' => $listing->category->value, 'slug' => $listing->category->slug(), 'label' => $listing->category->label()] : null,
            'sector' => $this->term($listing->sector),
            'region' => $this->term($listing->region),
            'city' => $listing->city,
            'stage' => $this->option($listing->stage),
            'evaluation' => $this->evaluation($listing),
            'impact' => $this->headlineIndicator($listing),
            'is_raising' => $listing->is_raising,
            'saved' => $this->bookmarked($listing, $viewer, 'save'),
            'followed' => $this->bookmarked($listing, $viewer, 'follow'),
            'published_at' => $listing->published_at?->toIso8601String(),
            'updated_at' => $listing->data_updated_at?->toIso8601String(),
            'early_access' => $viewer->isPartner() && $listing->isEarlyAccess(),
            'partners_only' => $listing->audience === Listing::AUDIENCE_PARTNERS,
            'ask_verified' => $this->isVerified($listing, 'ask'),
        ];

        if ($startup) {
            return $card + [
                'founded_year' => $listing->founded_year,
                'team_size' => $listing->team_size,
                'round_type' => $gate($this->option($listing->round_type)),
                'amount_sought' => $gate($listing->is_raising ? $listing->amount_sought : null),
                'min_ticket' => $gate($listing->is_raising ? $listing->min_ticket : null),
                'total_raised' => $gate($listing->total_raised),
                'last_round' => $gate($listing->last_round_on !== null ? [
                    'type' => $this->option($listing->last_round_type),
                    'amount' => $listing->last_round_amount,
                    'date' => $listing->last_round_on->toDateString(),
                ] : null),
                'closes_on' => $gate($listing->is_raising ? $listing->closes_on?->toDateString() : null),
            ];
        }

        $status = $listing->effectiveDealStatus();
        $content = (array) $listing->content;

        return $card + [
            'status' => ['key' => $status->value, 'label' => $status->label()],
            'opens_on' => $status === DealStatus::ComingSoon ? $listing->opens_on?->toDateString() : null,
            'entity_type' => $this->option($listing->entity_type),
            'entity_name' => $gate($this->t((array) ($content['entity'] ?? []), 'name')),
            'ticket_band' => TicketBand::of($listing->min_ticket),
            'min_ticket' => $gate($listing->min_ticket),
            'amount_sought' => $gate($listing->amount_sought),
            'amount_committed' => $gate($listing->amount_committed),
            'expected_return' => $gate($this->range($listing->expected_return_min, $listing->expected_return_max)),
            'instrument' => $gate($this->option($listing->instrument)),
            'added_value' => $gate($this->t((array) ($content['overview'] ?? []), 'added_value')),
            'closes_on' => $gate($listing->closes_on?->toDateString()),
        ];
    }

    // ---------------------------------------------------------------- profile

    /** Header + action panel + overview: everything the first paint of a profile needs. @return array<string, mixed> */
    public function profile(Listing $listing, ListingViewer $viewer): array
    {
        $content = (array) $listing->content;
        $basics = (array) ($content['basics'] ?? []);
        $startup = $listing->type === ListingType::Startup;

        return $this->card($listing, $viewer) + [
            'name_ar' => $listing->name_ar,
            'name_en' => $listing->name_en,
            'links' => array_filter([
                'website' => $basics['website'] ?? null, 'linkedin' => $basics['linkedin'] ?? null, 'x' => $basics['x'] ?? null,
                'instagram' => $basics['instagram'] ?? null, 'youtube' => $basics['youtube'] ?? null,
            ], fn ($v): bool => filled($v) && ($startup || $viewer->isMember())),
            'ask' => $this->ask($listing, $viewer),
            'overview' => $this->overview($listing, $viewer),
            'stale' => $listing->isStale(),
            'tabs' => $this->tabCounts($listing, $viewer),
            'contact_revealed' => $viewer->hasAcceptedRequest($listing),
            'viewer' => $viewer->tier(),
        ] + ($startup ? [] : [
            'fact_sheet' => $this->factSheet($listing, $viewer),
            'financials' => $this->financials($listing, $viewer),
            'impact_section' => $this->impact($listing, $viewer),
            'entity' => $this->entity($listing, $viewer),
            'evaluation_section' => $this->evaluationSection($listing, $viewer),
            'risks' => $this->risks($listing, $viewer),
            'location' => $this->location($listing, $viewer),
        ]);
    }

    /** @return array<string, mixed> */
    public function tab(Listing $listing, ListingViewer $viewer, string $tab): array
    {
        return match ($tab) {
            'overview' => $this->overview($listing, $viewer),
            'funding' => $this->funding($listing, $viewer),
            'results' => $this->results($listing, $viewer),
            'ask' => $this->ask($listing, $viewer),
            'impact' => $this->impact($listing, $viewer),
            'team' => $this->team($listing, $viewer),
            'news' => $this->news($listing),
            'documents' => $this->documents($listing, $viewer),
            'contact' => $this->contact($listing, $viewer),
            'fact_sheet' => $this->factSheet($listing, $viewer),
            'financials' => $this->financials($listing, $viewer),
            'entity' => $this->entity($listing, $viewer),
            'risks' => $this->risks($listing, $viewer),
            'location' => $this->location($listing, $viewer),
            default => [],
        };
    }

    /** @return array<string, mixed> */
    public function overview(Listing $listing, ListingViewer $viewer): array
    {
        $o = $this->section($listing, 'overview');
        $gate = $this->gate($listing, $viewer);
        $member = ListingFields::MEMBERS;
        $results = collect((array) ($this->section($listing, 'results')['years'] ?? []))->sortByDesc('year')->first();
        $money = $viewer->lockReason($member, $listing);

        return [
            'about' => $gate('overview.about', fn () => $this->t($o, 'about')),
            'problem' => $gate('overview.problem', fn () => $this->t($o, 'problem')),
            'solution' => $gate('overview.problem', fn () => $this->t($o, 'solution')),
            'business_model' => $listing->type === ListingType::Startup ? $gate('overview.business_model', fn () => $this->t($o, 'business_model')) : null,
            'milestones' => $listing->type === ListingType::Startup ? $gate('overview.milestones', fn () => collect((array) ($o['milestones'] ?? []))
                ->map(fn (array $m): array => ['date' => $m['date'] ?? null, 'title' => $this->t($m, 'title')])->sortByDesc('date')->values()->all()) : [],
            'highlights' => $listing->type !== ListingType::Startup ? null : [
                'total_raised' => $money === null ? $listing->total_raised : ListingViewer::locked($money),
                'last_round' => $money === null ? ($listing->last_round_on !== null ? ['type' => $this->option($listing->last_round_type), 'amount' => $listing->last_round_amount, 'date' => $listing->last_round_on->toDateString()] : null) : ListingViewer::locked($money),
                'last_revenue' => $gate('results.revenue', fn () => $results !== null && isset($results['revenue']) ? ['year' => (int) $results['year'], 'amount' => (float) $results['revenue']] : null),
                'customers' => $gate('results.customers', fn () => $results !== null ? ['year' => (int) ($results['year'] ?? 0), 'customers' => $results['customers'] ?? null, 'beneficiaries' => $results['beneficiaries'] ?? null] : null),
                'team_size' => $listing->team_size,
            ],
            'featured_indicator' => $this->headlineIndicator($listing),
            'latest_news' => array_slice($this->news($listing)['items'], 0, 3),
            'meta' => ['funding' => $this->meta($listing, 'funding'), 'results' => $this->meta($listing, 'results'), 'team' => $this->meta($listing, 'team')],
        ];
    }

    /** The action panel: current round or opportunity terms. @return array<string, mixed> */
    public function ask(Listing $listing, ListingViewer $viewer): array
    {
        $a = $this->section($listing, 'ask');
        $gate = $this->gate($listing, $viewer);
        $startup = $listing->type === ListingType::Startup;
        $open = $startup ? $listing->is_raising : true;

        return [
            'is_raising' => $open,
            'terms' => ! $open ? null : $gate('ask.round', fn (): array => [
                'round_type' => $this->option($listing->round_type),
                'instrument' => $this->option($listing->instrument),
                'amount_sought' => $listing->amount_sought,
                'amount_committed' => $listing->amount_committed,
                'committed_percent' => $listing->amount_sought > 0 ? min(100, (int) round(100 * (float) $listing->amount_committed / $listing->amount_sought)) : 0,
                'min_ticket' => $listing->min_ticket,
                'max_ticket' => $listing->max_ticket,
                'expected_return' => $this->range($listing->expected_return_min, $listing->expected_return_max),
                'tenor_months' => $listing->tenor_months,
                'closes_on' => $listing->closes_on?->toDateString(),
                'days_left' => $listing->closes_on !== null ? max(0, (int) today()->diffInDays($listing->closes_on, false)) : null,
                'investor_gets' => $this->t($a, 'investor_gets'),
                'timeline' => collect((array) ($a['timeline'] ?? []))->map(fn (array $m): array => ['date' => $m['date'] ?? null, 'title' => $this->t($m, 'title')])->values()->all(),
            ]),
            'use_of_funds' => ! $open ? [] : $gate('ask.use_of_funds', fn (): array => collect((array) ($a['use_of_funds'] ?? []))
                ->map(fn (array $r): array => ['item' => $this->t($r, 'item'), 'percent' => (float) ($r['percent'] ?? 0)])->values()->all()),
            // Shown only when the company chose to disclose it.
            'valuation' => $startup && $open && filled($a['valuation'] ?? null)
                ? $gate('ask.valuation', fn (): array => ['amount' => (float) $a['valuation'], 'kind' => $a['valuation_kind'] ?? 'pre_money', 'kind_label' => __('listings.valuation_kinds.'.($a['valuation_kind'] ?? 'pre_money'))]) : null,
            // Names only with the investor's own written consent (recorded by the company, checked by the council).
            'committed_investors' => $startup && $open ? $gate('ask.committed_investors', fn (): array => collect((array) ($a['committed_investors'] ?? []))
                ->filter(fn (array $i): bool => ! empty($i['consent']))->map(fn (array $i): array => ['name' => (string) $i['name']])->values()->all()) : [],
            'last_round' => ! $open ? $gate('funding.rounds', fn () => $listing->last_round_on !== null ? ['type' => $this->option($listing->last_round_type), 'amount' => $listing->last_round_amount, 'date' => $listing->last_round_on->toDateString()] : null) : null,
            'meta' => $this->meta($listing, 'ask'),
        ];
    }

    /** @return array<string, mixed> */
    public function funding(Listing $listing, ListingViewer $viewer): array
    {
        $f = $this->section($listing, 'funding');
        $gate = $this->gate($listing, $viewer);
        $rounds = collect((array) ($f['rounds'] ?? []))->sortByDesc('date')->values();

        return [
            'totals' => $gate('funding.rounds', fn (): array => ['total_raised' => $listing->total_raised, 'rounds_count' => $rounds->count()]),
            'rounds' => $gate('funding.rounds', fn (): array => $rounds->map(fn (array $r): array => [
                'date' => $r['date'] ?? null,
                'round_type' => $this->option(RoundType::tryFrom((string) ($r['round_type'] ?? ''))),
                'amount' => isset($r['amount']) ? (float) $r['amount'] : null,
                'instrument' => $this->option(ListingInstrument::tryFrom((string) ($r['instrument'] ?? ''))),
                'lead_investor' => ! empty($r['investors_consent']) ? ($r['lead_investor'] ?? null) : null,
                'investors' => ! empty($r['investors_consent']) ? array_values((array) ($r['investors'] ?? [])) : [],
                'undisclosed' => empty($r['investors_consent']) && (filled($r['lead_investor'] ?? null) || ! empty($r['investors'])),
                'source_url' => $r['source_url'] ?? null,
            ])->all()),
            'investors' => $gate('funding.investors', fn (): array => $rounds->filter(fn (array $r): bool => ! empty($r['investors_consent']))
                ->flatMap(fn (array $r): array => array_filter([$r['lead_investor'] ?? null, ...(array) ($r['investors'] ?? [])]))->unique()->values()->all()),
            'grants' => $gate('funding.grants', fn (): array => collect((array) ($f['grants'] ?? []))->sortByDesc('year')
                ->map(fn (array $g): array => ['name' => $this->t($g, 'name'), 'source' => $g['source'] ?? null, 'amount' => isset($g['amount']) ? (float) $g['amount'] : null, 'year' => $g['year'] ?? null])->values()->all()),
            'cap_table' => empty($f['cap_table']) ? null : $gate('funding.cap_table', fn (): array => collect((array) $f['cap_table'])
                ->map(fn (array $c): array => ['holder' => $this->t($c, 'holder'), 'percent' => (float) ($c['percent'] ?? 0)])->values()->all()),
            'meta' => $this->meta($listing, 'funding'),
        ];
    }

    /** @return array<string, mixed> */
    public function results(Listing $listing, ListingViewer $viewer): array
    {
        $r = $this->section($listing, 'results');
        $gate = $this->gate($listing, $viewer);
        $years = collect((array) ($r['years'] ?? []))->sortBy('year')->values();
        $series = fn (string ...$keys): array => $years->map(fn (array $y): array => ['year' => (int) ($y['year'] ?? 0), 'note' => $y['note'] ?? null]
            + collect($keys)->mapWithKeys(fn (string $k): array => [$k => isset($y[$k]) && $y[$k] !== '' ? (float) $y[$k] : null])->all())
            ->filter(fn (array $y): bool => collect($keys)->contains(fn (string $k): bool => $y[$k] !== null))->values()->all();

        return [
            'empty' => $years->isEmpty(),
            'years' => $years->pluck('year')->map(fn ($y): int => (int) $y)->all(),
            'revenue' => $gate('results.revenue', function () use ($series): array {
                $rows = $series('revenue');
                foreach ($rows as $i => $row) {
                    $prev = $rows[$i - 1]['revenue'] ?? null;
                    $rows[$i]['growth'] = $prev !== null && $prev > 0 ? round(100 * ($row['revenue'] - $prev) / $prev, 1) : null;
                }

                return $rows;
            }),
            'customers' => $gate('results.customers', fn (): array => $series('customers', 'beneficiaries')),
            'margin' => $gate('results.margin', fn (): array => $series('gross_margin')),
            'burn' => $years->contains(fn (array $y): bool => filled($y['burn'] ?? null) || filled($y['runway_months'] ?? null))
                ? $gate('results.burn', fn (): array => $series('burn', 'runway_months')) : null,
            'meta' => $this->meta($listing, 'results'),
        ];
    }

    /** @return array<string, mixed> */
    public function impact(Listing $listing, ListingViewer $viewer): array
    {
        $i = $this->section($listing, 'impact');
        $gate = $this->gate($listing, $viewer);

        return [
            'indicators' => $gate('impact.indicators', fn (): array => array_map(fn (array $row): array => $this->indicator($row), array_values((array) ($i['indicators'] ?? [])))),
            'beneficiaries' => $gate('impact.indicators', fn () => $this->t($i, 'beneficiaries')),
            'sdgs' => $this->termList('sdgs', (array) ($i['sdgs'] ?? [])),
            'vision_tags' => array_values(array_filter(array_map(fn ($k): ?string => is_string($k) && __('listings.vision_tags.'.$k) !== 'listings.vision_tags.'.$k ? __('listings.vision_tags.'.$k) : null, (array) ($i['vision_tags'] ?? [])))),
            'impact_areas' => $this->termList('causes', (array) ($listing->impact_areas ?? [])),
            'meta' => $this->meta($listing, 'impact'),
        ];
    }

    /** @return array<string, mixed> */
    public function team(Listing $listing, ListingViewer $viewer): array
    {
        $t = $this->section($listing, 'team');
        $gate = $this->gate($listing, $viewer);
        $group = fn (string $g): array => collect((array) ($t['members'] ?? []))->where('group', $g)->map(fn (array $m): array => [
            'name' => $m['name'] ?? '', 'role' => $this->t($m, 'role'), 'bio' => $this->t($m, 'bio'),
            'photo_url' => $this->fileUrl($m['photo'] ?? null), 'linkedin' => $m['linkedin'] ?? null,
        ])->values()->all();

        return [
            'founders' => $gate('team.members', fn (): array => $group('founder')),
            'board' => $gate('team.members', fn (): array => $group('board')),
            'advisors' => $gate('team.members', fn (): array => $group('advisor')),
            'headcount' => $gate('team.headcount', fn (): array => collect((array) ($t['headcount'] ?? []))->sortBy('year')
                ->map(fn (array $h): array => ['year' => (int) ($h['year'] ?? 0), 'count' => (int) ($h['count'] ?? 0)])->values()->all()),
            'jobs' => $gate('team.jobs', fn (): array => collect((array) ($t['jobs'] ?? []))
                ->map(fn (array $j): array => ['title' => $this->t($j, 'title'), 'url' => $j['url'] ?? null])->values()->all()),
            'meta' => $this->meta($listing, 'team'),
        ];
    }

    /** Company updates + media-centre articles and events linked to this listing, newest first. @return array{items: array<int, array<string, mixed>>, types: array<int, string>, years: array<int, int>} */
    public function news(Listing $listing): array
    {
        $listing->loadMissing(['updates' => fn ($q) => $q->where('status', 'published')]);
        $items = $listing->updates->where('status', 'published')->map(fn (ListingUpdate $u): array => $u->toItem());

        $posts = NewsPost::query()->published()->where('listing_id', $listing->id)->latest('published_at')->limit(50)->get()
            ->map(fn (NewsPost $p): array => [
                'id' => 'news-'.$p->id, 'type' => 'release', 'type_label' => __('enums.listing_update_type.release'), 'title' => $p->title(),
                'summary' => null, 'outlet' => __('listings.media_centre'), 'url' => '/news/'.$p->slug, 'external' => false, 'published_on' => $p->shows('date') ? $p->published_at?->toDateString() : null,
            ]);
        $events = Event::query()->published()->where('audience', 'public')->where('listing_id', $listing->id)->latest('starts_at')->limit(50)->get()
            ->map(fn (Event $e): array => [
                'id' => 'event-'.$e->id, 'type' => 'event', 'type_label' => __('enums.listing_update_type.event'), 'title' => $e->title(),
                'summary' => null, 'outlet' => $e->shows('location') ? $e->place() : null, 'url' => '/events/'.$e->slug, 'external' => false, 'published_on' => $e->shows('date') ? $e->starts_at?->toDateString() : null,
            ]);

        /** @var Collection<int, array<string, mixed>> $all */
        $all = collect($items->all())->concat($posts)->concat($events)->sortByDesc('published_on')->values();

        return [
            'items' => $all->all(),
            'types' => $all->pluck('type')->unique()->values()->all(),
            'years' => $all->map(fn (array $i): int => (int) substr((string) $i['published_on'], 0, 4))->filter()->unique()->sortDesc()->values()->all(),
        ];
    }

    /** One row per file: type, date, size and whether this viewer can open it — never a link. @return array<string, mixed> */
    public function documents(Listing $listing, ListingViewer $viewer): array
    {
        $listing->loadMissing('listingDocuments.document');
        $shares = $viewer->user !== null
            ? $listing->shares()->where('user_id', $viewer->user->id)->active()->get()->keyBy('document_id') : collect();

        return ['items' => $listing->listingDocuments->where('is_current', true)->filter(fn ($d): bool => $d->document !== null)
            ->sortBy(fn ($d): int => (int) array_search($d->type, ListingDocumentType::cases(), true))
            ->map(function ($d) use ($listing, $viewer, $shares): array {
                $share = $shares->get($d->document_id);
                $reason = $viewer->lockReason($d->access === 'members' ? ListingFields::MEMBERS : ListingFields::REQUEST, $listing);
                // A file kept "on request" opens through the request's own share, not merely because identities are known.
                if ($d->access === 'request' && $viewer->role !== ListingViewer::STAFF && $viewer->isMember() && $share === null) {
                    $reason = 'request';
                }

                return [
                    'id' => $d->document->uuid,
                    'type' => $d->type->value,
                    'type_label' => $d->type->label(),
                    'title' => $viewer->isMember() ? $d->document->title : $d->type->label(),
                    'version' => $d->document->version,
                    'size_bytes' => $d->document->size_bytes,
                    'uploaded_on' => $d->document->created_at?->toDateString(),
                    'access' => $d->access,
                    'state' => $reason === null ? 'open' : 'locked',
                    'reason' => $reason,
                    'share_id' => $share?->uuid,
                    'expires_at' => $share?->expires_at?->toIso8601String(),
                ];
            })->values()->all()];
    }

    /** @return array<string, mixed> */
    public function contact(Listing $listing, ListingViewer $viewer): array
    {
        $c = $this->section($listing, 'contact');
        $b = $this->section($listing, 'basics');
        $gate = $this->gate($listing, $viewer);
        $startup = $listing->type === ListingType::Startup;
        $closed = $startup ? null : $viewer->lockReason(ListingFields::MEMBERS, $listing);
        $open = fn (mixed $v): mixed => $closed === null ? $v : ListingViewer::locked($closed);

        return [
            'website' => $open($b['website'] ?? null),
            'email' => $open($c['public_email'] ?? null),
            'phone' => $gate('contact.phone', fn () => $c['phone'] ?? null),
            'address' => $gate('contact.address', fn (): array => ['text' => $this->t($c, 'address'), 'lat' => $c['lat'] ?? null, 'lng' => $c['lng'] ?? null]),
            'socials' => $open(array_filter(Arr::only($b, ['linkedin', 'x', 'instagram', 'youtube']))),
            'founder' => $gate('contact.founder', fn (): array => [
                'name' => $c['founder_name'] ?? $listing->opportunity->owner?->name,
                'email' => $c['founder_email'] ?? $listing->opportunity->owner?->email,
                'phone' => $c['founder_phone'] ?? $listing->opportunity->owner?->phone,
            ]),
        ];
    }

    // ---------------------------------------------------------------- opportunity sections

    /** @return array<string, mixed> */
    public function factSheet(Listing $listing, ListingViewer $viewer): array
    {
        $values = $this->section($listing, 'fact_sheet');
        $catalogue = ListingFields::factSheet($listing->category);
        $label = fn (string $key): string => __('listings.facts.'.$key);

        return [
            'labels' => array_map($label, array_keys($catalogue)),
            'rows' => $this->gate($listing, $viewer)('fact_sheet', fn (): array => collect($catalogue)
                ->filter(fn (array $spec, string $key): bool => filled($this->factValue($values, $key)))
                ->map(fn (array $spec, string $key): array => [
                    'key' => $key, 'label' => $label($key), 'kind' => $spec['kind'],
                    'value' => $spec['kind'] === 'choice' ? __('listings.choices.'.$key.'.'.$values[$key]) : (in_array($spec['kind'], ['number', 'percent', 'area', 'money'], true) ? (float) $values[$key] : $this->factValue($values, $key)),
                ])->values()->all()),
            'meta' => $this->meta($listing, 'fact_sheet'),
        ];
    }

    /** @return array<string, mixed> */
    public function financials(Listing $listing, ListingViewer $viewer): array
    {
        $f = $this->section($listing, 'financials');

        return [
            'data' => $this->gate($listing, $viewer)('financials', fn (): array => [
                'structure' => $this->t($f, 'structure'),
                'return_profile' => $this->t($f, 'return_profile'),
                'cash_flow' => $this->t($f, 'cash_flow'),
                'exit' => $this->t($f, 'exit'),
                'assumptions' => collect((array) ($f['assumptions'] ?? []))->map(fn (array $a): array => ['label' => $this->t($a, 'label'), 'value' => $a['value'] ?? null])->values()->all(),
            ]),
            'meta' => $this->meta($listing, 'financials'),
        ];
    }

    /** @return array<string, mixed> */
    public function entity(Listing $listing, ListingViewer $viewer): array
    {
        $e = $this->section($listing, 'entity');

        return [
            'type' => $this->option($listing->entity_type),
            'data' => $this->gate($listing, $viewer)('entity', fn (): array => [
                'name' => $this->t($e, 'name'),
                'about' => $this->t($e, 'about'),
                'license_no' => $e['license_no'] ?? null,
                'registration' => $e['registration'] ?? null,
                'governance' => $this->t($e, 'governance'),
                'past_projects' => collect((array) ($e['past_projects'] ?? []))->map(fn (array $p): array => ['title' => $this->t($p, 'title'), 'year' => $p['year'] ?? null])->values()->all(),
            ]),
            'meta' => $this->meta($listing, 'entity'),
        ];
    }

    /** @return array<string, mixed> */
    public function evaluationSection(Listing $listing, ListingViewer $viewer): array
    {
        $lock = $viewer->lockReason(ListingFields::MEMBERS, $listing);
        $summary = app()->getLocale() === 'en' && filled($listing->evaluation_summary_en) ? $listing->evaluation_summary_en : $listing->evaluation_summary_ar;

        return ['badge' => $this->evaluation($listing), 'summary' => $lock === null ? $summary : ListingViewer::locked($lock)];
    }

    public function risks(Listing $listing, ListingViewer $viewer): mixed
    {
        $r = $this->section($listing, 'risks');

        return $this->gate($listing, $viewer)('risks', fn (): array => collect((array) ($r['items'] ?? []))
            ->map(fn (array $i): array => ['risk' => $this->t($i, 'risk'), 'mitigation' => $this->t($i, 'mitigation')])->values()->all());
    }

    public function location(Listing $listing, ListingViewer $viewer): mixed
    {
        $l = $this->section($listing, 'location');
        if (! filled($this->t($l, 'address')) && ! filled($l['lat'] ?? null)) {
            return null;
        }

        return $this->gate($listing, $viewer)('location', fn (): array => ['text' => $this->t($l, 'address'), 'lat' => $l['lat'] ?? null, 'lng' => $l['lng'] ?? null]);
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{readiness: ?float, feasibility: ?float, impact: ?float, overall: float, date: ?string}|null */
    public function evaluation(Listing $listing): ?array
    {
        return $listing->score === null ? null : [
            'overall' => $listing->score, 'readiness' => $listing->score_readiness, 'feasibility' => $listing->score_feasibility,
            'impact' => $listing->score_impact, 'date' => $listing->evaluated_on?->toDateString(),
        ];
    }

    /** Source tag of a section's numbers: «متحقق منه من المجلس» or «مصرّح به». @return array{verified: bool, verified_on: ?string, as_of: ?string} */
    public function meta(Listing $listing, string $section): array
    {
        $v = $listing->verifications[$section] ?? null;

        return [
            'verified' => $v !== null,
            'verified_on' => is_array($v) ? ($v['at'] ?? null) : null,
            'as_of' => $this->section($listing, $section)['as_of'] ?? $listing->data_updated_at?->toDateString(),
        ];
    }

    public function isVerified(Listing $listing, string $section): bool
    {
        return isset($listing->verifications[$section]);
    }

    public function fileUrl(?string $path): ?string
    {
        return filled($path) ? Storage::disk('public')->url((string) $path) : null;
    }

    /** @param array<string, mixed> $row localized text `<key>_ar` / `<key>_en`, Arabic when no English was entered */
    public function t(array $row, string $key): ?string
    {
        $en = $row[$key.'_en'] ?? null;
        $value = app()->getLocale() === 'en' && filled($en) ? $en : ($row[$key.'_ar'] ?? null);

        return filled($value) ? (string) $value : null;
    }

    /** @return array{key: string, label: string}|null */
    private function option(?\BackedEnum $enum): ?array
    {
        return $enum === null ? null : ['key' => (string) $enum->value, 'label' => $enum->label()];
    }

    /** @return array{key: string, label: string}|null */
    private function term(?TaxonomyTerm $term): ?array
    {
        return $term === null ? null : ['key' => $term->key, 'label' => $term->label()];
    }

    /** @param array<int, mixed> $keys @return array<int, array{key: string, label: string}> */
    private function termList(string $group, array $keys): array
    {
        $this->terms[$group] ??= TaxonomyTerm::query()->group($group)->get()->keyBy('key')->all();

        return array_values(array_filter(array_map(fn ($k): ?array => $this->term($this->terms[$group][(string) $k] ?? null), $keys)));
    }

    /** @return array{min: ?float, max: ?float}|null */
    private function range(?float $min, ?float $max): ?array
    {
        return $min === null && $max === null ? null : ['min' => $min, 'max' => $max];
    }

    /** @return array<string, mixed> */
    private function section(Listing $listing, string $section): array
    {
        return (array) (((array) $listing->content)[$section] ?? []);
    }

    /** @param array<string, mixed> $values */
    private function factValue(array $values, string $key): mixed
    {
        return $this->t($values, $key) ?? ($values[$key] ?? null);
    }

    /** First indicator = the headline shown on cards. @return array<string, mixed>|null */
    private function headlineIndicator(Listing $listing): ?array
    {
        $first = ((array) ($this->section($listing, 'impact')['indicators'] ?? []))[0] ?? null;

        return is_array($first) ? $this->indicator($first) + ['verified' => $this->isVerified($listing, 'impact')] : null;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function indicator(array $row): array
    {
        $num = fn (string $k): ?float => isset($row[$k]) && $row[$k] !== '' ? (float) $row[$k] : null;

        return [
            'title' => $this->t($row, 'title'), 'unit' => $this->t($row, 'unit'),
            'baseline' => $num('baseline'), 'target' => $num('target'), 'current' => $num('current'),
            'source' => $this->t($row, 'source'),
            'frequency' => filled($row['frequency'] ?? null) ? ['key' => $row['frequency'], 'label' => __('enums.indicator_frequency.'.$row['frequency'])] : null,
            'last_reading_on' => $row['last_reading_on'] ?? null,
        ];
    }

    /** Value of a visibility key, or the locked marker — the value is only computed when it may be sent. */
    private function gate(Listing $listing, ListingViewer $viewer): \Closure
    {
        return function (string $key, \Closure $value) use ($listing, $viewer): mixed {
            $reason = $viewer->lockReason(ListingFields::level($listing->type, $key, $listing->visibility), $listing);

            return $reason === null ? $value() : ListingViewer::locked($reason);
        };
    }

    private function bookmarked(Listing $listing, ListingViewer $viewer, string $kind): bool
    {
        if ($viewer->user === null) {
            return false;
        }
        $this->bookmarks ??= ListingBookmark::query()->where('user_id', $viewer->user->id)->get()->groupBy('listing_id')
            ->map(fn ($rows): array => $rows->pluck('kind')->all())->all();

        return in_array($kind, $this->bookmarks[$listing->id] ?? [], true);
    }

    /** Badges of the profile tabs. @return array<string, int> */
    private function tabCounts(Listing $listing, ListingViewer $viewer): array
    {
        return [
            'news' => count($this->news($listing)['items']),
            'documents' => count($this->documents($listing, $viewer)['items']),
            'team' => count((array) ($this->section($listing, 'team')['members'] ?? [])),
            'impact' => count((array) ($this->section($listing, 'impact')['indicators'] ?? [])),
        ];
    }

    /** @return array{score: int, reasons: array<int, array{key: string, label: string}>}|null */
    public function match(Listing $listing, ListingViewer $viewer): ?array
    {
        return $viewer->user?->investorProfile !== null ? $this->matcher->assess($viewer->user->investorProfile, $listing) : null;
    }
}
