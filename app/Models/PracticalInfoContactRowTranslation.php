<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticalInfoContactRowTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'row_id',
        'locale',
        'label',
    ];

    public function row(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoContactRow::class, 'row_id');
    }
}
