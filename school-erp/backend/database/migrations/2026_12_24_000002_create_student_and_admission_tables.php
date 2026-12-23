<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Students, guardians, enrolments, consent and admissions (DATA_DICTIONARY §4-5). No Aadhaar or category fields (ADR-017). */
return new class extends Migration
{
    public function up(): void
    {
        // Race-safe numbers: rows are only ever changed under SELECT ... FOR UPDATE.
        Schema::create('number_sequences', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('scope', 32);                             // admission|application|...
            $table->string('period_key', 16);                        // e.g. 2026
            $table->unsignedInteger('last_value')->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'scope', 'period_key']);
        });

        Schema::create('students', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('admission_number', 32);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();            // many people have one name
            $table->date('dob');
            $table->string('gender', 16);                            // male|female|transgender|other
            $table->string('blood_group', 8)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pin_code', 6)->nullable();
            $table->string('previous_school_name')->nullable();
            $table->string('status', 16)->default('active');         // active|inactive|transferred|withdrawn|graduated
            $table->date('admitted_on');
            $table->date('left_on')->nullable();
            $table->string('leaving_reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'admission_number']);
            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'first_name', 'last_name']);
            $table->index(['school_id', 'dob']);
        });

        Schema::create('guardians', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('mobile', 20);
            $table->string('email')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'mobile']);
        });

        // Siblings share a guardian row; the relation belongs to the pair.
        Schema::create('student_guardians', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->string('relation', 16);                          // father|mother|guardian|other
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->unsignedBigInteger('primary_for')->nullable()->virtualAs('if(is_primary, student_id, null)');
            $table->timestamps();
            $table->unique(['student_id', 'guardian_id']);
            $table->unique('primary_for');
        });

        Schema::create('student_enrollments', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->unsignedSmallInteger('roll_no')->nullable();
            $table->string('entry_type', 16);                        // new|promoted|retained
            $table->date('starts_on');
            $table->date('ends_on')->nullable();                     // set when the student leaves during the year
            $table->foreignId('promoted_from_id')->nullable()->constrained('student_enrollments')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'academic_session_id']);
            $table->unique(['section_id', 'roll_no']);
            $table->index(['school_id', 'academic_session_id', 'class_id']);
        });

        // One row per purpose, so each can be withdrawn on its own. Withdrawn rows are kept.
        Schema::create('consent_records', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('notice_version', 16);
            $table->dateTime('granted_at');
            $table->dateTime('withdrawn_at')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('withdrawal_recorded_by')->nullable();
            $table->string('active_key', 64)->nullable()->virtualAs("if(withdrawn_at is null, concat(student_id, ':', purpose), null)");
            $table->timestamps();
            $table->unique('active_key');
        });

        Schema::create('admission_enquiries', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->unsignedTinyInteger('class_level');
            $table->string('source', 16);                            // walk_in|phone|website|referral|other
            $table->string('child_name');
            $table->date('dob')->nullable();
            $table->string('guardian_name');
            $table->string('mobile', 20);
            $table->string('email')->nullable();
            $table->text('notes')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('status', 16)->default('open');           // open|converted|closed
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'follow_up_on']);
            $table->index(['school_id', 'mobile']);
        });

        Schema::create('admission_document_requirements', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedTinyInteger('from_level')->default(1);
            $table->unsignedTinyInteger('to_level')->default(12);
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('admission_applications', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained('admission_enquiries')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('application_no', 32);
            $table->unsignedTinyInteger('class_level');
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->date('dob');
            $table->string('gender', 16);
            $table->string('guardian_name');
            $table->string('guardian_relation', 16);
            $table->string('mobile', 20);
            $table->string('email')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pin_code', 6)->nullable();
            $table->string('previous_school_name')->nullable();
            // draft|submitted|verified|assessed|approved|rejected|withdrawn|enrolled (W3)
            $table->string('status', 16)->default('draft');
            $table->string('decision_reason')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->foreignId('student_id')->nullable()->constrained('students')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'application_no']);
            $table->index(['school_id', 'status', 'created_at']);
        });

        Schema::create('admission_events', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('remarks', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->dateTime('created_at');
            $table->index(['school_id', 'application_id']);
        });

        // Belongs to an application first and to the student once enrolled.
        Schema::create('student_documents', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->restrictOnDelete();
            $table->foreignId('application_id')->nullable()->constrained('admission_applications')->restrictOnDelete();
            $table->foreignId('requirement_id')->nullable()->constrained('admission_document_requirements')->nullOnDelete();
            $table->string('title', 100);
            $table->string('file_path');
            $table->string('mime', 64);
            $table->unsignedInteger('size_bytes');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('student_imports', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('file_path')->nullable();                 // cleared with the file once processed
            $table->string('status', 16)->default('previewed');      // previewed|running|done|failed|expired
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('valid_rows');
            $table->unsignedInteger('created_rows')->default(0);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->index(['school_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['student_imports', 'student_documents', 'admission_events', 'admission_applications', 'admission_document_requirements',
            'admission_enquiries', 'consent_records', 'student_enrollments', 'student_guardians', 'guardians', 'students', 'number_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
