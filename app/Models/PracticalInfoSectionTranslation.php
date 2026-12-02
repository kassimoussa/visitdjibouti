<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticalInfoSectionTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'section_id',
        'locale',
        'title',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoSection::class, 'section_id');
    }
}
