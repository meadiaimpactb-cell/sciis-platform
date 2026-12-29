<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «طلبات اللقاءات التعريفية» — a visitor of «مشاريعنا» asks for a meeting that introduces one project and leaves a mobile
 * number and an e-mail (the button «اطلب لقاءً تعريفيًا» on every project). The council's team reads the requests in
 * admin → «طلبات اللقاءات التعريفية», calls back and keeps the state of each one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_meeting_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portfolio_project_id')->nullable()->constrained('portfolio_projects')->nullOnDelete();
            $table->string('project_name', 190);                 // the project's name when asked: it stays if the project is renamed or deleted
            $table->string('phone', 20);                         // E.164
            $table->string('email', 190);
            $table->string('locale', 5)->default('ar');          // the language the visitor was reading
            $table->string('status', 20)->default('new')->index();
            $table->text('note')->nullable();                    // the team's own note, never shown to the visitor
            $table->unsignedSmallInteger('times')->default(1);   // asked again before anyone answered: one row, counted
            $table->timestamp('requested_at')->index();          // the last time the visitor asked
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['portfolio_project_id', 'phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_meeting_requests');
    }
};
