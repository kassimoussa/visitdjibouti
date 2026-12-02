<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyNumberTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'emergency_number_id',
        'locale',
        'label',
    ];

    public function emergencyNumber(): BelongsTo
    {
        return $this->belongsTo(EmergencyNumber::class);
    }
}
