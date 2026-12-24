<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Media centre — what an article or an event needs beside its title and text: a short summary, a category, a pinned
 * article, the author of an event, and an event's place in English with its map or meeting link. The photo album and
 * the switches of what visitors see are kept in `meta` (gallery, display).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['news_posts', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->text('summary_ar')->nullable()->after('title_en');
                $table->text('summary_en')->nullable()->after('summary_ar');
                $table->string('category_ar', 120)->nullable()->after('summary_en');
                $table->string('category_en', 120)->nullable()->after('category_ar');
            });
        }
        Schema::table('news_posts', function (Blueprint $table): void {
            $table->boolean('is_pinned')->default(false);
        });
        Schema::table('events', function (Blueprint $table): void {
            $table->string('location_en')->nullable()->after('location');
            $table->string('location_url', 500)->nullable()->after('location_en');
            $table->string('author_name', 120)->nullable();
            $table->string('author_title', 160)->nullable();
            $table->text('author_bio')->nullable();
            $table->string('author_avatar_url', 500)->nullable();
            $table->string('author_linkedin_url', 500)->nullable();
        });

        // Published before the date became a field of the form: they get the day they were written.
        foreach (['news_posts', 'events'] as $name) {
            DB::table($name)->where('is_published', true)->whereNull('published_at')->update(['published_at' => DB::raw('created_at')]);
        }
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn(['location_en', 'location_url', 'author_name', 'author_title', 'author_bio', 'author_avatar_url', 'author_linkedin_url']);
        });
        Schema::table('news_posts', function (Blueprint $table): void {
            $table->dropColumn('is_pinned');
        });
        foreach (['news_posts', 'events'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['summary_ar', 'summary_en', 'category_ar', 'category_en']);
            });
        }
    }
};
