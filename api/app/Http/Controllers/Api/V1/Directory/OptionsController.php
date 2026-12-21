<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\EntityType;
use App\Enums\FeedbackOutcome;
use App\Enums\FocusArea;
use App\Enums\IndicatorFrequency;
use App\Enums\InvestorKind;
use App\Enums\ListingCategory;
use App\Enums\ListingDocumentType;
use App\Enums\ListingInstrument;
use App\Enums\ListingStage;
use App\Enums\ListingUpdateType;
use App\Enums\MembershipTier;
use App\Enums\RoundType;
use App\Http\Controllers\Controller;
use App\Models\ListingDismissal;
use App\Models\Membership;
use App\Services\Listings\ListingEditorPresenter;
use App\Services\Listings\ListingRequestService;
use App\Support\TicketBand;
use Illuminate\Http\JsonResponse;

/** GET /directory/options — labels of every fixed list of the directory forms, the founding seats and the membership terms. */
class OptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $list = fn (array $options): array => collect($options)->map(fn (string $label, string|int $key): array => ['key' => (string) $key, 'label' => $label])->values()->all();
        $texts = fn (string $group): array => $list((array) __('listings.'.$group));
        $seats = (int) setting('membership.founding_seats', 7);

        return $this->ok([
            'categories' => array_map(fn (ListingCategory $c): array => ['key' => $c->value, 'slug' => $c->slug(), 'label' => $c->label(), 'fact_sheet' => ListingEditorPresenter::factSheetFields($c)], ListingCategory::cases()),
            'focus_areas' => $list(FocusArea::options()),
            'stages' => $list(ListingStage::options()),
            'instruments' => $list(ListingInstrument::options()),
            'round_types' => $list(RoundType::options()),
            'entity_types' => $list(EntityType::options()),
            'investor_kinds' => $list(InvestorKind::options()),
            'tiers' => $list(MembershipTier::options()),
            'frequencies' => $list(IndicatorFrequency::options()),
            'update_types' => $list(ListingUpdateType::options()),
            'document_types' => $list(ListingDocumentType::options()),
            'feedback_outcomes' => $list(FeedbackOutcome::options()),
            'topics' => array_map(fn (string $t): array => ['key' => $t, 'label' => __('listings.topics.'.$t)], ListingRequestService::TOPICS),
            'formats' => $texts('formats'),
            'vision_tags' => $texts('vision_tags'),
            'valuation_kinds' => $texts('valuation_kinds'),
            'dismiss_reasons' => array_map(fn (string $r): array => ['key' => $r, 'label' => __('listings.dismiss_reasons.'.$r)], ListingDismissal::REASONS),
            'ticket_bands' => TicketBand::BOUNDS,
            'founding' => ['seats' => $seats, 'min' => (int) setting('membership.founding_seats_min', 5), 'taken' => min($seats, Membership::query()->where('is_founding_partner', true)->count())],
            // The two seats as the membership page shows them (amounts in riyals; benefits stay «proposed» until approved).
            'membership' => [
                'affiliate_fee' => (float) setting('membership.affiliate_fee', 10000),
                'partner_minimum' => (float) setting('membership.partner_minimum', 1000000),
                'founding_free' => (bool) setting('membership.founding_free', true),
                'benefits_approved' => (bool) setting('membership.benefits_approved', false),
            ],
        ]);
    }
}
