<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écran « Infos pratiques » de l'app mobile (GET /api/practical-info).
 *
 * Même modèle que organization_info / embassies : une table principale
 * + une table *_translations (une ligne par locale) pour les champs traduisibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Réglages (enregistrement unique)
        Schema::create('practical_info_settings', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Schema::create('practical_info_setting_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setting_id')->constrained('practical_info_settings')->onDelete('cascade');
            $table->string('locale', 5);
            $table->text('intro')->nullable();
            $table->text('disclaimer')->nullable();
            $table->timestamps();

            $table->unique(['setting_id', 'locale'], 'pi_setting_trans_unique');
        });

        // Numéros d'urgence
        Schema::create('emergency_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->comment('Texte affiché, ex. « 35 38 91 »');
            $table->string('tel', 20)->nullable()->comment('Valeur composable ; null = non appelable');
            $table->boolean('emphasize')->default(false);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('emergency_number_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emergency_number_id')->constrained('emergency_numbers')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('label');
            $table->timestamps();

            $table->unique(['emergency_number_id', 'locale'], 'emergency_number_trans_unique');
        });

        // Sections
        Schema::create('practical_info_sections', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('icon', 30);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('practical_info_section_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('practical_info_sections')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('title');
            $table->timestamps();

            $table->unique(['section_id', 'locale'], 'pi_section_trans_unique');
        });

        // Blocs d'une section (paragraph | bullets | contacts | link)
        Schema::create('practical_info_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('practical_info_sections')->onDelete('cascade');
            $table->string('type', 20);
            $table->string('url')->nullable()->comment('Type link uniquement');
            $table->boolean('muted')->default(false)->comment('Type paragraph uniquement');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['section_id', 'is_active', 'sort_order'], 'pi_blocks_section_order_idx');
        });

        Schema::create('practical_info_block_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained('practical_info_blocks')->onDelete('cascade');
            $table->string('locale', 5);
            $table->text('title')->nullable();
            $table->text('text')->nullable();
            $table->text('intro')->nullable();
            $table->text('note')->nullable();
            $table->text('label')->nullable();
            $table->text('address')->nullable();
            $table->timestamps();

            $table->unique(['block_id', 'locale'], 'pi_block_trans_unique');
        });

        // Éléments d'un bloc « bullets »
        Schema::create('practical_info_block_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained('practical_info_blocks')->onDelete('cascade');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['block_id', 'sort_order']);
        });

        Schema::create('practical_info_block_item_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('practical_info_block_items')->onDelete('cascade');
            $table->string('locale', 5);
            $table->text('text');
            $table->timestamps();

            $table->unique(['item_id', 'locale'], 'pi_item_trans_unique');
        });

        // Lignes d'un bloc « contacts »
        Schema::create('practical_info_contact_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained('practical_info_blocks')->onDelete('cascade');
            $table->string('number', 50);
            $table->string('tel', 20)->nullable();
            $table->boolean('emphasize')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['block_id', 'sort_order']);
        });

        Schema::create('practical_info_contact_row_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('row_id')->constrained('practical_info_contact_rows')->onDelete('cascade');
            $table->string('locale', 5);
            $table->string('label');
            $table->timestamps();

            $table->unique(['row_id', 'locale'], 'pi_row_trans_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practical_info_contact_row_translations');
        Schema::dropIfExists('practical_info_contact_rows');
        Schema::dropIfExists('practical_info_block_item_translations');
        Schema::dropIfExists('practical_info_block_items');
        Schema::dropIfExists('practical_info_block_translations');
        Schema::dropIfExists('practical_info_blocks');
        Schema::dropIfExists('practical_info_section_translations');
        Schema::dropIfExists('practical_info_sections');
        Schema::dropIfExists('emergency_number_translations');
        Schema::dropIfExists('emergency_numbers');
        Schema::dropIfExists('practical_info_setting_translations');
        Schema::dropIfExists('practical_info_settings');
    }
};
