<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmergencyNumber;
use App\Models\PracticalInfoBlock;
use App\Models\PracticalInfoSection;
use App\Models\PracticalInfoSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PracticalInfoController extends Controller
{
    /**
     * Contenu complet de l'écran « Infos pratiques », localisé selon Accept-Language.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $locale = $this->resolveLocale($request);

            $practicalInfo = Cache::remember(
                PracticalInfoSetting::cacheKey($locale),
                PracticalInfoSetting::CACHE_TTL,
                fn () => $this->buildPracticalInfo($locale)
            );

            return response()->json([
                'success' => true,
                'locale' => $locale,
                'data' => [
                    'practical_info' => $practicalInfo,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch practical information',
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

        return in_array($primary, PracticalInfoSetting::LOCALES, true)
            ? $primary
            : config('app.fallback_locale', 'fr');
    }

    private function buildPracticalInfo(string $locale): array
    {
        $settings = PracticalInfoSetting::with('translations')->orderBy('id')->first();

        $emergencyNumbers = EmergencyNumber::active()
            ->ordered()
            ->with('translations')
            ->get();

        $sections = PracticalInfoSection::active()
            ->ordered()
            ->with([
                'translations',
                'blocks' => fn ($query) => $query->active(),
                'blocks.translations',
                'blocks.items.translations',
                'blocks.rows.translations',
            ])
            ->get();

        return [
            'intro' => $settings?->translated('intro', $locale) ?? '',
            'disclaimer' => $settings?->translated('disclaimer', $locale) ?? '',
            'emergency_numbers' => $emergencyNumbers
                ->map(fn (EmergencyNumber $number) => [
                    'id' => $number->id,
                    'label' => $number->translated('label', $locale) ?? '',
                    'number' => $number->number,
                    'tel' => $number->tel,
                    'emphasize' => $number->emphasize,
                ])
                ->values()
                ->all(),
            'sections' => $sections
                ->map(fn (PracticalInfoSection $section) => [
                    'id' => $section->id,
                    'slug' => $section->slug,
                    'icon' => $section->icon,
                    'title' => $section->translated('title', $locale) ?? '',
                    'blocks' => $section->blocks
                        ->map(fn (PracticalInfoBlock $block) => $this->transformBlock($block, $locale))
                        ->filter()
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'updated_at' => PracticalInfoSetting::contentUpdatedAt()?->toIso8601ZuluString(),
        ];
    }

    /**
     * Chaque type renvoie toujours toutes ses clés (null ou [] si vide).
     */
    private function transformBlock(PracticalInfoBlock $block, string $locale): ?array
    {
        $base = ['id' => $block->id, 'type' => $block->type];

        return match ($block->type) {
            PracticalInfoBlock::TYPE_PARAGRAPH => $base + [
                'title' => $block->translated('title', $locale),
                'text' => $block->translated('text', $locale) ?? '',
                'muted' => $block->muted,
            ],
            PracticalInfoBlock::TYPE_BULLETS => $base + [
                'title' => $block->translated('title', $locale),
                'intro' => $block->translated('intro', $locale),
                'items' => $block->items
                    ->map(fn ($item) => $item->translated('text', $locale))
                    ->filter(fn ($text) => $text !== null)
                    ->values()
                    ->all(),
                'note' => $block->translated('note', $locale),
            ],
            PracticalInfoBlock::TYPE_CONTACTS => $base + [
                'title' => $block->translated('title', $locale),
                'address' => $block->translated('address', $locale),
                'rows' => $block->rows
                    ->map(fn ($row) => [
                        'label' => $row->translated('label', $locale) ?? '',
                        'number' => $row->number,
                        'tel' => $row->tel,
                        'emphasize' => $row->emphasize,
                    ])
                    ->values()
                    ->all(),
            ],
            PracticalInfoBlock::TYPE_LINK => $base + [
                'label' => $block->translated('label', $locale) ?? '',
                'url' => $block->url,
            ],
            default => null,
        };
    }
}
