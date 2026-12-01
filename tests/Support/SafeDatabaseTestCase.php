<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Base des tests qui utilisent la base de données.
 *
 * RefreshDatabase exécute `migrate:fresh` (supprime toutes les tables) : on refuse de continuer
 * si la connexion ne vise pas une base dédiée aux tests (*_testing) ou SQLite en mémoire.
 */
abstract class SafeDatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $database = (string) DB::connection()->getDatabaseName();

        if ($database !== ':memory:' && ! str_ends_with($database, '_testing')) {
            throw new \RuntimeException(
                "Refus d'exécuter RefreshDatabase sur la base « {$database} » : ".
                'seules les bases dédiées (*_testing) ou SQLite en mémoire sont autorisées. '.
                'Vérifier DB_DATABASE dans phpunit.xml.'
            );
        }
    }
}
