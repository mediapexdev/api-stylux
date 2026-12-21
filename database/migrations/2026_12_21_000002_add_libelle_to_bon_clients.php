<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Libellé d'un bon hors caisse : report de solde, avance client...
class AddLibelleToBonClients extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('bon_clients', 'libelle')) {
            Schema::table('bon_clients', function (Blueprint $table) {
                $table->string('libelle')->nullable()->after('montant');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('bon_clients', 'libelle')) {
            Schema::table('bon_clients', function (Blueprint $table) { $table->dropColumn('libelle'); });
        }
    }
}
