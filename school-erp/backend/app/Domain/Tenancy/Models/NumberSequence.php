<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class NumberSequence extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'scope', 'period_key', 'last_value'];
}
