<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory\Concerns;

use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\Opportunity;
use Illuminate\Http\Request;

/** ACC-08 — an entity colleague may read the account's profiles; changing them needs the right to act for the entity. */
trait OwnsListing
{
    protected function reads(Request $request, Listing $listing): Listing
    {
        abort_unless(Opportunity::query()->ofAccount($request->user())->whereKey($listing->opportunity_id)->exists(), 404);

        return $listing;
    }

    protected function writes(Request $request, Listing $listing): Listing
    {
        $this->reads($request, $listing);
        abort_unless($listing->opportunity->isOwnedBy($request->user()), 403);

        return $listing;
    }

    /** A request the council is still checking does not exist for the company. */
    protected function companyRequest(Request $request, ListingRequest $listingRequest, bool $write = true): ListingRequest
    {
        $write ? $this->writes($request, $listingRequest->listing) : $this->reads($request, $listingRequest->listing);
        abort_unless(ListingRequest::query()->visibleToCompany()->whereKey($listingRequest->id)->exists(), 404);

        return $listingRequest;
    }
}
