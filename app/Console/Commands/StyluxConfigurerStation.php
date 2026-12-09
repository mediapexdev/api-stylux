<?php

namespace App\Console\Commands;

use App\Models\PrixCarburant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Organisation réelle de la station Shell Point d'Eau :
 * 2 pompistes par jour (24 h), une seule fiche chacun.
 *   Îlot 1 / Pompe 1 : Gasoil 1, Gasoil 2, Gasoil 3, Gasoil 4
 *   Îlot 2 / Pompe 2 : Gasoil 5, Gasoil 6, Super 1, Super 2 (ventes gasoil + super cumulées sur la même caisse)
 */
class StyluxConfigurerStation extends Command
{
    protected $signature = 'stylux:configurer-station
        {--index-30-11 : Mettre comme index de départ les index de la veille relevés sur les fiches du 30/11/2026}
        {--simuler : Afficher ce qui serait fait sans rien modifier}';

    protected $description = "Configure les 2 pompes de la station (Pompe 1 : Gasoil 1-4, Pompe 2 : Gasoil 5-6 + Super 1-2)";

    const STATION = [
        1 => ['Gasoil 1' => 'gasoil', 'Gasoil 2' => 'gasoil', 'Gasoil 3' => 'gasoil', 'Gasoil 4' => 'gasoil'],
        2 => ['Gasoil 5' => 'gasoil', 'Gasoil 6' => 'gasoil', 'Super 1' => 'super', 'Super 2' => 'super'],
    ];

    // Index de la VEILLE (fermeture du 29/11) lus sur les fiches papier du 30/11/2026 (null = non renseigné sur la fiche)
    const INDEX_29_11 = [
        'Gasoil 1' => ['E' => 1683531.28, 'M' => 837113],
        'Gasoil 2' => ['E' => 4775634.95, 'M' => 2606040],
        'Gasoil 5' => ['E' => null, 'M' => 544208],
        'Gasoil 6' => ['E' => null, 'M' => 983267],
        'Super 1' => ['E' => null, 'M' => 357652],
        'Super 2' => ['E' => null, 'M' => 400633],
    ];

    private static function norm($s)
    {
        $s = strtolower(trim((string) $s));
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e']);
        return preg_replace('/[^a-z0-9]/', '', str_replace('gazoil', 'gasoil', $s));
    }

