<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «مشاريعنا» — the projects of the group's companies shown on the public site: each with its logo, a short line, its
 * field and the address of its own website, so a visitor can open it and see it working. The council's team decides
 * which are shown, which lead the home page and in what order (admin → content → «مشاريعنا»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('name_ar', 190);
            $table->string('name_en', 190)->nullable();
            $table->string('summary_ar', 300)->nullable();      // one line under the name
            $table->string('summary_en', 300)->nullable();
            $table->text('description_ar')->nullable();         // the fuller paragraph of a featured project
            $table->text('description_en')->nullable();
            $table->string('sector_ar', 120)->nullable();       // free text; the page builds its filter from the fields in use
            $table->string('sector_en', 120)->nullable();
            $table->string('url', 500)->nullable();             // the project's own website (https)
            $table->jsonb('logo')->nullable();                  // {url, path, width, height}
            $table->jsonb('cover')->nullable();                 // {url, path, width, height}
            $table->string('brand_color', 7)->nullable();       // #RRGGBB
            $table->boolean('is_visible')->default(true)->index();
            $table->boolean('is_featured')->default(false);     // shown in the home page section
            $table->boolean('is_soon')->default(false);         // the website is not announced yet
            $table->unsignedInteger('sort')->default(0)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_projects');
    }
};
