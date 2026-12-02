<?php

namespace App\Services;

use App\Models\CountryPresentationPhoto;
use App\Models\Media;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Photos de l'écran « Présentation du pays » :
 *  - enregistrement d'une image dans la médiathèque existante (fichier sur le disque public,
 *    ligne media, miniature et version moyenne WebP via MediaVariantGenerator) ;
 *  - import unique depuis Wikimedia Commons (seeder / commande artisan, jamais pendant une requête API).
 *
 * Wikimedia : User-Agent descriptif obligatoire, et réponse 429 si les requêtes sont trop rapprochées.
 * On essaie d'abord le fichier original, puis la version 960 px fournie en secours.
 */
class CountryPresentationPhotoImporter
{
    public const STATUS_ORIGINAL = 'original';

    public const STATUS_FALLBACK = 'fallback';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    public const MAX_BYTES = 20 * 1024 * 1024;

    public const MAX_ATTEMPTS = 3;

    public const MAX_RETRY_WAIT = 30;

    public const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @var Closure(int): void */
    private Closure $sleeper;

    public function __construct(?Closure $sleeper = null)
    {
        $this->sleeper = $sleeper ?? fn (int $seconds) => sleep($seconds);
    }

    public function setSleeper(Closure $sleeper): static
    {
        $this->sleeper = $sleeper;

        return $this;
    }

    public static function userAgent(): string
    {
        return config('services.wikimedia.user_agent') ?: sprintf(
            'VisitDjiboutiBackend/1.0 (%s; %s) country-presentation-import',
            config('app.url'),
            config('mail.from.address')
        );
    }

    /**
     * URL du fichier original à partir d'une URL de vignette Wikimedia :
     * …/commons/thumb/0/07/X.jpg/960px-X.jpg → …/commons/0/07/X.jpg. Null si ce n'est pas une vignette.
     */
    public static function originalUrl(string $thumbUrl): ?string
    {
        if (! str_contains($thumbUrl, '/thumb/')) {
            return null;
        }

        $original = preg_replace('#/thumb/(.+)/[^/]+$#', '/$1', $thumbUrl);

        return $original !== $thumbUrl ? $original : null;
    }

    /**
     * Télécharge la photo si elle n'a pas encore de fichier (ou toujours avec $force).
     *
     * @return array{status: string, url?: string, message?: string}
     */
    public function importFromWikimedia(CountryPresentationPhoto $photo, bool $force = false): array
    {
        if ($photo->media_id && $photo->media && ! $force) {
            return ['status' => self::STATUS_SKIPPED];
        }

        if (empty($photo->import_from)) {
            return ['status' => self::STATUS_FAILED, 'message' => 'Aucune URL import_from'];
        }

        $candidates = array_filter([
            self::STATUS_ORIGINAL => self::originalUrl($photo->import_from),
            self::STATUS_FALLBACK => $photo->import_from,
        ]);

        $errors = [];
        foreach ($candidates as $status => $url) {
            try {
                $bytes = $this->download($url);
                $media = $this->storeInMediaLibrary(
                    $bytes,
                    rawurldecode(basename(parse_url($url, PHP_URL_PATH) ?: $photo->slug)),
                    'Présentation du pays – '.$photo->slug
                );
                $photo->update(['media_id' => $media->id]);

                return ['status' => $status, 'url' => $url];
            } catch (Throwable $e) {
                $errors[] = "{$status}: {$e->getMessage()}";
            }
        }

        return ['status' => self::STATUS_FAILED, 'message' => implode(' | ', $errors)];
    }

    /**
     * Enregistre une image dans la médiathèque (même rangement que les envois de l'administration)
     * et génère ses variantes. Lève une exception si les octets ne sont pas une image JPEG/PNG/WebP.
     */
    public function storeInMediaLibrary(string $bytes, string $originalName, ?string $title = null): Media
    {
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? null;

        if (! $info || ! isset(self::EXTENSIONS[$mime])) {
            throw new \RuntimeException('Fichier non reconnu comme image JPEG, PNG ou WebP');
        }

        $base = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'photo';
        $fileName = Str::limit($base, 80, '').'_'.time().'_'.Str::lower(Str::random(6)).'.'.self::EXTENSIONS[$mime];
        $relative = 'media/images/'.$fileName;

        if (! Storage::disk('public')->put($relative, $bytes)) {
            throw new \RuntimeException("Écriture impossible : {$relative}");
        }

        try {
            $media = Media::create([
                'filename' => $fileName,
                'original_name' => $originalName,
                'mime_type' => $mime,
                'size' => strlen($bytes),
                'path' => 'storage/'.$relative,
                'thumbnail_path' => null,
                'type' => 'images',
            ]);

            if ($title) {
                $media->translations()->create(['locale' => 'fr', 'title' => Str::limit($title, 250, '')]);
            }
        } catch (Throwable $e) {
            Storage::disk('public')->delete($relative);

            throw $e;
        }

        // Miniature (~400 px) + version moyenne (~1 200 px) ; ne lève jamais d'exception
        $media->generateVariants();

        return $media->fresh();
    }

    /**
     * GET avec User-Agent descriptif ; réessaie sur 429/503 en respectant Retry-After.
     */
    private function download(string $url): string
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            /** @var Response $response */
            $response = Http::withHeaders(['User-Agent' => self::userAgent()])
                ->timeout(120)
                ->get($url);

            if (in_array($response->status(), [429, 503], true) && $attempt < self::MAX_ATTEMPTS) {
                $wait = (int) $response->header('Retry-After') ?: 5 * $attempt;
                ($this->sleeper)(min(max($wait, 1), self::MAX_RETRY_WAIT));

                continue;
            }

            if (! $response->successful()) {
                throw new \RuntimeException("HTTP {$response->status()}");
            }

            $bytes = $response->body();
            if (strlen($bytes) > self::MAX_BYTES) {
                throw new \RuntimeException('Fichier trop volumineux ('.round(strlen($bytes) / 1048576, 1).' Mo)');
            }

            return $bytes;
        }

        throw new \RuntimeException('Trop de tentatives');
    }
}
