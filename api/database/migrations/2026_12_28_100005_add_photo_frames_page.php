<?php

declare(strict_types=1);

use App\Models\Page;
use App\Support\PhotoFrames;
use Illuminate\Database\Migrations\Migration;

/**
 * «براويز الصور»: the page that keeps the frame the council chose for the site's photographs (meta.frame,
 * App\Support\PhotoFrames). It starts with the frame taken from the council's mark, on section photographs and on
 * cards; the council changes it, or takes the frames away, from the panel (admin → content → «براويز الصور»).
 */
return new class extends Migration
{
    public function up(): void
    {
        PhotoFrames::page();
    }

    public function down(): void
    {
        Page::query()->where('slug', PhotoFrames::SLUG)->delete();
    }
};
