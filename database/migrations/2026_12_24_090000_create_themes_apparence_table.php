<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chantier « apparence », lot B (DESIGN.md § 2.6) : les thèmes de
 * Console › Apparence.
 *
 *  - `statut` : `brouillon` (un seul, partagé par les administrateurs),
 *    `publie` (un seul : celui que voit l'application), `archive` (les
 *    anciens publiés — l'historique, d'où l'on revient en un clic) ;
 *  - `reglages` : les choix (palette ou couleurs, température, barre,
 *    lueurs) ;
 *  - `nuances` : le thème complet calculé, figé à l'enregistrement — une
 *    amélioration du générateur ne change pas un thème en ligne.
 *
 * Sans ligne publiée, l'application suit `config('apparence.palette')`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('themes_apparence', function (Blueprint $table) {
            $table->id();
            $table->string('statut', 12);
            $table->string('nom', 60);
            $table->json('reglages');
            $table->json('nuances');
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('publie_le')->nullable();
            $table->timestamps();

            $table->index(['statut', 'publie_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('themes_apparence');
    }
};
