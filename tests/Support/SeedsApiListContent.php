<?php

namespace Tests\Support;

use App\Models\Activity;
use App\Models\ActivityTranslation;
use App\Models\AppUser;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Event;
use App\Models\EventTranslation;
use App\Models\Media;
use App\Models\MediaTranslation;
use App\Models\Poi;
use App\Models\PoiTranslation;
use App\Models\Tour;
use App\Models\TourOperator;
use App\Models\TourOperatorTranslation;
use App\Models\TourTranslation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fabrique un contenu réaliste (traductions fr/en, images, catégories avec parent,
 * opérateurs avec logo et longue description, favoris) pour tester et mesurer les
 * endpoints de liste. N'écrit aucun fichier : les médias ne sont que des lignes en base.
 */
trait SeedsApiListContent
{
    /** @var Collection<int, Category> */
    protected Collection $seedCategories;

    /** @var Collection<int, TourOperator> */
    protected Collection $seedOperators;

    /** @var Collection<int, AppUser> */
    protected Collection $seedUsers;

    protected function seedSharedContent(int $operators = 6): void
    {
        $this->seedUsers = collect(range(1, 3))->map(fn () => AppUser::factory()->create(['is_active' => true]));

        $parent = $this->seedCategory('parent-'.Str::random(6));
        $this->seedCategories = collect([$parent])->merge(
            collect(range(1, 3))->map(fn ($i) => $this->seedCategory("child-{$i}-".Str::random(6), $parent->id))
        );

        $this->seedOperators = collect(range(1, $operators))->map(function ($i) {
            $logo = $this->seedMedia("logo-{$i}.png", 'image/png');
            $operator = TourOperator::create([
                'slug' => 'operator-'.$i.'-'.Str::random(6),
                'phones' => '+253 77 00 00 0'.$i.'|+253 21 00 00 0'.$i,
                'emails' => "contact{$i}@operator.test",
                'website' => "operator{$i}.test",
                'address' => 'Rue '.$i.', Djibouti',
                'latitude' => 11.5 + $i / 100,
                'longitude' => 43.1 + $i / 100,
                'logo_id' => $logo->id,
                'is_active' => true,
                'featured' => false,
            ]);
            foreach (['fr', 'en'] as $locale) {
                TourOperatorTranslation::create([
                    'tour_operator_id' => $operator->id,
                    'locale' => $locale,
                    'name' => "Operateur {$i} ({$locale})",
                    'description' => str_repeat("Description détaillée de l'opérateur {$i} ({$locale}). ", 20),
                ]);
            }

            return $operator;
        });
    }

    protected function seedCategory(string $slug, ?int $parentId = null): Category
    {
        $category = Category::create(['slug' => $slug, 'parent_id' => $parentId, 'is_active' => true]);
        foreach (['fr', 'en'] as $locale) {
            CategoryTranslation::create([
                'category_id' => $category->id,
                'locale' => $locale,
                'name' => "Catégorie {$slug} ({$locale})",
                'description' => 'Description de catégorie',
            ]);
        }

        return $category;
    }

    /**
     * Ligne `media` sans fichier réel (chemin au format de production).
     */
    protected function seedMedia(string $name, string $mime = 'image/jpeg'): Media
    {
        $filename = Str::slug(pathinfo($name, PATHINFO_FILENAME)).'_'.Str::random(6).'.'.pathinfo($name, PATHINFO_EXTENSION);

        $media = Media::create([
            'filename' => $filename,
            'original_name' => $name,
            'mime_type' => $mime,
            'size' => 250_000,
            'path' => 'storage/media/images/'.$filename,
            'type' => 'images',
        ]);

        foreach (['fr', 'en'] as $locale) {
            MediaTranslation::create([
                'media_id' => $media->id,
                'locale' => $locale,
                'title' => $name,
                'alt_text' => "Texte alternatif {$name} ({$locale})",
                'description' => '',
            ]);
        }

        return $media;
    }

