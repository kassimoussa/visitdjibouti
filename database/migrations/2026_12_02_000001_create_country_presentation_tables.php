<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écran « Présentation du pays » de l'app mobile (GET /api/country-presentation).
 *
 * Même modèle que les infos pratiques : tables principales + tables *_translations
 * (une ligne par locale). Les fichiers des photos sont dans la médiathèque (table media).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Photos (crédits obligatoires : auteur, licence, page d'origine)
        Schema::create('country_presentation_photos', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('author');
            $table->string('license', 100);
            $table->string('source_url', 500);
            $table->string('import_from', 500)->nullable()->comment('URL de téléchargement initial (seeder)');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // Réglages (enregistrement unique) : carte d'accueil, en-tête, titres
        Schema::create('country_presentation_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_photo_id')->nullable()->constrained('country_presentation_photos')->nullOnDelete();
            $table->foreignId('hero_photo_id')->nullable()->constrained('country_presentation_photos')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('country_presentation_setting_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setting_id')->constrained('country_presentation_settings')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('card_title')->nullable();
            $table->string('card_subtitle')->nullable();
            $table->text('card_teaser')->nullable();
            $table->string('hero_title')->nullable();
            $table->string('hero_subtitle')->nullable();
            $table->string('facts_title')->nullable();
            $table->string('credits_title')->nullable();
            $table->string('credits_source')->nullable();
            $table->timestamps();

            $table->unique(['setting_id', 'locale'], 'cp_setting_trans_unique');
        });

        // Chiffres clés
        Schema::create('country_presentation_facts', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('icon', 30);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('country_presentation_fact_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fact_id')->constrained('country_presentation_facts')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('label')->nullable();
            $table->string('value', 100)->nullable();
            $table->timestamps();

            $table->unique(['fact_id', 'locale'], 'cp_fact_trans_unique');
        });

        // Sections de texte
        Schema::create('country_presentation_sections', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('icon', 30);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('country_presentation_section_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('country_presentation_sections')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->unique(['section_id', 'locale'], 'cp_section_trans_unique');
        });

        // Photos d'une section (0 à 2, ordonnées)
        Schema::create('country_presentation_section_photo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('country_presentation_sections')->onDelete('cascade');
            $table->foreignId('photo_id')->constrained('country_presentation_photos')->onDelete('cascade');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['section_id', 'photo_id'], 'cp_section_photo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('country_presentation_section_photo');
        Schema::dropIfExists('country_presentation_section_translations');
        Schema::dropIfExists('country_presentation_sections');
        Schema::dropIfExists('country_presentation_fact_translations');
        Schema::dropIfExists('country_presentation_facts');
        Schema::dropIfExists('country_presentation_setting_translations');
        Schema::dropIfExists('country_presentation_settings');
        Schema::dropIfExists('country_presentation_photos');
    }
};
