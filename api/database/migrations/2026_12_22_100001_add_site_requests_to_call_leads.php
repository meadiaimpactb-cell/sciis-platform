<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CALL — where an organisation came from: a file, added by hand, or its own «request a call» on the site. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_leads', function (Blueprint $table): void {
            $table->string('origin', 10)->default('file')->index(); // file | manual | site
            $table->string('reference_no', 20)->nullable()->unique(); // given to who asked on the site
        });
        DB::table('call_leads')->whereNull('source_key')->update(['origin' => 'manual']);
    }

    public function down(): void
    {
        Schema::table('call_leads', function (Blueprint $table): void {
            $table->dropUnique(['reference_no']);
            $table->dropIndex(['origin']);
            $table->dropColumn(['origin', 'reference_no']);
        });
    }
};
