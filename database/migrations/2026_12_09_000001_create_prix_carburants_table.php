<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Historique des prix des carburants : chaque prix a une date d'effet.
// Une caisse prend toujours le prix en vigueur a sa date, un changement de prix
// (ex. en fevrier) ne touche donc jamais les periodes precedentes.
class CreatePrixCarburantsTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('prix_carburants')) {
            Schema::create('prix_carburants', function (Blueprint $table) {
                $table->id();
                $table->string('carburant', 30);
                $table->double('prix', 14, 4);
                $table->date('date_effet');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('note')->nullable();
                $table->timestamps();
                $table->unique(['carburant', 'date_effet']);
            });
        }

        // Prix de depart : le prix actuel des pistolets, valable depuis toujours
        $existants = DB::table('pistolets')->whereNull('deleted_at')->whereNotNull('prix')
            ->select(DB::raw('LOWER(TRIM(carburant)) as carburant'), 'prix')->get();
        foreach ($existants->groupBy('carburant') as $carburant => $lignes) {
            if ($carburant === '' || DB::table('prix_carburants')->where('carburant', $carburant)->exists()) continue;
            $prix = $lignes->groupBy('prix')->sortByDesc(function ($g) { return count($g); })->keys()->first();
            DB::table('prix_carburants')->insert([
                'carburant' => $carburant, 'prix' => $prix, 'date_effet' => '2000-01-01',
                'note' => 'Prix initial (repris des pistolets)', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('prix_carburants');
    }
}
