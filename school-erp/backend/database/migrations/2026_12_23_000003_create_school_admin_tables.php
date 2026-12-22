<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('key', 128);
            $table->json('value');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'key']);
        });

        Schema::create('user_invitations', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 15)->nullable();
            $table->json('role_ids');
            $table->char('token_hash', 64)->nullable()->unique();   // SHA-256; set only when the email is sent
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'email']);
        });

        // Append-only. school_id NULL = platform action. No FK: rows outlive what they describe.
        Schema::create('audit_logs', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_type', 24);                       // user|system|platform|support
            $table->string('action', 64);
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->timestamp('created_at');
            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'entity_type', 'entity_id']);
            $table->index(['actor_user_id', 'created_at']);
        });

        Schema::create('support_tickets', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('raised_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('subject', 200);
            $table->text('body');
            $table->string('severity', 4)->default('S3');           // S1..S4
            $table->string('status', 16)->default('open');          // open|pending|resolved|closed
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'created_at']);
            $table->index(['status', 'severity', 'created_at']);
        });

        Schema::create('support_access_grants', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('granted_to_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('granted_by');
            $table->json('permissions');
            $table->string('justification', 500);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['granted_to_user_id', 'school_id', 'expires_at'], 'support_grants_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_grants');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('user_invitations');
        Schema::dropIfExists('school_settings');
    }
};
