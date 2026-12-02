<?php

namespace App\Models;

use App\Traits\CountryPresentationContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryPresentationSectionTranslation extends Model
{
    use CountryPresentationContent;

    protected $fillable = [
        'section_id',
        'locale',
        'title',
        'body',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(CountryPresentationSection::class, 'section_id');
    }
}
