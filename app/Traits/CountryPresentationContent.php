<?php

namespace App\Traits;

use App\Models\CountryPresentationSetting;

/**
 * À utiliser sur tous les modèles de l'écran « Présentation du pays ».
 *
 * - Toute création / modification / suppression invalide le cache de l'API.
 * - Une suppression rafraîchit aussi la date de modification globale
 *   (sinon MAX(updated_at) ne la verrait pas).
 */
trait CountryPresentationContent
{
    protected static function bootCountryPresentationContent(): void
    {
        static::saved(function () {
            CountryPresentationSetting::flushCache();
        });

        static::deleted(function () {
            CountryPresentationSetting::markContentChanged();
        });
    }
}
