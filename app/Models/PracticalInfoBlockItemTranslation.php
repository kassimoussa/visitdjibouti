<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticalInfoBlockItemTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'item_id',
        'locale',
        'text',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoBlockItem::class, 'item_id');
    }
}