    /**
     * @return Collection<int, Poi>
     */
    protected function seedPois(int $count, bool $withFavorites = true): Collection
    {
        return collect(range(1, $count))->map(function ($i) use ($withFavorites) {
            $poi = Poi::create([
                'slug' => 'poi-'.$i.'-'.Str::random(6),
                'status' => 'published',
                'region' => ['Djibouti', 'Arta', 'Tadjourah'][$i % 3],
                'latitude' => 11.5 + $i / 100,
                'longitude' => 43.1 + $i / 100,
                'is_featured' => $i % 2 === 0,
                'allow_reservations' => false,
                'website' => "https://poi{$i}.test",
                'contacts' => [
                    ['name' => "Contact {$i}", 'type' => 'general', 'phone' => '+253 77 00 00 00', 'is_primary' => true],
                    ['name' => "Autre {$i}", 'type' => 'restaurant', 'email' => "resto{$i}@poi.test"],
                ],
                'featured_image_id' => $this->seedMedia("poi-{$i}.jpg")->id,
            ]);

            foreach (['fr', 'en', 'ar'] as $locale) {
                PoiTranslation::create([
                    'poi_id' => $poi->id,
                    'locale' => $locale,
                    'name' => "Lieu {$i} ({$locale})",
                    'description' => str_repeat("Description complète du lieu {$i}. ", 30),
                    'short_description' => "Résumé du lieu {$i} ({$locale})",
                    'address' => "Adresse {$i} ({$locale})",
                    'opening_hours' => '08:00 - 18:00',
                    'entry_fee' => 'Gratuit',
                    'tips' => 'Apporter de l\'eau',
                ]);
            }

            $poi->categories()->attach([$this->seedCategories[0]->id, $this->seedCategories[1 + $i % 3]->id]);

            foreach ($this->seedOperators->slice($i % 3, 2)->values() as $index => $operator) {
                $poi->tourOperators()->attach($operator->id, [
                    'service_type' => 'guide',
                    'is_primary' => $index === 0,
                    'is_active' => true,
                    'notes' => 'Excursion incluse',
                ]);
            }

            foreach (range(1, 2) as $order) {
                $poi->media()->attach($this->seedMedia("poi-{$i}-gallery-{$order}.jpg")->id, ['order' => $order]);
            }

            if ($withFavorites) {
                $this->seedUsers->take(2)->each(fn (AppUser $user) => $user->addToFavorites($poi));
            }

            return $poi;
        });
    }

    /**
     * @return Collection<int, Event>
     */
    protected function seedEvents(int $count): Collection
    {
        return collect(range(1, $count))->map(function ($i) {
            $event = Event::factory()->create([
                'status' => 'published',
                'tour_operator_id' => $this->seedOperators[$i % $this->seedOperators->count()]->id,
                'featured_image_id' => $this->seedMedia("event-{$i}.jpg")->id,
            ]);

            foreach (['fr', 'en'] as $locale) {
                EventTranslation::create([
                    'event_id' => $event->id,
                    'locale' => $locale,
                    'title' => "Événement {$i} ({$locale})",
                    'description' => str_repeat("Description de l'événement {$i}. ", 20),
                    'short_description' => "Résumé de l'événement {$i}",
                ]);
            }

            $event->categories()->attach([$this->seedCategories[0]->id, $this->seedCategories[1 + $i % 3]->id]);

            return $event;
        });
    }

    /**
     * @return Collection<int, Tour>
     */
    protected function seedTours(int $count): Collection
    {
        return collect(range(1, $count))->map(function ($i) {
            $tour = Tour::factory()->create([
                'status' => 'approved',
                'tour_operator_id' => $this->seedOperators[$i % $this->seedOperators->count()]->id,
                'featured_image_id' => $this->seedMedia("tour-{$i}.jpg")->id,
            ]);

            foreach (['fr', 'en'] as $locale) {
                TourTranslation::create([
                    'tour_id' => $tour->id,
                    'locale' => $locale,
                    'title' => "Circuit {$i} ({$locale})",
                    'description' => str_repeat("Description du circuit {$i}. ", 20),
                ]);
            }

            return $tour;
        });
    }

    /**
     * @return Collection<int, Activity>
     */
    protected function seedActivities(int $count): Collection
    {
        return collect(range(1, $count))->map(function ($i) {
            $activity = Activity::create([
                'tour_operator_id' => $this->seedOperators[$i % $this->seedOperators->count()]->id,
                'featured_image_id' => $this->seedMedia("activity-{$i}.jpg")->id,
                'slug' => 'activity-'.$i.'-'.Str::random(6),
                'status' => 'active',
                'price' => 5000 + $i,
                'region' => 'Djibouti',
            ]);

            foreach (['fr', 'en'] as $locale) {
                ActivityTranslation::create([
                    'activity_id' => $activity->id,
                    'locale' => $locale,
                    'title' => "Activité {$i} ({$locale})",
                    'short_description' => "Résumé de l'activité {$i}",
                    'description' => str_repeat("Description de l'activité {$i}. ", 20),
                ]);
            }

            foreach (range(1, 2) as $order) {
                $activity->media()->attach($this->seedMedia("activity-{$i}-gallery-{$order}.jpg")->id, ['order' => $order]);
            }

            return $activity;
        });
    }
}
