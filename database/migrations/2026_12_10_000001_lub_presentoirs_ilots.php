<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Un présentoir par îlot (chaque pompiste a le sien), sauf les produits à stock commun (fûts vrac).
// + prix de vente du 13 juin 2026 (fiche lubrifiants papier) et produit Spirax S2 G 80W90 vrac.
class LubPresentoirsIlots extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('lub_mouvements', 'ilot')) {
            Schema::table('lub_mouvements', function (Blueprint $table) {
                $table->unsignedTinyInteger('ilot')->nullable()->after('emplacement'); // 1 | 2 | null = commun
            });
        }
        if (!Schema::hasColumn('lub_produits', 'stock_commun')) {
            Schema::table('lub_produits', function (Blueprint $table) {
                $table->boolean('stock_commun')->default(false)->after('actif');
            });
        }
        $now = now();

        if (!DB::table('lub_produits')->where('designation', 'like', 'SPIRAX S2 G%')->exists()) {
            DB::table('lub_produits')->insert([
                'ordre' => 21, 'code' => null, 'designation' => 'SPIRAX S2 G 80W90 VRAC (fût 209 L)', 'famille' => 'Spirax',
                'unite' => 'litre', 'contenance' => 1, 'colis_qte' => 209, 'colis' => 'fût', 'prix_vente' => 3300, 'prix_achat' => 0,
                'seuil' => 0, 'actif' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('lub_produits')->where('designation', 'like', 'GADUS%')->increment('ordre');
        }
        // Fûts vendus au litre : un seul fût pour les deux îlots
        DB::table('lub_produits')->where('unite', 'litre')->orWhere('unite', 'fut')->update(['stock_commun' => true]);

        // Prix de vente "nouveaux prix à partir du 13 juin 2026"
        $prix = [
            'HELIX HX5 15W50 1L' => [4300, 'HELIX HX5 15W40 1L'], 'HELIX HX5 15W40 1L' => [4300, null],
            'ADVANCE 4T AX5 15W40 1L' => [4100, null], 'HELIX HX5 15W40 5L' => [18000, null],
            'HELIX HX3 20W50 1L' => [4000, null], 'ADVANCE 4T AX3 20W50 1L' => [3900, null], 'HELIX HX3 20W50 5L' => [19000, null],
            'HELIX HX7 10W40 1L' => [6000, null], 'ADVANCE 4T AX7 10W40 1L' => [6000, null], 'HELIX HX7 10W40 4L' => [21750, null],
            'RIMULA R1 50 1L' => [3800, null], 'RIMULA R1 50 5L' => [17500, null], 'RIMULA R1 50 VRAC (fût 209 L)' => [3000, null],
            'RIMULA R2 50 1L' => [3800, null], 'RIMULA R2 50 5L' => [17500, null], 'RIMULA R2 50 20L' => [65000, null],
            'SPIRAX ATF 1L' => [5200, null], 'HELIX ULTRA 5W40 1L' => [10000, null], 'HELIX ULTRA 5W40 4L' => [38400, null],
            'HELIX ULTRA 5W30 5L' => [50000, null], 'HELIX ULTRA 5W30 1L' => [11000, null],
        ];
        foreach ($prix as $designation => [$pv, $nouveauNom]) {
            $maj = ['prix_vente' => $pv, 'updated_at' => $now];
            if ($nouveauNom) $maj['designation'] = $nouveauNom;
            DB::table('lub_produits')->where('designation', $designation)->update($maj);
        }
    }

    public function down()
    {
        if (Schema::hasColumn('lub_mouvements', 'ilot')) {
            Schema::table('lub_mouvements', function (Blueprint $table) { $table->dropColumn('ilot'); });
        }
        if (Schema::hasColumn('lub_produits', 'stock_commun')) {
            Schema::table('lub_produits', function (Blueprint $table) { $table->dropColumn('stock_commun'); });
        }
    }
}
