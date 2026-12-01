<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Génère, à partir de l'image originale d'un média (qui n'est jamais modifiée) :
 *  - une miniature   (~400 px de large)  -> colonne media.thumbnail_path, pour les listes ;
 *  - une version moyenne (~1 200 px)     -> colonne media.medium_path, pour les fiches.
 *
 * Les variantes sont des WebP (la transparence des logos PNG est conservée), jamais agrandies,
 * stockées à côté de l'original dans un sous-dossier `variants/` : {id}_w400.webp, {id}_w1200.webp.
 * Une colonne n'est renseignée qu'après écriture réussie du fichier : l'API ne peut donc jamais
 * pointer vers une variante absente (sinon elle renvoie l'original).
 *
 * Aucune méthode ne lève d'exception : l'upload d'un média ne doit jamais échouer à cause d'une miniature.
 */
class MediaVariantGenerator
{
    public const GENERATED = 'generated';

    public const PENDING = 'pending';

    public const UP_TO_DATE = 'up_to_date';

    public const UNSUPPORTED = 'unsupported';

    public const MISSING_SOURCE = 'missing_source';

    public const TOO_LARGE = 'too_large';

    public const FAILED = 'failed';

    public const VARIANTS_DIR = 'variants';

    /** GIF (animé) et SVG (vectoriel) sont volontairement exclus : l'original est déjà le bon format. */
    public const SUPPORTED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Ordre important : la version moyenne est produite avant la miniature, à partir de la même image décodée.
     */
    public const VARIANTS = [
        'medium' => ['column' => 'medium_path', 'width' => 1200, 'quality' => 80],
        'thumbnail' => ['column' => 'thumbnail_path', 'width' => 400, 'quality' => 75],
    ];

    /** Mémoire estimée par pixel décodé (RGBA + copies lors de la rotation EXIF / du redimensionnement). */
    private const MEMORY_BYTES_PER_PIXEL = 10;

    public function __construct(private readonly string $diskName = 'public') {}

    public function isSupported(Media $media): bool
    {
        return in_array(strtolower((string) $media->mime_type), self::SUPPORTED_MIMES, true);
    }

    /**
     * Ce qu'il resterait à faire pour ce média, sans rien écrire (utilisé par --dry-run).
     *
     * @return array{status: string, needs: list<string>}
     */
    public function inspect(Media $media, bool $force = false): array
    {
        if (! $this->isSupported($media)) {
            return ['status' => self::UNSUPPORTED, 'needs' => []];
        }

        $source = Media::storageRelativePath($media->path);
        if ($source === null || ! $this->disk()->exists($source)) {
            return ['status' => self::MISSING_SOURCE, 'needs' => []];
        }

        $needs = [];
        foreach (array_keys(self::VARIANTS) as $key) {
            if ($force || ! $this->hasVariant($media, $key)) {
                $needs[] = $key;
            }
        }

        return ['status' => $needs === [] ? self::UP_TO_DATE : self::PENDING, 'needs' => $needs];
    }

    /**
     * Génère les variantes manquantes (toutes si $force). Idempotent.
     *
     * @return array{status: string, needs: list<string>, message?: string, bytes?: array<string, int>}
     */
    public function generate(Media $media, bool $force = false): array
    {
        try {
            $plan = $this->inspect($media, $force);
            if ($plan['status'] !== self::PENDING) {
                return $plan;
            }

            $source = Media::storageRelativePath($media->path);
            $contents = $this->disk()->get($source);

            $size = is_string($contents) ? @getimagesizefromstring($contents) : false;
            if (! $size) {
                return ['status' => self::FAILED, 'needs' => $plan['needs'], 'message' => 'Image illisible'];
            }

            if (! $this->fitsInMemory($size[0], $size[1], strlen($contents))) {
                return [
                    'status' => self::TOO_LARGE,
                    'needs' => $plan['needs'],
                    'message' => "Image trop grande pour la mémoire disponible ({$size[0]}x{$size[1]} px) : relancer via la commande artisan.",
                ];
            }

            $image = (new ImageManager(new Driver))->read($contents);
            unset($contents);

            $columns = [];
            $bytes = [];
            foreach (self::VARIANTS as $key => $definition) {
                if (! in_array($key, $plan['needs'], true)) {
                    continue;
                }

                $encoded = $image->scaleDown(width: $definition['width'])
                    ->toWebp(quality: $definition['quality'])
                    ->toString();

                $relative = $this->variantPath($source, $media, $definition['width']);
                if (! $this->disk()->put($relative, $encoded)) {
                    throw new \RuntimeException("Écriture impossible : {$relative} (droits du dossier ? lancer en tant que l'utilisateur du serveur web).");
                }

                $columns[$definition['column']] = 'storage/'.$relative;
                $bytes[$key] = strlen($encoded);
            }

            $media->forceFill($columns);
            $media->timestamps = false; // ne pas modifier updated_at pour une opération technique
            $media->save();
            $media->timestamps = true;

            return ['status' => self::GENERATED, 'needs' => $plan['needs'], 'bytes' => $bytes];
        } catch (\Throwable $e) {
            Log::warning('Génération des variantes d\'image impossible', ['media_id' => $media->id, 'error' => $e->getMessage()]);

            return ['status' => self::FAILED, 'needs' => [], 'message' => $e->getMessage()];
        }
    }

    /**
     * Supprime les fichiers de variantes d'un média. Ne supprime jamais l'original,
     * même si une colonne le référence (cas historique : thumbnail_path == path).
     */
    public function deleteVariants(Media $media): void
    {
        try {
            foreach (self::VARIANTS as $definition) {
                $path = $media->{$definition['column']};
                $relative = Media::storageRelativePath($path);

                if ($relative !== null && $path !== $media->path && str_contains($relative, '/'.self::VARIANTS_DIR.'/')) {
                    $this->disk()->delete($relative);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Suppression des variantes d\'image impossible', ['media_id' => $media->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Une variante est « réelle » si la colonne est renseignée, distincte de l'original et que le fichier existe.
     */
    private function hasVariant(Media $media, string $key): bool
    {
        $path = $media->{self::VARIANTS[$key]['column']};

        if (empty($path) || $path === $media->path) {
            return false;
        }

        $relative = Media::storageRelativePath($path);

        return $relative !== null && $this->disk()->exists($relative);
    }

    private function variantPath(string $sourceRelative, Media $media, int $width): string
    {
        $directory = dirname($sourceRelative);
        $directory = $directory === '.' ? '' : $directory.'/';

        return $directory.self::VARIANTS_DIR.'/'.$media->id.'_w'.$width.'.webp';
    }

    private function fitsInMemory(int $width, int $height, int $fileBytes): bool
    {
        $limit = $this->memoryLimitBytes();
        if ($limit <= 0) {
            return true; // illimitée (CLI par défaut)
        }

        $needed = $width * $height * self::MEMORY_BYTES_PER_PIXEL + $fileBytes * 2;

        return $needed < $limit - memory_get_usage(true) - 8 * 1024 * 1024;
    }

    private function memoryLimitBytes(): int
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return 0;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function disk(): Filesystem
    {
        return Storage::disk($this->diskName);
    }
}
