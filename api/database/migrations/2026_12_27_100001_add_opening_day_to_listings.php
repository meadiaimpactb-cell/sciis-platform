<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An opportunity announced as «قريبًا» may carry the day it opens; an event can be pinned like any other article. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->date('opens_on')->nullable()->after('closes_on');
        });
        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('is_pinned')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('opens_on'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('is_pinned'));
    }
};
