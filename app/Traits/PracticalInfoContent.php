<?php

namespace App\Traits;

use App\Models\PracticalInfoSetting;

/**
 * À utiliser sur tous les modèles de l'écran « Infos pratiques ».
 *
 * - Toute création / modification / suppression invalide le cache de l'API.
 * - Une suppression rafraîchit aussi la date de modification globale
 *   (sinon MAX(updated_at) ne la verrait pas).
 */
trait PracticalInfoContent
{
    protected static function bootPracticalInfoContent(): void
    {
        static::saved(function () {
            PracticalInfoSetting::flushCache();
        });

        static::deleted(function () {
            PracticalInfoSetting::markContentChanged();
        });
    }
}
