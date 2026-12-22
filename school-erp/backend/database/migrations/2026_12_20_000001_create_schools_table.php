<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant master (DATA_DICTIONARY.md §1, ADR-002).
 * Platform table: no school_id. Every other tenant table references schools.id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', static function (Blueprint $table) {
            $table->id();
            $table->string('code', 16);
            $table->string('slug', 64);
            $table->string('name');
            $table->string('name_hi')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('secondary_color', 7)->nullable();
            $table->string('board', 32)->nullable();           // cbse | up_board | icse | state_other
            $table->string('udise_code', 11)->nullable();
            $table->string('affiliation_no', 64)->nullable();
            $table->string('registration_no', 64)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('district')->nullable();
            $table->string('pin_code', 10)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('website')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('status', 32)->default('onboarding'); // onboarding|active|suspended|offboarding|archived
            $table->date('established_on')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique('code');
            $table->unique('slug');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
