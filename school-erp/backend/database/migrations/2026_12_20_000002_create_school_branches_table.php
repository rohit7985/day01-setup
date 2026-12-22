<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-branch support (FR-TEN-3, DATA_DICTIONARY.md §1).
 * Platform-tenanted child of schools; Enterprise tier uses >1 row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_branches', static function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->string('name');
            $table->string('code', 16);
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('pin_code', 10)->nullable();
            $table->string('udise_code', 11)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['school_id', 'code']);
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_branches');
    }
};
