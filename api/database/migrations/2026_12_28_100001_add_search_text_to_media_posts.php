<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\NewsPost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Media centre search: the words of each article in one normalised column, kept up to date on every save (IsMediaPost). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['news_posts', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->text('search_text')->nullable();
            });
        }
        foreach ([NewsPost::class, Event::class] as $model) {
            // written straight to the table: filling the column is not an edit, so «last updated» stays as it was
            $model::query()->chunkById(100, fn ($posts) => $posts->each(fn ($post) => DB::table($post->getTable())->where('id', $post->id)->update(['search_text' => $post->searchText()])));
        }
    }

    public function down(): void
    {
        foreach (['news_posts', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('search_text');
            });
        }
    }
};
