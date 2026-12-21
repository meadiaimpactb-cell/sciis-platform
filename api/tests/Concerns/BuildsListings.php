<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\ListingCategory;
use App\Enums\ListingDocumentType;
use App\Enums\ListingType;
use App\Enums\MembershipTier;
use App\Models\Document;
use App\Models\Listing;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Listings\ListingAvailability;
use App\Services\Listings\ListingEditor;
use Database\Seeders\DirectoryDemoSeeder;
use Database\Seeders\Support\DirectorySamples;
use Illuminate\Support\Facades\Storage;

/** Published startups and opportunities with a complete profile, and members of both tiers. */
trait BuildsListings
{
    public function member(MembershipTier $tier = MembershipTier::Affiliate): User
    {
        $user = $this->approvedInvestor();
        $user->membership()->update(['tier' => $tier->value]);

        return $user->refresh();
    }

    public function partner(): User
    {
        return $this->member(MembershipTier::Partner);
    }

    /** @param array<string, mixed> $sample @param array<string, mixed> $options */
    public function startup(array $sample = [], array $options = [], ?User $owner = null): Listing
    {
        return $this->publish(ListingType::Startup, null, DirectorySamples::startup($sample), $options, $owner);
    }

    /** @param array<string, mixed> $sample @param array<string, mixed> $options */
    public function opportunityListing(string $category = 'real_estate', array $sample = [], array $options = [], ?User $owner = null): Listing
    {
        return $this->publish(ListingType::Opportunity, ListingCategory::from($category), DirectorySamples::opportunity($category, $sample), $options + ['early_access' => false], $owner);
    }

    /** @param array<string, mixed> $doc @param array<string, mixed> $options */
    private function publish(ListingType $type, ?ListingCategory $category, array $doc, array $options, ?User $owner): Listing
    {
        $owner ??= $this->entrepreneur();
        $application = Opportunity::factory()->eligible()->create(['owner_user_id' => $owner->id]);
        $editor = app(ListingEditor::class);
        $listing = $editor->createFor($application, $type, $category, $owner);
        $listing->forceFill(['draft' => $doc])->save();
        $editor->submit($listing, $owner, true);

        return $editor->publish($listing, $this->staff('super_admin'), $options)->refresh();
    }

    public function deck(Listing $listing, bool $download = false, ListingDocumentType $type = ListingDocumentType::Deck, string $access = 'request'): Document
    {
        Storage::fake('local');
        $bytes = DirectoryDemoSeeder::simplePdf(['Page one', 'Page two', 'Page three']);
        $path = 'listing/'.$listing->id.'/'.$type->value.'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $document = Document::factory()->create([
            'owner_user_id' => $listing->opportunity->owner_user_id, 'documentable_type' => 'listing', 'documentable_id' => $listing->id, 'path' => $path, 'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
        ]);
        $listing->listingDocuments()->create(['document_id' => $document->id, 'type' => $type, 'access' => $access, 'allow_download' => $download, 'is_current' => true]);

        return $document;
    }

    /** @return array<int, string> the next free meeting times */
    public function slots(Listing $listing, int $count = 3): array
    {
        return collect(app(ListingAvailability::class)->slots($listing->refresh()))->flatMap(fn (array $d): array => $d['slots'])->take($count)->values()->all();
    }

    /** @return array<string, bool> */
    public function consents(): array
    {
        return ['consent_confidentiality' => true, 'consent_identity' => true];
    }
}
