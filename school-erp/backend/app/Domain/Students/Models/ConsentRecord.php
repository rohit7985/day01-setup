<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a guardian agreed to, against which notice, and when it was withdrawn (PRIVACY_REQUIREMENTS §3.2). */
class ConsentRecord extends Model
{
    use BelongsToSchool;

    public const PURPOSES = ['school_record', 'photo', 'messages', 'publicity'];

    /** Raise this whenever the notice text in the web app changes; old rows keep the version they agreed to. */
    public const NOTICE_VERSION = '2026-12';

    protected $fillable = ['school_id', 'student_id', 'guardian_id', 'purpose', 'notice_version', 'granted_at', 'withdrawn_at', 'recorded_by', 'withdrawal_recorded_by'];

    protected $casts = ['granted_at' => 'immutable_datetime', 'withdrawn_at' => 'immutable_datetime'];

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
