<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;

class PlanModule extends Model
{
    protected $fillable = ['plan_id', 'module_code', 'is_enabled'];

    protected $casts = ['is_enabled' => 'boolean'];
}
