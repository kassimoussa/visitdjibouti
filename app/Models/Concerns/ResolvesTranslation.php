<?php

namespace App\Models\Concerns;

/**
 * Résolution d'une traduction (locale demandée, sinon locale de repli) pour les modèles
 * qui ont une relation `translations`.
 *
 * Quand `translations` est déjà chargée (eager loading), on la lit en mémoire au lieu de relancer
 * une requête SQL par appel : c'était la principale source de N+1 des listes de l'API.
 * Sans eager loading, le comportement historique (requêtes SQL) est conservé.
 *
 * La comparaison est insensible à la casse, comme la collation MySQL `utf8mb4_unicode_ci`
 * utilisée par la requête `where('locale', ...)` d'origine.
 */
trait ResolvesTranslation
{
    protected function resolveTranslation(?string $locale, ?string $fallbackLocale)
    {
        if ($this->relationLoaded('translations')) {
            return $this->findLoadedTranslation($locale) ?? $this->findLoadedTranslation($fallbackLocale);
        }

        return $this->translations()->where('locale', $locale)->first()
            ?? $this->translations()->where('locale', $fallbackLocale)->first();
    }

    private function findLoadedTranslation(?string $locale)
    {
        if ($locale === null) {
            return null;
        }

        return $this->translations->first(
            fn ($translation) => strcasecmp((string) $translation->locale, $locale) === 0
        );
    }
}
