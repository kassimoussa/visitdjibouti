<?php

namespace App\Models;

use App\Traits\HasLoadedTranslations;
use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Élément d'un bloc « bullets ».
 */
class PracticalInfoBlockItem extends Model
{
    use HasLoadedTranslations;
    use PracticalInfoContent;

    protected $fillable = [
        'block_id',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function block(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoBlock::class, 'block_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(PracticalInfoBlockItemTranslation::class, 'item_id');
    }
}
