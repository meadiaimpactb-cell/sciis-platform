<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\ListingDocumentType;
use App\Enums\ListingUpdateType;
use App\Http\Controllers\Api\V1\Directory\Concerns\OwnsListing;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\Listing;
use App\Models\ListingDocument;
use App\Models\ListingUpdate;
use App\Services\AuditLogger;
use App\Services\DocumentService;
use App\Services\Listings\ListingAlerts;
use App\Services\Listings\ListingEditor;
use App\Services\Listings\ListingEditorPresenter;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ENT — files of a profile (versions, access rules, who holds a copy) and its news. */
class WorkspaceFileController extends Controller
{
    use OwnsListing;

    public function __construct(private readonly ListingEditorPresenter $presenter, private readonly AuditLogger $audit) {}

    /** GET /me/listings/{listing}/documents */
    public function documents(Request $request, Listing $listing, ListingRequestPresenter $requests): JsonResponse
    {
        $this->reads($request, $listing);
        $rows = $listing->listingDocuments()->with('document')->latest('id')->get()->filter(fn (ListingDocument $d): bool => $d->document !== null);
        $shares = $listing->shares()->with(['document', 'user', 'request'])->latest('id')->limit(200)->get();

        return $this->ok([
            'documents' => $rows->map(fn (ListingDocument $d): array => $this->presenter->document($d))->values()->all(),
            'shares' => $shares->map(fn (DocumentShare $s): array => $requests->deck($s, 'company') + ['investor' => $s->user?->name, 'request_id' => $s->request?->uuid, 'shared_at' => $s->created_at?->toIso8601String()])->all(),
            'defaults' => ['access_days' => (int) setting('requests.deck_access_days', 14)],
        ]);
    }

