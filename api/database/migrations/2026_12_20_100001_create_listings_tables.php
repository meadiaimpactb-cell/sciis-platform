<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DIR — the public directory (startups + impact opportunities). A listing is the published profile of an application
 * (`opportunities` keeps the workflow, the evaluation, the files and the agreements). The profile itself is one
 * document per language-aware section (`content`), edited in `draft` and copied over on publication; the columns the
 * directory filters and sorts on are projected from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('opportunity_id')->unique()->constrained('opportunities')->cascadeOnDelete();
            $table->string('type', 20)->index(); // startup | opportunity
            $table->string('category', 30)->nullable()->index(); // real_estate | waqf | heritage_tourism | professional
            $table->string('slug', 160)->unique();
            $table->string('status', 20)->default('draft')->index(); // draft | in_review | changes_requested | published | unlisted
            $table->string('audience', 20)->default('all_members'); // all_members | partners_only
            $table->string('deal_status', 20)->default('open'); // open | funded | closed

            // Projection of `content` (set on publication).
            $table->string('name_ar', 190);
            $table->string('name_en', 190)->nullable();
            $table->string('tagline_ar', 280)->nullable();
            $table->string('tagline_en', 280)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->foreignId('sector_id')->nullable()->constrained('taxonomy_terms')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('taxonomy_terms')->nullOnDelete();
            $table->string('stage', 20)->nullable()->index(); // seed | growth | expansion
            $table->string('city', 100)->nullable();
            $table->string('entity_type', 20)->nullable(); // association | waqf | company
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->unsignedInteger('team_size')->nullable();
            $table->boolean('is_raising')->default(false)->index();
            $table->string('round_type', 30)->nullable();
            $table->string('instrument', 30)->nullable();
            $table->decimal('amount_sought', 15, 2)->nullable();
            $table->decimal('amount_committed', 15, 2)->nullable();
            $table->decimal('min_ticket', 15, 2)->nullable();
            $table->decimal('max_ticket', 15, 2)->nullable();
            $table->decimal('expected_return_min', 6, 2)->nullable();
            $table->decimal('expected_return_max', 6, 2)->nullable();
            $table->unsignedSmallInteger('tenor_months')->nullable();
            $table->date('closes_on')->nullable();
            $table->decimal('total_raised', 15, 2)->nullable();
            $table->date('last_round_on')->nullable();
            $table->string('last_round_type', 30)->nullable();
            $table->decimal('last_round_amount', 15, 2)->nullable();
            $table->json('impact_areas')->nullable(); // taxonomy `causes` keys
            $table->text('search_text')->nullable();

            // Council evaluation shown on the badge (0-5), never editable by the owner.
            $table->decimal('score', 3, 2)->nullable();
            $table->decimal('score_readiness', 3, 2)->nullable();
            $table->decimal('score_feasibility', 3, 2)->nullable();
            $table->decimal('score_impact', 3, 2)->nullable();
            $table->text('evaluation_summary_ar')->nullable();
            $table->text('evaluation_summary_en')->nullable();
            $table->date('evaluated_on')->nullable();

            $table->json('content')->nullable(); // the published document
            $table->json('draft')->nullable(); // pending edits (null = nothing pending)
            $table->json('visibility')->nullable(); // field key → public | members | request
            $table->json('verifications')->nullable(); // section → {at, by}
            $table->json('availability')->nullable(); // weekly hours for 10-minute pitches

            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('owner_approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('early_access_until')->nullable();
            $table->timestamp('data_updated_at')->nullable();
            $table->timestamp('stale_reminded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['type', 'status', 'published_at']);
        });

        Schema::create('listing_updates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->string('type', 20); // update | press | release | award | event
            $table->string('title_ar', 190);
            $table->string('title_en', 190)->nullable();
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
            $table->string('outlet', 120)->nullable();
            $table->string('url', 500)->nullable();
            $table->date('published_on');
            $table->string('status', 20)->default('pending')->index(); // pending | published | rejected
            $table->boolean('for_media_centre')->default(false);
            $table->foreignId('news_post_id')->nullable()->constrained('news_posts')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['listing_id', 'status', 'published_on']);
        });

        Schema::create('listing_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('type', 30); // deck | summary | financials | plan | impact | memo | other
            $table->string('access', 20)->default('request'); // members | request
            $table->boolean('allow_download')->default(false);
            $table->unsignedSmallInteger('access_days')->nullable(); // null = platform default
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->unique(['listing_id', 'document_id']);
        });

        Schema::create('listing_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 20)->index(); // deck | pitch | interest
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('investor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('submitted')->index();
            $table->string('investor_tier', 20)->nullable();
            $table->boolean('is_priority')->default(false);
            $table->json('investor_summary'); // what the company sees before it accepts (no name)
            $table->string('note', 300)->nullable();
            $table->decimal('ticket_amount', 15, 2)->nullable(); // indicative, non-binding
            $table->string('format', 20)->nullable(); // video | in_person
            $table->json('slots')->nullable(); // up to 3 proposed starts (ISO)
            $table->json('topics')->nullable();
            $table->timestamp('proposed_start')->nullable(); // counter-proposal waiting for the other side
            $table->string('awaiting_party', 20)->nullable(); // investor | company
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('meeting_url', 500)->nullable();
            $table->string('location', 255)->nullable();
            $table->foreignId('meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->foreignId('interest_id')->nullable()->constrained('interests')->nullOnDelete();
            $table->foreignId('follow_up_of_id')->nullable()->constrained('listing_requests')->nullOnDelete();
            $table->foreignId('decline_reason_id')->nullable()->constrained('taxonomy_terms')->nullOnDelete();
            $table->string('decline_note', 500)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('identity_revealed_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('expiry_reminded_at')->nullable();
            $table->timestamp('reminded_24h_at')->nullable();
            $table->timestamp('reminded_1h_at')->nullable();
            $table->timestamp('feedback_asked_at')->nullable();
            $table->timestamps();
            $table->index(['investor_user_id', 'type', 'created_at']);
            $table->index(['listing_id', 'status']);
        });

        Schema::create('listing_request_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_request_id')->constrained('listing_requests')->cascadeOnDelete();
            $table->string('event', 40); // a status, or slot_proposed | rescheduled | consent | deck_opened | feedback | connected
            $table->string('actor_role', 20)->nullable(); // investor | company | council | system
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['listing_request_id', 'id']);
        });

        Schema::create('listing_request_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_request_id')->constrained('listing_requests')->cascadeOnDelete();
            $table->string('party', 20); // investor | company
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 20); // interested | need_info | not_now
            $table->string('next_step', 500)->nullable();
            $table->text('private_note')->nullable();
            $table->boolean('share_outcome')->default(false);
            $table->timestamps();
            $table->unique(['listing_request_id', 'party']);
        });

        // Time-limited access to one document (the deck), opened by an accepted request.
        Schema::create('document_shares', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('listing_request_id')->nullable()->constrained('listing_requests')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('allow_download')->default(false);
            $table->timestamp('expires_at')->index();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->json('page_views')->nullable(); // page → times (the company only sees totals)
            $table->timestamp('ending_reminded_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('listing_bookmarks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->string('kind', 10); // save | follow
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'listing_id', 'kind']);
            $table->index(['listing_id', 'kind', 'created_at']);
        });

        Schema::create('listing_dismissals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->string('reason', 30); // sector | stage | ticket | region | other
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'listing_id']);
        });

        Schema::create('listing_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->date('viewed_on');
            $table->string('viewer_key', 64); // salted hash, never the IP or the account
            $table->string('tier', 20)->default('visitor');
            $table->json('interests')->nullable(); // focus areas of a member (anonymous breakdown)
            $table->unique(['listing_id', 'viewed_on', 'viewer_key']);
        });

        // «أبلغني عند إضافة فرصة»
        Schema::create('listing_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('category', 30)->default('');
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'type', 'category']);
        });

        // One notification per user per listing event, so the scheduler never repeats itself.
        Schema::create('listing_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->string('event', 60);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'listing_id', 'event']);
        });

        // «طلب لقاء ثنائي مرتب» between two members, arranged by the council.
        Schema::create('member_introductions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('requester_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('note', 300)->nullable();
            $table->string('status', 20)->default('requested')->index(); // requested | arranged | declined
            $table->string('council_note', 500)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('memberships', function (Blueprint $table): void {
            $table->string('tier', 20)->nullable()->index(); // partner | affiliate
            $table->string('tier_requested', 20)->nullable();
            $table->boolean('is_founding_partner')->default(false);
            $table->foreignId('relationship_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('renews_on')->nullable();
            $table->foreignId('sponsored_by_user_id')->nullable()->constrained('users')->nullOnDelete(); // «ضمّ مشاركًا»
        });

        Schema::table('investor_profiles', function (Blueprint $table): void {
            $table->string('investor_kind', 20)->nullable(); // individual | family_office | company
            $table->json('focus_areas')->nullable(); // real_estate | tech | education | heritage | professional | waqf
            $table->decimal('annual_amount', 15, 2)->nullable();
            $table->string('stage_preference', 20)->nullable(); // seed | growth | expansion
            $table->boolean('directory_opt_in')->default(false);
            $table->string('directory_bio', 500)->nullable();
            $table->json('request_privacy')->nullable(); // what the company sees before it accepts
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('workspace', 20)->nullable(); // startup | owner
        });

        Schema::table('news_posts', fn (Blueprint $table) => $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete());
        Schema::table('events', function (Blueprint $table): void {
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->string('audience', 20)->default('public'); // public | members | partners
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('listing_id');
            $table->dropColumn('audience');
        });
        Schema::table('news_posts', fn (Blueprint $table) => $table->dropConstrainedForeignId('listing_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('workspace'));
        Schema::table('investor_profiles', fn (Blueprint $table) => $table->dropColumn(['investor_kind', 'focus_areas', 'annual_amount', 'stage_preference', 'directory_opt_in', 'directory_bio', 'request_privacy']));
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('relationship_manager_id');
            $table->dropConstrainedForeignId('sponsored_by_user_id');
            $table->dropIndex(['tier']);
            $table->dropColumn(['tier', 'tier_requested', 'is_founding_partner', 'renews_on']);
        });
        foreach (['member_introductions', 'listing_alerts', 'listing_subscriptions', 'listing_views', 'listing_dismissals', 'listing_bookmarks', 'document_shares', 'listing_request_feedback', 'listing_request_events', 'listing_requests', 'listing_documents', 'listing_updates', 'listings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
