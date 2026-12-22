<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', static function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 100);
            $table->string('tier', 32);                              // starter|professional|enterprise
            $table->json('limits');                                  // {students, staff, branches}; null = unlimited
            $table->decimal('price_monthly', 12, 2)->nullable();     // NULL = commercial price not set yet
            $table->decimal('price_annual', 12, 2)->nullable();
            $table->unsignedSmallInteger('trial_days')->default(30);
            $table->unsignedSmallInteger('grace_days')->default(15);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_modules', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans')->cascadeOnDelete();
            $table->string('module_code', 64);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
            $table->unique(['plan_id', 'module_code']);
        });

        Schema::create('subscriptions', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained('schools')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 32)->default('trial');          // trial|active|past_due|expired|suspended
            $table->string('billing_cycle', 16)->default('annual');  // monthly|annual
            $table->decimal('price', 12, 2)->nullable();             // price agreed for this school per cycle
            $table->timestamp('started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'current_period_end']);
        });

        Schema::create('subscription_events', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('event', 32);
            $table->json('payload')->nullable();
            $table->string('actor_type', 24);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at');
            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_modules');
        Schema::dropIfExists('subscription_plans');
    }
};
