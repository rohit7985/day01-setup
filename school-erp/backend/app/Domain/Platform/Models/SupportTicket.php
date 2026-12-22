<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportTicket extends Model
{
    use BelongsToSchool;

    public const SEVERITIES = ['S1', 'S2', 'S3', 'S4'];

    public const STATUSES = ['open', 'pending', 'resolved', 'closed'];

    protected $fillable = [
        'school_id', 'raised_by_user_id', 'subject', 'body', 'severity', 'status', 'resolution_note', 'resolved_at',
    ];

    protected $attributes = ['status' => 'open', 'severity' => 'S3'];

    protected $casts = ['resolved_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by_user_id');
    }
}
