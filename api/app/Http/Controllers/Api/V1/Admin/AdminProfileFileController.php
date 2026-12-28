<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\ProfileFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Admin → content → «الملف التعريفي»: the PDF the site header offers for download, in Arabic and in English. */
class AdminProfileFileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /admin/content/profile-file — the file kept for each language and the largest upload the server takes. */
    public function show(Request $request): JsonResponse
    {
        $this->assertCan($request);

        return $this->ok($this->state());
    }

    /** POST /admin/content/profile-file (multipart `file`: one PDF, `lang`: ar|en) — replaces the file of that language. */
    public function store(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $maxKb = ProfileFile::maxKb();
        $mb = (string) max(1, intdiv($maxKb, 1024));
        $request->validate([
            'lang' => ['required', Rule::in(ProfileFile::LANGS)],
            'file' => ['required', 'file', 'mimes:pdf', 'max:'.$maxKb],
        ], [
            'file.required' => __('messages.profile_file.choose'),
            'file.file' => __('messages.profile_file.choose'),
            'file.uploaded' => __('messages.profile_file.too_big', ['max' => $mb]),
            'file.mimes' => __('messages.profile_file.pdf_only'),
            'file.max' => __('messages.profile_file.too_big', ['max' => $mb]),
        ]);

        /** @var UploadedFile $upload */
        $upload = $request->file('file');
        $lang = (string) $request->input('lang');
        $file = ProfileFile::put($lang, $upload);
        $this->audit->log('content.profile_file_uploaded', ProfileFile::page(), null, ['lang' => $lang, 'name' => $file['name'], 'size' => $file['size']], $request->user());

        return response()->json(['data' => $this->state(), 'message' => __('messages.profile_file.saved')], 201);
    }

    /** DELETE /admin/content/profile-file/{lang} */
    public function destroy(Request $request, string $lang): JsonResponse
    {
        $this->assertCan($request);
        $old = ProfileFile::files()[$lang] ?? null;
        if ($old !== null) {
            ProfileFile::remove($lang);
            $this->audit->log('content.profile_file_removed', ProfileFile::page(), ['lang' => $lang, 'name' => $old['name'] ?? null], null, $request->user());
        }

        return response()->json(['data' => $this->state(), 'message' => __('messages.profile_file.removed')]);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return ['files' => ProfileFile::files(), 'max_mb' => max(1, intdiv(ProfileFile::maxKb(), 1024))];
    }

    private function assertCan(Request $request): void
    {
        if (! $request->user()->can('settings.manage')) {
            abort(403, __('messages.errors.forbidden'));
        }
    }
}
