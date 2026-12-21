<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Postes des fiches lubrifiants renommés : Matin (08h - 17h) et Soir (17h - 08h)
class LubPostesMatinSoir extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('lub_mouvements')) return;
        DB::table('lub_mouvements')->where('lot', 'like', 'FICHE-%-I1')->update(['reference' => 'Fiche poste Matin', 'poste' => 'matin']);
        DB::table('lub_mouvements')->where('lot', 'like', 'FICHE-%-I2')->update(['reference' => 'Fiche poste Soir', 'poste' => 'soir']);
    }

    public function down()
    {
    }
}
