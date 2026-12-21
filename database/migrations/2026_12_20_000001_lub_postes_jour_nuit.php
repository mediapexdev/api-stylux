<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Fiches lubrifiants : on passe de 2 présentoirs (îlot 1 / îlot 2) à un présentoir et 2 postes (Jour / Nuit).
// La colonne lub_mouvements.ilot désigne désormais le poste (1 = jour, 2 = nuit).
// Le stock de nuit ne se saisit plus : c'est la fermeture du jour. On supprime donc le stock initial saisi
// sur une fiche de nuit quand la fiche de jour du même jour a déjà le sien (sinon il serait compté deux fois).
class LubPostesJourNuit extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('lub_mouvements')) return;
        $inits = DB::table('lub_mouvements')->where('lot', 'like', 'INIT-%-I2')->distinct()->pluck('lot');
        foreach ($inits as $lot) {
            $lotJour = substr($lot, 0, -1) . '1';
            if (DB::table('lub_mouvements')->where('lot', $lotJour)->exists()
                || DB::table('lub_mouvements')->where('lot', 'FICHE-' . substr($lot, 5, 10) . '-I1')->exists()) {
                DB::table('lub_mouvements')->where('lot', $lot)->delete();
            }
        }
        DB::table('lub_mouvements')->where('lot', 'like', 'FICHE-%-I1')->update(['reference' => 'Fiche poste Matin']);
        DB::table('lub_mouvements')->where('lot', 'like', 'FICHE-%-I2')->update(['reference' => 'Fiche poste Soir']);
    }

    public function down()
    {
    }
}
