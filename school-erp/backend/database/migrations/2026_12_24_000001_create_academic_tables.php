<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name', 32);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 16)->default('draft');          // draft|current|closed
            // NULL unless current, so the unique index allows one current year per school.
            $table->unsignedBigInteger('current_for_school')->nullable()->virtualAs("if(status = 'current', school_id, null)");
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique('current_for_school');
        });

        Schema::create('streams', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name', 64);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('subjects', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('name_hi', 64)->nullable();
            $table->string('code', 16)->nullable();
            $table->string('group_name', 64)->nullable();            // e.g. Languages
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'code']);
        });

        Schema::create('classes', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('name', 32);
            $table->unsignedTinyInteger('numeric_level');            // 1-12, for ordering and promotion
            $table->timestamps();
            $table->unique(['school_id', 'academic_session_id', 'name']);
        });

        Schema::create('sections', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->restrictOnDelete();
            $table->string('name', 16);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('room', 32)->nullable();
            $table->timestamps();
            $table->unique(['class_id', 'name']);
        });

        Schema::create('class_subjects', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->restrictOnDelete(); // NULL = every stream
            $table->unsignedBigInteger('stream_key')->virtualAs('ifnull(stream_id, 0)');
            $table->boolean('is_compulsory')->default(true);
            $table->timestamps();
            $table->unique(['class_id', 'subject_id', 'stream_key']);
        });

        // Ended rows are kept: they show who taught whom, and when (R-CT).
        Schema::create('teacher_assignments', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->restrictOnDelete(); // NULL = class teacher
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            // NULL once ended. One class teacher per section; one row per teacher and subject.
            $table->string('active_key', 64)->nullable()->virtualAs(
                "if(to_date is not null, null, if(subject_id is null, concat(section_id, ':class'), concat(section_id, ':', subject_id, ':', user_id)))"
            );
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
            $table->unique('active_key');
            $table->index(['school_id', 'user_id', 'to_date']);
        });

        Schema::create('holidays', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_hi', 100)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');                                 // same day for a single holiday
            $table->string('type', 16);                              // national|religious|school|optional|working_day
            $table->timestamps();
            $table->unique(['school_id', 'starts_on', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'teacher_assignments', 'class_subjects', 'sections', 'classes', 'subjects', 'streams', 'academic_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