    /** POST /me/listings/{listing}/documents — a new file, or a new version of the same type. */
    public function upload(Request $request, Listing $listing, DocumentService $documents): JsonResponse
    {
        $this->writes($request, $listing);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.(int) setting('documents.max_size_mb', 25) * 1024],
            'type' => ['required', Rule::in(ListingDocumentType::values())], 'title' => ['nullable', 'string', 'max:190'],
        ] + $this->accessRules());
        $type = ListingDocumentType::from($data['type']);
        $document = $documents->upload($request->file('file'), $request->user(), $listing, $type->documentKind(), $data['title'] ?? null);
        // Uploading a deck replaces the deck; «أخرى» files live side by side.
        if ($type !== ListingDocumentType::Other) {
            $listing->listingDocuments()->where('type', $type->value)->update(['is_current' => false]);
        }
        $row = $listing->listingDocuments()->create([
            'document_id' => $document->id, 'type' => $type, 'is_current' => true, 'access' => $data['access'] ?? ($type === ListingDocumentType::Summary ? 'members' : 'request'),
            'allow_download' => (bool) ($data['allow_download'] ?? false), 'access_days' => $data['access_days'] ?? null,
        ]);
        if ($listing->isPublished()) {
            app(ListingAlerts::class)->changed($listing, 'document', 'document:'.$document->id);
        }

        return $this->ok($this->presenter->document($row->load('document')), 201);
    }

    /** PATCH /me/listings/{listing}/documents/{document} — access rules, or bringing an older version back. */
    public function updateDocument(Request $request, Listing $listing, Document $document): JsonResponse
    {
        $this->writes($request, $listing);
        $row = $listing->listingDocuments()->where('document_id', $document->id)->firstOrFail();
        $data = $request->validate($this->accessRules() + ['is_current' => ['nullable', 'boolean'], 'title' => ['nullable', 'string', 'max:190']]);
        if (! empty($data['is_current']) && $row->type !== ListingDocumentType::Other) {
            $listing->listingDocuments()->where('type', $row->type->value)->whereKeyNot($row->id)->update(['is_current' => false]);
        }
        $row->fill(collect($data)->only(['access', 'allow_download', 'access_days', 'is_current'])->all())->save();
        if (filled($data['title'] ?? null)) {
            $document->update(['title' => $data['title']]);
        }
        $this->audit->log('listing.document_changed', $document, null, $data, $request->user());

        return $this->ok($this->presenter->document($row->refresh()->load('document')));
    }

    /** DELETE /me/listings/{listing}/documents/{document} — taken off the profile; copies already shared end too. */
    public function deleteDocument(Request $request, Listing $listing, Document $document, ListingRequestService $requests): JsonResponse
    {
        $this->writes($request, $listing);
        $row = $listing->listingDocuments()->where('document_id', $document->id)->firstOrFail();
        foreach ($listing->shares()->where('document_id', $document->id)->active()->get() as $share) {
            $requests->revokeShare($share, $request->user());
        }
        $row->delete();
        $this->audit->log('listing.document_removed', $document, null, ['type' => $row->type->value], $request->user());

        return response()->json(null, 204);
    }

    /** POST /me/document-shares/{share}/revoke */
    public function revokeShare(Request $request, DocumentShare $share, ListingRequestService $requests, ListingRequestPresenter $presenter): JsonResponse
    {
        $this->writes($request, $share->listing);
        $requests->revokeShare($share, $request->user());

        return $this->ok((array) $presenter->deck($share->refresh(), 'company'));
    }

    /** POST /me/document-shares/{share}/renew {days?} */
    public function renewShare(Request $request, DocumentShare $share, ListingRequestService $requests, ListingRequestPresenter $presenter): JsonResponse
    {
        $this->writes($request, $share->listing);
        $days = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:90']])['days'] ?? null;

        return $this->ok((array) $presenter->deck($requests->renewShare($share, $request->user(), $days !== null ? (int) $days : null), 'company'));
    }

    // ---------------------------------------------------------------- news of the company

    /** GET /me/listings/{listing}/updates */
    public function updates(Request $request, Listing $listing): JsonResponse
    {
        $this->reads($request, $listing);

        return response()->json(['data' => $listing->updates()->latest('published_on')->latest('id')->limit(200)->get()->map(fn (ListingUpdate $u): array => $this->presenter->update($u))->all()]);
    }

    /** POST /me/listings/{listing}/updates */
    public function storeUpdate(Request $request, Listing $listing, ListingEditor $editor): JsonResponse
    {
        $this->writes($request, $listing);

        return $this->ok($this->presenter->update($editor->addUpdate($listing, $request->user(), $request->validate(self::updateRules()))), 201);
    }

    /** PUT /me/listings/{listing}/updates/{update} — an edited item is reviewed again. */
    public function editUpdate(Request $request, Listing $listing, ListingUpdate $update): JsonResponse
    {
        $this->writes($request, $listing);
        abort_unless($update->listing_id === $listing->id, 404);
        $review = (bool) setting('directory.updates_require_review', true);
        $update->fill($request->validate(self::updateRules()) + ['status' => $review ? 'pending' : 'published', 'review_note' => null])->save();

        return $this->ok($this->presenter->update($update->refresh()));
    }

    /** DELETE /me/listings/{listing}/updates/{update} */
    public function deleteUpdate(Request $request, Listing $listing, ListingUpdate $update): JsonResponse
    {
        $this->writes($request, $listing);
        abort_unless($update->listing_id === $listing->id, 404);
        $this->audit->log('listing.update_deleted', $update, ['title' => $update->title_ar], null, $request->user());
        $update->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, array<int, mixed>> */
    public static function updateRules(): array
    {
        return [
            'type' => ['required', Rule::in(ListingUpdateType::values())], 'title_ar' => ['required', 'string', 'max:190'], 'title_en' => ['nullable', 'string', 'max:190'],
            'body_ar' => ['nullable', 'string', 'max:5000'], 'body_en' => ['nullable', 'string', 'max:5000'], 'outlet' => ['nullable', 'required_if:type,press', 'string', 'max:150'],
            'url' => ['nullable', 'required_if:type,press', 'url:http,https', 'max:500'], 'published_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'for_media_centre' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function accessRules(): array
    {
        return ['access' => ['nullable', 'in:members,request'], 'allow_download' => ['nullable', 'boolean'], 'access_days' => ['nullable', 'integer', 'min:1', 'max:90']];
    }
}
