<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Daily student attendance (W4). Whether a day is locked is worked out from the date and the school's cut-off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_attendances', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete(); // the section on that day
            $table->date('date');
            $table->string('status', 16);                            // present|absent|late|half_day|on_leave
            $table->unsignedBigInteger('marked_by')->nullable();
            $table->timestamps();
            $table->unique(['enrollment_id', 'date']);
            $table->index(['school_id', 'date', 'section_id', 'status']);
        });

        Schema::create('attendance_corrections', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->date('date');
            $table->string('from_status', 16)->nullable();           // NULL when the day was never marked
            $table->string('to_status', 16);
            $table->string('reason', 255);
            $table->string('status', 16)->default('pending');        // pending|approved|rejected
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->string('pending_key', 32)->nullable()->virtualAs("if(status = 'pending', concat(enrollment_id, ':', date), null)");
            $table->timestamps();
            $table->unique('pending_key');
            $table->index(['school_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('student_attendances');
    }
};
