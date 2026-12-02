<?php

namespace App\Traits;

/**
 * Lecture d'un champ traduit à partir de la relation `translations`
 * déjà chargée (eager loading), sans requête supplémentaire.
 *
 * Repli champ par champ : locale demandée, puis locale de repli (fr).
 * Une valeur vide ('' ou null) est considérée comme absente.
 * Aucune normalisation (pas de trim) : espaces insécables et \n\n sont conservés.
 */
trait HasLoadedTranslations
{
    public function translated(string $field, ?string $locale = null): ?string
    {
        $locale = $locale ?: app()->getLocale();
        $fallback = config('app.fallback_locale', 'fr');

        foreach (array_unique([$locale, $fallback]) as $candidate) {
            $value = $this->translations->firstWhere('locale', $candidate)?->{$field};

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
