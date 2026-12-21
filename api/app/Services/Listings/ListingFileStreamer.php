<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\DocumentAccessAction;
use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\DocumentWatermarker;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * REQ — bytes of a directory file for the in-platform viewer: PDF only, stamped with the viewer's name and the date on
 * every page, private and never cached. The file itself never gets a public address.
 */
class ListingFileStreamer
{
    public function __construct(private readonly DocumentService $documents, private readonly DocumentWatermarker $watermarker) {}

    public function assertViewable(Document $document): void
    {
        if ($document->mime !== 'application/pdf') {
            throw new DomainException(__('listings.errors.pdf_only'), 'pdf_only', 422);
        }
        abort_unless($document->isDownloadable(), 404);
    }

    public function stream(Document $document, User $viewer, bool $download): Response
    {
        $plain = '';
        try {
            foreach ($this->documents->plaintextChunks($document) as $chunk) {
                $plain .= $chunk;
            }
        } catch (\Throwable $e) {
            Log::error('Directory file could not be read', ['document' => $document->uuid, 'error' => $e->getMessage()]);
            abort(500, __('messages.documents.unreadable'));
        }

        $stamped = true;
        try {
            $bytes = $this->watermarker->stamp($plain, (string) $document->mime, $viewer);
        } catch (\Throwable $e) {
            // Some compressed PDFs cannot be rewritten: shown with the viewer's own overlay, never handed out as a file.
            Log::warning('Directory file shown without a stamped watermark', ['document' => $document->uuid, 'error' => $e->getMessage()]);
            $bytes = $plain;
            $stamped = false;
        }
        abort_if($download && ! $stamped, 422, __('messages.documents.watermark_failed'));
        $this->documents->logAccess($document, $viewer, $download ? DocumentAccessAction::Download : DocumentAccessAction::View);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => $download ? 'attachment; filename="'.$document->uuid.'.pdf"' : 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Watermarked' => $stamped ? '1' : '0',
        ]);
    }
}