    public function handle()
    {
        $simuler = (bool) $this->option('simuler');
        if ($simuler) $this->warn('SIMULATION : rien ne sera modifié.');
        $now = now();
        $aujourdhui = $now->toDateString();

        DB::beginTransaction();
        try {
            $pistolets = DB::table('pistolets')->whereNull('deleted_at')->orderBy('id')->get();
            $utilises = [];
            $pompesGardees = [];

            foreach (self::STATION as $num => $liste) {
                // Îlot et pompe n° $num
                $ilot = DB::table('ilots')->whereNull('deleted_at')->where('numero', (string) $num)->first();
                $ilotId = $ilot ? $ilot->id : ($simuler ? 0 : DB::table('ilots')->insertGetId(['numero' => (string) $num, 'created_at' => $now, 'updated_at' => $now]));
                if (!$ilot) $this->line("Îlot $num créé");
                $pompe = DB::table('pompes')->whereNull('deleted_at')->where('numero', (string) $num)->orderBy('id')->first();
                if ($pompe) {
                    if (!$simuler) DB::table('pompes')->where('id', $pompe->id)->update(['ilot_id' => $ilotId, 'updated_at' => $now]);
                    $pompeId = $pompe->id;
                } else {
                    $pompeId = $simuler ? 0 : DB::table('pompes')->insertGetId(['numero' => (string) $num, 'ilot_id' => $ilotId, 'created_at' => $now, 'updated_at' => $now]);
                    $this->line("Pompe $num créée");
                }
                $pompesGardees[] = $pompeId;

                $rang = 0;
                foreach ($liste as $nom => $carburant) {
                    $rang++;
                    $numero = ($num - 1) * 4 + $rang;
                    // 1) même nom  2) un pistolet libre du même carburant  3) création
                    $p = $pistolets->first(function ($x) use ($nom, $utilises) {
                        return !in_array($x->id, $utilises) && self::norm($x->nom) === self::norm($nom);
                    }) ?: $pistolets->first(function ($x) use ($carburant, $utilises) {
                        return !in_array($x->id, $utilises) && self::norm($x->carburant) === $carburant;
                    });
                    $prix = PrixCarburant::prixAu($carburant, $aujourdhui) ?? ($p ? $p->prix : 0);
                    $donnees = ['nom' => $nom, 'numero' => (string) $numero, 'carburant' => $carburant, 'pompe_id' => $pompeId, 'prix' => $prix, 'updated_at' => $now];
                    if ($this->option('index-30-11') && isset(self::INDEX_29_11[$nom])) {
                        $ix = self::INDEX_29_11[$nom];
                        if ($ix['M'] !== null) $donnees['indexM'] = $ix['M'];
                        if ($ix['E'] !== null) $donnees['indexE'] = $ix['E'];
                    }
                    if ($p) {
                        $utilises[] = $p->id;
                        if (!$simuler) DB::table('pistolets')->where('id', $p->id)->update($donnees);
                        $this->line(sprintf('Pompe %d : %-9s <- pistolet #%d (%s)', $num, $nom, $p->id, $p->nom));
                    } else {
                        if (!$simuler) DB::table('pistolets')->insert($donnees + ['created_at' => $now, 'indexE' => $donnees['indexE'] ?? 0, 'indexM' => $donnees['indexM'] ?? 0]);
                        $this->line(sprintf('Pompe %d : %-9s créé', $num, $nom));
                    }
                    if (isset($donnees['indexM'])) {
                        $this->line(sprintf('           index de départ : méca %s%s', $donnees['indexM'], isset($donnees['indexE']) ? ', électr ' . $donnees['indexE'] : ''));
                    }
                }
            }

            // Pistolets en trop : supprimés s'ils n'ont jamais servi, sinon détachés (historique conservé)
            foreach ($pistolets as $x) {
                if (in_array($x->id, $utilises)) continue;
                $aServi = DB::table('compteurs')->where('pistolet_id', $x->id)->whereNull('deleted_at')->exists();
                if (!$simuler) {
                    $aServi ? DB::table('pistolets')->where('id', $x->id)->update(['pompe_id' => null, 'updated_at' => $now])
                            : DB::table('pistolets')->where('id', $x->id)->update(['deleted_at' => $now]);
                }
                $this->line("Pistolet #{$x->id} ({$x->nom}) " . ($aServi ? 'détaché (a des fiches)' : 'supprimé'));
            }

            // Pompes en trop : leurs caisses VIDES (aucun index, carte, bon, dépense ni montant) sont supprimées,
            // puis la pompe est supprimée si plus aucune caisse ne s'y rattache.
            foreach (DB::table('pompes')->whereNull('deleted_at')->whereNotIn('id', $pompesGardees)->get() as $x) {
                $restantes = 0;
                foreach (DB::table('caisses')->where('pompe_id', $x->id)->whereNull('deleted_at')->get() as $c) {
                    $vide = (float) $c->coffre == 0 && (float) $c->netVer == 0;
                    foreach (['compteurs', 'vente_tpes', 'bon_clients', 'depenses'] as $t) {
                        if ($vide && \Illuminate\Support\Facades\Schema::hasTable($t)
                            && DB::table($t)->where('caisse_id', $c->id)->when(\Illuminate\Support\Facades\Schema::hasColumn($t, 'deleted_at'), function ($q) { $q->whereNull('deleted_at'); })->exists()) {
                            $vide = false;
                        }
                    }
                    if ($vide) {
                        if (!$simuler) DB::table('caisses')->where('id', $c->id)->update(['deleted_at' => $now]);
                        $this->line("Caisse vide du {$c->date_caisse} sur la pompe {$x->numero} supprimée");
                    } else {
                        $restantes++;
                    }
                }
                if ($restantes) {
                    $this->warn("Pompe {$x->numero} (#{$x->id}) a des caisses avec des saisies : gardée. Lancez d'abord stylux:reinitialiser si ce sont des données d'essai.");
                } else {
                    if (!$simuler) DB::table('pompes')->where('id', $x->id)->update(['deleted_at' => $now]);
                    $this->line("Pompe {$x->numero} (#{$x->id}) supprimée");
                }
            }

            $simuler ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            return 1;
        }

        $this->info($simuler ? 'Simulation terminée.' : 'Station configurée : 2 pompes, 8 pistolets.');
        if (!$this->option('index-30-11')) $this->line('Index de départ : à saisir dans Admin > Pistolets (ou relancer avec --index-30-11).');
        $this->line('Gasoil 3 et Gasoil 4 : index non renseignés sur la fiche du 30/11, à saisir dans Admin > Pistolets.');
        return 0;
    }
}
