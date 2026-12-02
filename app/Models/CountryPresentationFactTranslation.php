<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryPresentationFactTranslation extends Model
{
    use CountryPresentationContent;

    protected $fillable = [
        'fact_id',
        'locale',
        'label',
        'value',
    ];

    public function fact(): BelongsTo
    {
        return $this->belongsTo(CountryPresentationFact::class, 'fact_id');
    }
}
