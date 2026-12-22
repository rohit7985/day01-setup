<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table) {
            $table->string('phone', 15)->nullable()->after('email');
            $table->text('mfa_secret')->nullable();              // encrypted cast
            $table->boolean('mfa_enabled')->default(false);
            $table->text('mfa_recovery_codes')->nullable();      // JSON list of SHA-256 hashes
            $table->unsignedBigInteger('mfa_last_step')->nullable(); // TOTP replay guard
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('status', 16)->default('active');     // active|disabled
            $table->string('locale', 5)->default('en');
        });

        Schema::table('schools', static function (Blueprint $table) {
            $table->string('principal_name')->nullable();
            $table->string('principal_phone', 20)->nullable();
            $table->string('suspension_reason', 500)->nullable();
        });

        // Spatie `name` is the immutable slug; `display_name` is what people see.
        Schema::table('roles', static function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('name');
            $table->string('description', 500)->nullable()->after('display_name');
            $table->boolean('is_system')->default(false);
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
        });

        Schema::table('personal_access_tokens', static function (Blueprint $table) {
            // Server-held tenant selection for this session (ADR-002, ADR-005).
            $table->unsignedBigInteger('active_school_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', static function (Blueprint $table) {
            $table->dropIndex(['active_school_id']);
            $table->dropColumn(['active_school_id', 'ip_address']);
        });
        Schema::table('roles', static function (Blueprint $table) {
            $table->dropForeign(['school_id']);
            $table->dropColumn(['display_name', 'description', 'is_system']);
        });
        Schema::table('schools', static function (Blueprint $table) {
            $table->dropColumn(['principal_name', 'principal_phone', 'suspension_reason']);
        });
        Schema::table('users', static function (Blueprint $table) {
            $table->dropColumn(['phone', 'mfa_secret', 'mfa_enabled', 'mfa_recovery_codes', 'mfa_last_step',
                'last_login_at', 'last_login_ip', 'status', 'locale']);
        });
    }
};
