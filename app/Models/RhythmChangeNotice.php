<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class RhythmChangeNotice extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'application_sent_at' => 'datetime', 'email_sent_at' => 'datetime', 'attempts' => 'integer'];
    }
}
