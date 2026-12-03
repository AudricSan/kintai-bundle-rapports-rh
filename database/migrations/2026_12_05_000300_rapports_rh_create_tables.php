<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table du bundle « rapports RH », dans la base de chaque organisation où il est activé : un seul modèle « rapport sur
 * un employé », de type `embauche` ou `demission` (colonne `type`).
 *  - colonnes communes : magasin, employé rattaché (facultatif), numéro et nom, date d'effet (date d'embauche ou de
 *    démission), notes, auteur ;
 *  - colonnes propres à l'embauche (fiche d'état civil, coordonnées, garant) et à la démission (motif, préavis,
 *    responsable) : nulles pour l'autre type.
 * Ces colonnes portent des données personnelles : aucune ne doit sortir dans un journal ou une notification.
 * Pas de clés étrangères : `users` et `stores` appartiennent au noyau ; les suppressions de dépendants sont explicites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rapports_rh_rapports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type', 16);
            $table->string('employee_number')->nullable();
            $table->string('employee_name');
            $table->date('effective_date')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();

            // Embauche.
            $table->string('furigana_last_name')->nullable();
            $table->string('furigana_first_name')->nullable();
            $table->string('gender')->nullable();
            $table->string('tax_classification')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('education')->nullable();
            $table->string('postal_code')->nullable();
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('mobile_phone')->nullable();
            $table->string('email')->nullable();
            $table->string('guarantor_name')->nullable();
            $table->string('guarantor_phone')->nullable();
            $table->string('hired_by')->nullable();

            // Démission.
            $table->text('reason')->nullable();
            $table->text('resignation_notice')->nullable();
            $table->string('person_in_charge')->nullable();

            $table->timestamps();

            $table->index(['store_id', 'type']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports_rh_rapports');
    }
};
