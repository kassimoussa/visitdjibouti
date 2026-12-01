<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Services\MediaVariantGenerator;
use Illuminate\Console\Command;

/**
 * Génère la miniature (~400 px) et la version moyenne (~1 200 px) des images déjà téléversées.
 * Idempotente et relançable : ce qui existe déjà est ignoré. Les originaux ne sont jamais modifiés.
 */
class GenerateMediaVariants extends Command
{
    protected $signature = 'media:generate-variants
                            {--dry-run : Afficher ce qui serait généré, sans rien écrire (ni fichier, ni base)}
                            {--force : Régénérer aussi les variantes déjà présentes}
                            {--id=* : Ne traiter que ces identifiants de média}
                            {--limit= : Générer au plus N médias (utile pour un premier essai)}';

    protected $description = 'Génère les miniatures (~400 px) et versions moyennes (~1 200 px) des images existantes';

    public function handle(MediaVariantGenerator $generator): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $ids = array_filter(array_map('intval', (array) $this->option('id')));

        $query = Media::query()
            ->whereIn('mime_type', MediaVariantGenerator::SUPPORTED_MIMES)
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id');

        $this->components->info($dryRun ? 'SIMULATION (--dry-run) : aucun fichier ni aucune ligne ne sera modifié.' : 'Génération des variantes d\'image.');
        $this->line('Utilisateur : '.$this->currentUser().' | Disque : public ('.storage_path('app/public').')');

        if (! $dryRun && $this->currentUser() !== 'www-data') {
            $this->components->warn('Lancez plutôt cette commande en tant qu\'utilisateur du serveur web (ex. sudo -u www-data php artisan ...) : sinon le dossier variants/ appartiendra à '.$this->currentUser().' et PHP-FPM ne pourra pas y écrire lors des prochains uploads.');
        }

        $stats = [
            MediaVariantGenerator::GENERATED => 0,
            MediaVariantGenerator::PENDING => 0,
            MediaVariantGenerator::UP_TO_DATE => 0,
            MediaVariantGenerator::MISSING_SOURCE => 0,
            MediaVariantGenerator::TOO_LARGE => 0,
            MediaVariantGenerator::FAILED => 0,
        ];
        $examined = 0;
        $worked = 0;
        $sizes = ['thumbnail' => [], 'medium' => [], 'original' => []];

        $bar = $this->output->createProgressBar((clone $query)->count());
        $bar->start();

        $query->chunkById(50, function ($medias) use ($generator, $dryRun, $force, $limit, &$stats, &$examined, &$worked, &$sizes, $bar) {
            foreach ($medias as $media) {
                if ($limit !== null && $worked >= $limit) {
                    return false;
                }

                $examined++;
                $result = $dryRun ? $generator->inspect($media, $force) : $generator->generate($media, $force);
                $stats[$result['status']] = ($stats[$result['status']] ?? 0) + 1;

                if (in_array($result['status'], [MediaVariantGenerator::GENERATED, MediaVariantGenerator::PENDING], true)) {
                    $worked++;
                    $sizes['original'][] = (int) $media->size;
                    foreach ($result['bytes'] ?? [] as $key => $bytes) {
                        $sizes[$key][] = $bytes;
                    }
                }

                if ($this->output->isVerbose() || in_array($result['status'], [MediaVariantGenerator::FAILED, MediaVariantGenerator::TOO_LARGE], true)) {
                    $bar->clear();
                    $this->line(sprintf(
                        '  #%d %s [%s]%s%s',
                        $media->id,
                        $media->path,
                        $result['status'],
                        $result['needs'] ? ' -> '.implode(', ', $result['needs']) : '',
                        isset($result['message']) ? ' : '.$result['message'] : ''
                    ));
                    $bar->display();
                }

                $bar->advance();
            }

            return true;
        });

        $bar->finish();
        $this->newLine(2);

        $unsupported = Media::query()->whereNotIn('mime_type', MediaVariantGenerator::SUPPORTED_MIMES)->count();

        $this->table(['Résultat', 'Médias'], array_values(array_filter([
            ['Examinés', $examined],
            $dryRun ? ['À générer', $stats[MediaVariantGenerator::PENDING]] : ['Générés', $stats[MediaVariantGenerator::GENERATED]],
            ['Déjà à jour', $stats[MediaVariantGenerator::UP_TO_DATE]],
            ['Fichier source introuvable', $stats[MediaVariantGenerator::MISSING_SOURCE]],
            ['Trop grands pour la mémoire', $stats[MediaVariantGenerator::TOO_LARGE]],
            ['Échecs', $stats[MediaVariantGenerator::FAILED]],
            ['Hors périmètre (GIF, SVG, vidéo, documents)', $unsupported],
        ])));

        if (! $dryRun && $sizes['thumbnail'] !== []) {
            $this->line(sprintf(
                'Poids moyen : original %s Ko | version moyenne %s Ko | miniature %s Ko',
                $this->averageKb($sizes['original']),
                $this->averageKb($sizes['medium']),
                $this->averageKb($sizes['thumbnail'])
            ));
        }

        if ($dryRun) {
            $this->components->info('Simulation terminée. Relancez sans --dry-run pour générer.');
        }

        return $stats[MediaVariantGenerator::FAILED] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function averageKb(array $bytes): string
    {
        return $bytes === [] ? '-' : (string) round(array_sum($bytes) / count($bytes) / 1024);
    }

    private function currentUser(): string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            return posix_getpwuid(posix_geteuid())['name'] ?? 'inconnu';
        }

        return get_current_user();
    }
}
