<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CountryPresentationFact;
use App\Models\CountryPresentationPhoto;
use App\Models\CountryPresentationSection;
use App\Models\CountryPresentationSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CountryPresentationController extends Controller
{
    /**
     * Contenu de l'écran « Présentation du pays » (carte d'accueil + page dédiée),
     * localisé selon Accept-Language. Aucun appel externe : les photos sont dans la médiathèque.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $locale = $this->resolveLocale($request);

            // Rien n'est mis en cache tant que le contenu n'est pas configuré (null)
            $presentation = Cache::get(CountryPresentationSetting::cacheKey($locale));
            if ($presentation === null) {
                $presentation = $this->buildPresentation($locale);
                if ($presentation !== null) {
                    Cache::put(CountryPresentationSetting::cacheKey($locale), $presentation, CountryPresentationSetting::CACHE_TTL);
                }
            }

            if ($presentation === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Country presentation not configured',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'locale' => $locale,
                'data' => [
                    'country_presentation' => $presentation,
                ],
            ])->header('Cache-Control', 'public, max-age=3600');

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch country presentation',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Ramène l'en-tête Accept-Language (« fr », « en-US », « ar,fr;q=0.8 »…) à fr | en | ar.
     * Toute autre valeur retombe sur la langue par défaut (fr).
     */
    private function resolveLocale(Request $request): string
    {
        $header = (string) $request->header('Accept-Language', '');
        $primary = strtolower(substr(trim(explode(',', $header)[0]), 0, 2));

        return in_array($primary, CountryPresentationSetting::LOCALES, true)
            ? $primary
            : config('app.fallback_locale', 'fr');
    }

    /**
     * Null si l'écran n'est pas configuré : pas de réglages, ou photo de carte / d'en-tête sans fichier.
     */
    private function buildPresentation(string $locale): ?array
    {
        $settings = CountryPresentationSetting::with(['translations', 'cardPhoto.media', 'heroPhoto.media'])
            ->orderBy('id')
            ->first();

        if (! $settings || ! $settings->cardPhoto?->isAvailable() || ! $settings->heroPhoto?->isAvailable()) {
            return null;
        }

        $facts = CountryPresentationFact::active()->ordered()->with('translations')->get();

        $sections = CountryPresentationSection::active()
            ->ordered()
            ->with(['translations', 'photos.media'])
            ->get();

        $text = fn (string $field) => $settings->translated($field, $locale) ?? '';
        $credits = [];
        $photo = function (CountryPresentationPhoto $photo) use (&$credits): array {
            $payload = $photo->toApiArray();
            $credits[$photo->id] ??= $payload;

            return $payload;
        };

        // Ordre d'affichage : carte, en-tête, puis sections (ordre des crédits)
        $card = [
            'title' => $text('card_title'),
            'subtitle' => $text('card_subtitle'),
            'teaser' => $text('card_teaser'),
            'photo' => $photo($settings->cardPhoto),
        ];

        $hero = [
            'title' => $text('hero_title'),
            'subtitle' => $text('hero_subtitle'),
            'photo' => $photo($settings->heroPhoto),
        ];

        $sectionsPayload = $sections
            ->map(fn (CountryPresentationSection $section) => [
                'slug' => $section->slug,
                'icon' => $section->icon,
                'title' => $section->translated('title', $locale) ?? '',
                'body' => $section->translated('body', $locale) ?? '',
                'photos' => $section->photos
                    ->filter(fn (CountryPresentationPhoto $p) => $p->isAvailable())
                    ->take(CountryPresentationSection::MAX_PHOTOS)
                    ->map($photo)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        return [
            'updated_at' => CountryPresentationSetting::contentUpdatedAt()?->toIso8601ZuluString(),
            'card' => $card,
            'hero' => $hero,
            'facts_title' => $text('facts_title'),
            'facts' => $facts
                ->map(fn (CountryPresentationFact $fact) => [
                    'slug' => $fact->slug,
                    'icon' => $fact->icon,
                    'label' => $fact->translated('label', $locale) ?? '',
                    'value' => $fact->translated('value', $locale) ?? '',
                ])
                ->values()
                ->all(),
            'sections' => $sectionsPayload,
            'credits' => [
                'title' => $text('credits_title'),
                'source' => $settings->translated('credits_source', $locale),
                'items' => array_values($credits),
            ],
        ];
    }
}
