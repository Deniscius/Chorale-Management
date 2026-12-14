<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class CommissionReportDraft extends Model
{
    use BelongsToTenant;

    protected $fillable = ['choir_commission_id', 'period_start', 'period_end', 'sections', 'writing_pages', 'writing_title', 'version', 'updated_by'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'sections' => 'array', 'writing_pages' => 'integer', 'version' => 'integer'];
    }
}
