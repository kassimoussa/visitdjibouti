<?php

namespace App\Models;

use App\Traits\PracticalInfoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticalInfoBlockTranslation extends Model
{
    use PracticalInfoContent;

    protected $fillable = [
        'block_id',
        'locale',
        'title',
        'text',
        'intro',
        'note',
        'label',
        'address',
    ];

    public function block(): BelongsTo
    {
        return $this->belongsTo(PracticalInfoBlock::class, 'block_id');
    }
}
