<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\Listing;
use App\Models\ListingDocument;
use App\Models\User;
use App\Services\Listings\ListingDirectory;
use App\Services\Listings\ListingFileStreamer;
use App\Services\Listings\ListingRequestService;
use App\Services\Listings\ListingViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** REQ — the document viewer: a session (short-lived signed address) is opened, then the bytes are streamed. */
class ListingFileController extends Controller
{
    private const MINUTES = 5;

    public function __construct(private readonly ListingFileStreamer $streamer, private readonly ListingRequestService $requests, private readonly ListingDirectory $directory) {}

    /** POST /directory/shares/{share}/session — the deck of an accepted request. */
    public function openShare(Request $request, DocumentShare $share): JsonResponse
    {
        abort_unless($share->user_id === $request->user()->id, 404);
        if (! $share->isActive()) {
            throw new DomainException(__('listings.errors.share_ended'), 'share_ended', 410);
        }
        $document = $share->document;
        abort_if($document === null, 404);
        $this->streamer->assertViewable($document);
        $this->requests->openShare($share, $request->user());

        return $this->ok($this->session($document, $request->user(), 's:'.$share->uuid, $share->allow_download) + [
            'share_id' => $share->uuid, 'request_id' => $share->request?->uuid, 'expires_at' => $share->expires_at->toIso8601String(), 'listing_name' => $share->listing->displayName(),
        ]);
    }

    /** POST /directory/shares/{share}/pages {pages: []} — the company sees totals only. */
    public function trackPages(Request $request, DocumentShare $share): JsonResponse
    {
        abort_unless($share->user_id === $request->user()->id && $share->isActive(), 404);
        $this->requests->trackPages($share, array_map('intval', $request->validate(['pages' => ['required', 'array', 'max:100'], 'pages.*' => ['integer', 'min:1']])['pages']));

        return response()->json(null, 204);
    }

    /** POST /directory/listings/{listing}/documents/{document}/session — files open to every member. */
    public function openDocument(Request $request, Listing $listing, Document $document): JsonResponse
    {
        $row = $this->memberFile($request->user(), $listing, $document);
        $this->streamer->assertViewable($document);

        return $this->ok($this->session($document, $request->user(), 'l:'.$listing->uuid, $row->allow_download) + [
            'share_id' => null, 'request_id' => null, 'expires_at' => null, 'listing_name' => $listing->displayName(),
        ]);
    }

    /** GET /directory/files/{document} (signed) — every right is checked again for the user the link was made for. */
    public function stream(Request $request, Document $document): Response
    {
        $user = User::query()->find($request->integer('u'));
        abort_unless($user !== null && $user->isActive(), 403);
        $download = $request->boolean('dl');
        [$kind, $id] = array_pad(explode(':', $request->string('g')->toString(), 2), 2, '');

        if ($kind === 's') {
            $share = DocumentShare::query()->where('uuid', $id)->first();
            abort_unless($share !== null && $share->isActive() && $share->user_id === $user->id && $share->document_id === $document->id, 403);
            $allowed = $share->allow_download;
        } else {
            $listing = Listing::query()->where('uuid', $id)->firstOrFail();
            $allowed = $this->memberFile($user, $listing, $document)->allow_download;
        }
        abort_if($download && ! $allowed, 403);
        $this->streamer->assertViewable($document);

        return $this->streamer->stream($document, $user, $download);
    }

    private function memberFile(User $user, Listing $listing, Document $document): ListingDocument
    {
        $viewer = ListingViewer::forUser($user);
        $staffOrOwner = $viewer->role === ListingViewer::STAFF || $listing->opportunity->isOwnedBy($user);
        abort_unless($staffOrOwner || ($viewer->isMember() && $this->directory->visible($listing->type, $viewer)->whereKey($listing->id)->exists()), 403);

        return ListingDocument::query()->where('listing_id', $listing->id)->where('document_id', $document->id)
            ->when(! $staffOrOwner, fn ($q) => $q->where('access', 'members')->where('is_current', true))->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function session(Document $document, User $viewer, string $grant, bool $download): array
    {
        $url = fn (bool $dl): string => URL::temporarySignedRoute('v1.directory.files.stream', now()->addMinutes(self::MINUTES), ['document' => $document->uuid, 'u' => $viewer->id, 'g' => $grant] + ($dl ? ['dl' => 1] : []));

        return [
            'url' => $url(false), 'download_url' => $download ? $url(true) : null, 'title' => $document->title, 'valid_minutes' => self::MINUTES,
            'watermark' => $viewer->name.' | '.now('Asia/Riyadh')->format('Y-m-d'),
        ];
    }
}
