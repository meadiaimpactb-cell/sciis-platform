<?php

declare(strict_types=1);

use App\Models\Page;
use App\Support\ProfileFile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * «الملف التعريفي»: the page that keeps the council's profile PDF (meta.files, App\Support\ProfileFile), which the site
 * header offers for download. It starts with the platform's own trial file, so the button can be tried at once; the
 * council replaces it from the panel (admin → content → «الملف التعريفي»).
 */
return new class extends Migration
{
    public function up(): void
    {
        ProfileFile::page();
        // tests keep their own files (Storage::fake) and never write on the real disk
        if (! app()->runningUnitTests()) {
            ProfileFile::installSample();
        }
    }

    public function down(): void
    {
        Page::query()->where('slug', ProfileFile::SLUG)->get()->each(function (Page $page): void {
            foreach (array_filter(ProfileFile::files((array) $page->meta)) as $file) {
                // the council's own file stays: only the trial one leaves with the page
                if (empty($file['sample'])) {
                    return;
                }
                Storage::disk('public')->delete($file['path']);
            }
            $page->delete();
        });
    }
};
