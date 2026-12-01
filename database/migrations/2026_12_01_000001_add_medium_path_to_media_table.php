<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chemin de la version moyenne (~1 200 px) d'une image.
     * `thumbnail_path` (existant) contient la miniature (~400 px).
     * Les deux restent NULL tant que les variantes n'ont pas été générées :
     * l'API renvoie alors l'image originale.
     */
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('medium_path')->nullable()->after('thumbnail_path');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('medium_path');
        });
    }
};
