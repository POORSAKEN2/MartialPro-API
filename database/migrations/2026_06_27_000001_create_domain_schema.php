<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MartialPro domain schema — ported from the Supabase migrations
 * (init_schema + member_subscriptions, merged since this is greenfield).
 *
 * Every tenant-owned row carries `gym_id`. Where Supabase relied on Postgres
 * RLS for tenancy, the Laravel app enforces the same boundary via the
 * BelongsToGym global scope + role middleware/policies. The `gym_id` columns and
 * FKs remain as defense-in-depth.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- gyms -----------------------------------------------------------
        Schema::create('gyms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('owner_id');
            $table->string('name');
            $table->enum('verification_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->uuid('approved_by')->nullable();
            $table->boolean('suspended')->default(false);
            $table->enum('suspended_by', ['superadmin', 'system'])->nullable();
            $table->text('suspended_reason')->nullable();
            $table->timestamptz('suspended_at')->nullable();
            $table->timestamptz('last_active_at')->useCurrent();
            $table->timestamps();

            $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->index('owner_id');
            $table->index('verification_status');
            $table->index('last_active_at');
        });

        // Close the users -> gyms reference now that gyms exists.
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('gym_id')->references('id')->on('gyms')->nullOnDelete();
        });

        // ---- branches -------------------------------------------------------
        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->string('name');
            $table->text('address')->nullable();
            $table->text('hours')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->index('gym_id');
        });

        // ---- pricing_plans --------------------------------------------------
        Schema::create('pricing_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->string('name');
            $table->integer('price_cents');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->unique(['gym_id', 'name']);
            $table->index('gym_id');
        });
        DB::statement('alter table pricing_plans add constraint pricing_plans_price_check check (price_cents > 0)');

        // ---- memberships (init + subscription columns merged) ---------------
        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('member_id');
            $table->uuid('gym_id');
            $table->enum('status', ['pending', 'active', 'inactive'])->default('pending');
            $table->date('start_date')->nullable();
            $table->uuid('plan_id')->nullable();
            $table->string('plan_name')->nullable();
            $table->integer('price_cents')->nullable();
            $table->date('billing_start_date')->nullable();
            $table->date('next_due_date')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('member_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('plan_id')->references('id')->on('pricing_plans')->nullOnDelete();
            $table->unique(['member_id', 'gym_id']);
            $table->index('gym_id');
        });
        DB::statement('alter table memberships add constraint memberships_price_check check (price_cents is null or price_cents > 0)');
        DB::statement("create index memberships_next_due_date_idx on memberships (next_due_date) where status = 'active'");

        // ---- member_applications -------------------------------------------
        Schema::create('member_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('member_id');
            $table->uuid('gym_id');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->uuid('reviewed_by')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('member_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->index('gym_id');
            $table->index('status');
        });

        // ---- coaches --------------------------------------------------------
        Schema::create('coaches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('profile_id');
            $table->uuid('gym_id');
            $table->uuid('branch_id')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('profile_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
            $table->unique(['profile_id', 'gym_id']);
            $table->index('gym_id');
        });

        // ---- coach_assignments ---------------------------------------------
        Schema::create('coach_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('member_id');
            $table->uuid('coach_id');
            $table->uuid('gym_id');
            $table->uuid('assigned_by');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('member_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('coach_id')->references('id')->on('coaches')->cascadeOnDelete();
            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('assigned_by')->references('id')->on('users')->restrictOnDelete();
            $table->index('gym_id');
            $table->index('coach_id');
        });
        // At most one active coach per member (was enforce_one_active_coach_per_member).
        DB::statement("create unique index coach_assignments_one_active_per_member on coach_assignments (member_id) where status = 'active'");

        // ---- workout_videos -------------------------------------------------
        Schema::create('workout_videos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('storage_path');
            $table->uuid('created_by')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index('gym_id');
        });

        // ---- diet_plans -----------------------------------------------------
        Schema::create('diet_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->uuid('member_id')->nullable(); // null = gym-level template
            $table->text('breakfast')->nullable();
            $table->text('lunch')->nullable();
            $table->text('dinner')->nullable();
            $table->text('description')->nullable();
            $table->text('image_path')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('member_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index('gym_id');
        });

        // ---- subscription_payments -----------------------------------------
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->uuid('membership_id');
            $table->integer('amount_cents');
            $table->date('paid_on');
            $table->date('previous_due_date');
            $table->date('new_due_date');
            $table->uuid('recorded_by');
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('membership_id')->references('id')->on('memberships')->cascadeOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['membership_id', 'created_at']);
            $table->index('gym_id');
        });
        DB::statement('alter table subscription_payments add constraint subscription_payments_amount_check check (amount_cents > 0)');

        // ---- notifications --------------------------------------------------
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->uuid('recipient_id');
            $table->uuid('membership_id')->nullable();
            $table->date('due_date')->nullable();
            $table->string('stage')->nullable(); // upcoming | due | overdue
            $table->string('kind')->nullable();
            $table->string('title');
            $table->text('body');
            $table->text('href')->nullable();
            $table->timestamptz('read_at')->nullable();
            $table->timestamptz('resolved_at')->nullable();
            $table->timestamptz('created_at')->useCurrent();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('recipient_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('membership_id')->references('id')->on('memberships')->cascadeOnDelete();
            $table->index(['recipient_id', 'resolved_at', 'created_at']);
        });
        DB::statement("alter table notifications add constraint notifications_stage_check check (stage is null or stage in ('upcoming', 'due', 'overdue'))");
        DB::statement('create unique index notifications_subscription_reminder_unique on notifications (recipient_id, membership_id, due_date, stage) where membership_id is not null and due_date is not null and stage is not null');

        // ---- reminder_deliveries -------------------------------------------
        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('gym_id');
            $table->uuid('membership_id');
            $table->date('due_date');
            $table->string('stage');   // upcoming | due | overdue
            $table->string('channel'); // email | in_app
            $table->string('recipient_key');
            $table->string('status')->default('pending'); // pending | sent | failed
            $table->integer('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamptz('sent_at')->nullable();
            $table->timestamps();

            $table->foreign('gym_id')->references('id')->on('gyms')->cascadeOnDelete();
            $table->foreign('membership_id')->references('id')->on('memberships')->cascadeOnDelete();
            $table->unique(['membership_id', 'due_date', 'stage', 'channel', 'recipient_key']);
            $table->index(['status', 'updated_at']);
        });
        DB::statement("alter table reminder_deliveries add constraint reminder_deliveries_stage_check check (stage in ('upcoming', 'due', 'overdue'))");
        DB::statement("alter table reminder_deliveries add constraint reminder_deliveries_channel_check check (channel in ('email', 'in_app'))");
        DB::statement("alter table reminder_deliveries add constraint reminder_deliveries_status_check check (status in ('pending', 'sent', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_deliveries');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('diet_plans');
        Schema::dropIfExists('workout_videos');
        Schema::dropIfExists('coach_assignments');
        Schema::dropIfExists('coaches');
        Schema::dropIfExists('member_applications');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('pricing_plans');
        Schema::dropIfExists('branches');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['gym_id']);
        });
        Schema::dropIfExists('gyms');
    }
};
