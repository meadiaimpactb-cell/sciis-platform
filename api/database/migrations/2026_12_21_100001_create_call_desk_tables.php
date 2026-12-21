<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * CALL — the council's call desk: the organisations that applied to a programme, what they answer on the phone, and the
 * call guide (questions, points, texts) the team edits itself. Scores are never stored: they follow the published guide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_guides', function (Blueprint $table): void {
            $table->id(); // the newest row is the published guide
            $table->json('content');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('call_leads', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('source_key', 40)->nullable()->unique(); // same row of the same file = same lead
            $table->unsignedInteger('source_row')->nullable()->index();
            $table->string('name', 190);
            $table->string('licence_no', 40)->nullable()->index();
            $table->string('founded_on', 20)->nullable(); // as written: Gregorian or Hijri
            $table->string('region', 80)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('entity_type', 80)->nullable();
            $table->string('sector', 80)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_role', 150)->nullable();
            $table->string('phone', 40)->nullable()->index();
            $table->string('email', 190)->nullable()->index();
            $table->json('application')->nullable(); // the long answers of the application form
            $table->string('status', 40)->default('new');
            $table->date('next_on')->nullable()->index();
            $table->text('notes')->nullable();
            $table->json('answers')->nullable(); // question id → option id(s) | text | number | date
            $table->foreignId('worked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('worked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('call_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_lead_id')->constrained('call_leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // One person's shortlist: 1 = on my list, -1 = left out.
        Schema::create('call_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('call_lead_id')->constrained('call_leads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->tinyInteger('value');
            $table->unique(['call_lead_id', 'user_id']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('calls.manage', 'api');
        Role::query()->where('name', 'super_admin')->where('guard_name', 'api')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['call_marks', 'call_attempts', 'call_leads', 'call_guides'] as $table) {
            Schema::dropIfExists($table);
        }
        Permission::query()->where('name', 'calls.manage')->where('guard_name', 'api')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
