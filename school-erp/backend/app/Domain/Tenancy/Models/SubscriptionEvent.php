<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\AppendOnly;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SubscriptionEvent extends Model
{
    use AppendOnly, BelongsToSchool;

    public $timestamps = false;

    protected $fillable = ['school_id', 'subscription_id', 'event', 'payload', 'actor_type', 'actor_id', 'created_at'];

    protected $casts = ['payload' => 'array', 'created_at' => 'immutable_datetime'];
}
