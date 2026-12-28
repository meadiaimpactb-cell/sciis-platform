<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Support\ProfileFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /public/profile-file?lang=ar|en — «الملف التعريفي» of the site header. Always answered as a download under the
 * name the council's file had, from whatever address the site is served, and never an old copy: the file a visitor
 * gets is the one kept at that moment.
 */
class ProfileFileController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $file = ProfileFile::for($request->query('lang') === 'en' ? 'en' : 'ar');
        abort_if($file === null, 404, __('messages.profile_file.none'));

        return Storage::disk('public')->download($file['path'], (string) ($file['name'] ?? 'profile.pdf'), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-cache',
        ]);
    }
}
