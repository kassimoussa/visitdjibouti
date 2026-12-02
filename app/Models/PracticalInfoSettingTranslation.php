<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticalInfoSettingTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'setting_id',
        'locale',
        'intro',
        'disclaimer',
    ];

    public function setting(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoSetting::class, 'setting_id');
    }
}
