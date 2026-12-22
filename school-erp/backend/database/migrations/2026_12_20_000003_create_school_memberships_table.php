<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * User ↔ school membership. This row is the ONLY legitimate source of
 * tenant context (ADR-002): the active school is derived from it server-side,
 * never trusted from a client-supplied school_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_memberships', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('user_id');
            $table->string('status', 32)->default('active'); // active|invited|suspended
            $table->unsignedBigInteger('primary_branch_id')->nullable();
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('primary_branch_id')->references('id')->on('school_branches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_memberships');
    }
};
