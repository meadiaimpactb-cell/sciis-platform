<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\DealStatus;
use App\Enums\ListingCategory;
use App\Enums\ListingType;
use App\Models\Listing;
use App\Models\ListingDocument;
use App\Models\ListingUpdate;
use App\Support\ListingFields;
use Illuminate\Support\Facades\Storage;

/** ENT / ADM — the editing view of a profile (owner workspace and council review). */
class ListingEditorPresenter
{
    public function __construct(private readonly ListingEditor $editor, private readonly ListingContent $content) {}

    /** One line of «ملفاتي». @return array<string, mixed> */
    public function summary(Listing $listing): array
    {
        $doc = $this->editor->working($listing);

        return [
            'id' => $listing->uuid,
            'type' => $listing->type->value,
            'workspace' => $listing->type->workspace(),
            'category' => $listing->category !== null ? ['key' => $listing->category->value, 'label' => $listing->category->label(), 'slug' => $listing->category->slug()] : null,
            'name' => $listing->displayName(),
            'logo_url' => $this->url($doc['basics']['logo'] ?? $listing->logo_path),
            'status' => $listing->status->value,
            'status_label' => $listing->status->label(),
            'review_state' => $this->editor->reviewState($listing),
            'review_note' => $listing->review_note,
            'submitted_at' => $listing->submitted_at?->toIso8601String(),
            'published_at' => $listing->published_at?->toIso8601String(),
            'path' => $listing->isPublished() ? $listing->path() : null,
            'deal_status' => $listing->effectiveDealStatus()->value,
            'deal_status_label' => $listing->effectiveDealStatus()->label(),
            'is_raising' => $listing->is_raising,
            'closes_on' => $listing->closes_on?->toDateString(),
            'is_stale' => $listing->isPublished() && $listing->isStale(),
            'data_updated_at' => $listing->data_updated_at?->toIso8601String(),
            'completeness' => $this->content->completeness($listing->type, $doc),
            'application' => [
                'id' => $listing->opportunity->uuid, 'reference_no' => $listing->opportunity->reference_no,
                'status' => $listing->opportunity->status->value, 'status_label' => $listing->opportunity->status->label(),
            ],
            'is_eligible' => $this->editor->isEligible($listing),
            'opens_on' => $listing->opens_on?->toDateString(),
            // «قريبًا» asks for less than an open opportunity
            'announce' => ['allowed' => $this->editor->canAnnounce($listing), 'missing' => $this->content->missingFor($listing->type, $doc, DealStatus::ComingSoon)],
            'opening_late' => $listing->isPublished() && $listing->deal_status === DealStatus::ComingSoon && $listing->opens_on?->lte(today()) === true,
        ];
    }

    /** Everything the editor needs in one call. @return array<string, mixed> */
    public function editor(Listing $listing, bool $canEdit = true): array
    {
        $doc = $this->editor->working($listing);
        $category = ListingCategory::tryFrom((string) ($doc['basics']['category'] ?? '')) ?? $listing->category;
        $changed = $this->editor->changedSections($listing);
        $state = $this->editor->reviewState($listing);
        $summary = $this->summary($listing);
        $missing = collect($summary['completeness']['missing'])->groupBy('section');

        return $summary + [
            'document' => (object) $doc,
            'files_base' => Storage::disk('public')->url(''),
            'sections' => array_map(fn (string $s): array => [
                'key' => $s, 'label' => __('listings.sections.'.$s), 'changed' => in_array($s, $changed, true), 'missing' => count($missing->get($s, [])),
                'verifiable' => in_array($s, ListingFields::VERIFIABLE[$listing->type->value], true),
                'verified_on' => ((array) $listing->verifications)[$s]['at'] ?? null,
            ], ListingFields::sections($listing->type)),
            'visibility' => ListingFields::visibilityCatalogue($listing->type, $listing->visibility),
            'fact_sheet_fields' => $listing->type === ListingType::Opportunity ? self::factSheetFields($category) : [],
            'can' => [
                'edit' => $canEdit,
                'submit' => $canEdit && $listing->draft !== null && $state !== 'in_review' && $summary['completeness']['missing'] === [] && $summary['is_eligible'],
                'close_round' => $canEdit && $listing->isPublished() && ($listing->type === ListingType::Startup ? $listing->is_raising : $listing->deal_status->value === 'open'),
                'confirm_data' => $canEdit && $listing->isPublished(),
            ],
        ];
    }

    /** Inputs of a fact sheet with labels. @return array<int, array<string, mixed>> */
    public static function factSheetFields(?ListingCategory $category): array
    {
        return collect(ListingFields::factSheet($category))->map(fn (array $spec, string $key): array => [
            'key' => $key, 'label' => __('listings.facts.'.$key), 'kind' => $spec['kind'],
            'choices' => array_map(fn (string $c): array => ['key' => $c, 'label' => __('listings.choices.'.$key.'.'.$c)], $spec['choices']),
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function document(ListingDocument $row): array
    {
        $doc = $row->document;

        return [
            'id' => $doc?->uuid, 'type' => $row->type->value, 'type_label' => $row->type->label(), 'title' => $doc?->title, 'version' => $doc?->version, 'mime' => $doc?->mime,
            'size_bytes' => $doc?->size_bytes, 'uploaded_at' => $doc?->created_at?->toIso8601String(), 'scan' => $doc?->scan_result?->value, 'ready' => $doc?->isDownloadable() ?? false,
            'is_current' => $row->is_current, 'access' => $row->access, 'allow_download' => $row->allow_download, 'access_days' => $row->access_days,
        ];
    }

    /** @return array<string, mixed> */
    public function update(ListingUpdate $u): array
    {
        return $u->toItem() + [
            'title_ar' => $u->title_ar, 'title_en' => $u->title_en, 'body_ar' => $u->body_ar, 'body_en' => $u->body_en, 'status' => $u->status, 'status_label' => __('listings.update_status.'.$u->status),
            'review_note' => $u->review_note, 'for_media_centre' => (bool) $u->for_media_centre, 'in_media_centre' => $u->news_post_id !== null, 'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    private function url(?string $path): ?string
    {
        return $path !== null && $path !== '' ? Storage::disk('public')->url($path) : null;
    }
}
