<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Règlements de clients par carte TPE, saisis directement sur la fiche de synthèse (chef de piste / gérant)
class CreateSyntheseReglementsCarte extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('synthese_reglements_carte')) {
            Schema::create('synthese_reglements_carte', function (Blueprint $table) {
                $table->id();
                $table->date('date')->index();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->string('client_nom');
                $table->double('montant', 14, 2);
                $table->string('reference', 60)->nullable(); // n° de ticket / carte
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('synthese_reglements_carte');
    }
}
