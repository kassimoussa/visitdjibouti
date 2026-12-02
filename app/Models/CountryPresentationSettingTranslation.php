<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryPresentationSettingTranslation extends Model
{
    use CountryPresentationContent;

    protected $fillable = [
        'setting_id',
        'locale',
        'card_title',
        'card_subtitle',
        'card_teaser',
        'hero_title',
        'hero_subtitle',
        'facts_title',
        'credits_title',
        'credits_source',
    ];

    public function setting(): BelongsTo
    {
        return $this->belongsTo(CountryPresentationSetting::class, 'setting_id');
    }
}
