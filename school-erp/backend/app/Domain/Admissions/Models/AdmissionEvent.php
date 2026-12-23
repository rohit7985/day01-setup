<?php

declare(strict_types=1);

namespace App\Domain\Admissions\Models;

use App\Models\User;
use App\Support\AppendOnly;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of an application: who moved it, when, and why. */
class AdmissionEvent extends Model
{
    use AppendOnly;
    use BelongsToSchool;

    public $timestamps = false;

    protected $fillable = ['school_id', 'application_id', 'from_status', 'to_status', 'remarks', 'actor_user_id', 'created_at'];

    protected $casts = ['created_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
