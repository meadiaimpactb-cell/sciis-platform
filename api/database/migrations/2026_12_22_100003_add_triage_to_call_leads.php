<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CALL — what the team concludes about an organisation, added by the council in its second version of the guide: needs
 * more information / ready to invest, the exceptional ones on a fast track with an account manager, the notes of the
 * meeting (formatted text) and the quick note of the shortlist. Unlike the shortlist stars these belong to the whole team.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_leads', function (Blueprint $table): void {
            $table->string('outcome', 10)->nullable()->index(); // info | ready
            $table->boolean('exceptional')->default(false)->index();
            $table->string('account_manager', 150)->nullable();
            $table->mediumText('meeting_notes')->nullable(); // cleaned on the way in (App\Support\RichText)
            $table->timestamp('meeting_notes_at')->nullable();
            $table->foreignId('meeting_notes_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('todo')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // who added it by hand
        });
    }

    public function down(): void
    {
        Schema::table('call_leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('meeting_notes_by');
            $table->dropIndex(['exceptional']);
            $table->dropIndex(['outcome']);
            $table->dropColumn(['outcome', 'exceptional', 'account_manager', 'meeting_notes', 'meeting_notes_at', 'todo']);
        });
    }
};
