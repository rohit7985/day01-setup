<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A private file of an applicant or student. Belongs to the application first, then to the student. */
class StudentDocument extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'student_id', 'application_id', 'requirement_id', 'title', 'file_path', 'mime', 'size_bytes', 'uploaded_by', 'verified_by', 'verified_at'];

    protected $casts = ['verified_at' => 'immutable_datetime'];
}
