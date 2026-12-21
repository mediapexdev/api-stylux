<?php

namespace App\Console\Commands;

use App\Models\BonClient;
use App\Models\Client;
use App\Support\ReglementClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mise à jour des clients crédit depuis le fichier "Mes Clients 2026" (état au 21/12/2026) :
 * - noms des clients alignés sur le fichier, doublons fusionnés, clients manquants créés ;
 * - solde de chaque client au 29/11/2026 au soir (veille du démarrage de l'appli) : bon "Report de solde"
 *   (négatif = avance du client) ;
 * - règlements du 30/11 au 21/12/2026 imputés sur les bons (mode "import").
 * Les prises (bons) du 30/11 et de décembre viennent des caisses saisies dans l'appli.
 */
class StyluxClientsImport extends Command
{
    protected $signature = 'stylux:clients-import {--simuler : Afficher ce qui serait fait sans rien modifier}';
    protected $description = "Clients crédit : noms, soldes au 29/11/2026 et règlements de décembre depuis le fichier Mes Clients 2026";

    const LIBELLE_REPORT = 'Report de solde au 29/11/2026 (fichier Mes Clients 2026)';

    // [nom dans l'appli après mise à jour, id existant (ou null = à créer), nom actuel attendu, solde 29/11, règlements]
    const CLIENTS = [
        ['Juge Ndary Diop', 1, 'Juge Ndary Diop', 131000, [['2026-12-08', 131000]]],
        ['SATRAV', null, null, 484.8, []],
        ['Papa Mamadou Ndiaye', null, null, 0.3, []],
        ['Saliou Badji Dieye Global', 4, 'Saliou Badji Dieye Global', 49850, []],
        ['Agro-Pharm / Cartes TPE', null, null, -200000, []],
        ['Oumar Faye', 6, 'Oumar Faye', 20396, []],
        ['BENS Groupe', 31, 'BENS Groupe', 650682, [['2026-12-03', 1500000], ['2026-12-05', 1000000], ['2026-12-15', 500000], ['2026-12-19', 700000]]],
        ['Bouna Diop', 8, 'Bouna Diop', 8450, []],
        ['Nafi Gueye Ba', null, null, 3000, [['2026-12-17', 3000]]],
        ['Yoro Diop & Amina Niang', 11, 'Yoro Diop', 980300, []],
        ['Agro-Pharm / Stylux Oil', 12, 'Agro-Pharm', 178492, [['2026-11-30', 178500], ['2026-12-11', 400650], ['2026-12-18', 289500]]],
        ['Aïcha Racky Bop', 13, 'Aïcha Racky Bop', 40000, []],
        ['Mme Cisse BASN', 14, 'Mme Cisse BASN', 0, []],
        ['Fama / BASN', 15, 'Fama / BASN', 0, []],
        ['Mme Koto', null, null, 800, []],
        ['EMF', 32, 'EMF', 255363, [['2026-12-04', 1996000], ['2026-12-08', 996000], ['2026-12-15', 3196000], ['2026-12-19', 1496000]]],
        ['ABT', 18, 'ABT', 0, [['2026-12-15', 226500], ['2026-12-16', 377500]]],
        ['LSB', 19, 'LSB', 2732223, [['2026-12-01', 1491190], ['2026-12-07', 1241033], ['2026-12-12', 1405244], ['2026-12-16', 1559046]]],
        ['Cesar', null, null, 0, []],
        ['Falilou Auchan', 33, 'Auchan', 5000, [['2026-12-04', 10000], ['2026-12-09', 20000], ['2026-12-11', 170505], ['2026-12-14', 75500], ['2026-12-15', 1102212], ['2026-12-16', 709833], ['2026-12-17', 1013122], ['2026-12-21', 5000]]],
        ['Khady Ka Diallo', 22, 'Khady Ka Diallo', 45000, [['2026-12-02', 45000]]],
        ['Becaye Sene', 23, 'Becaye Sene', 168510, [['2026-12-02', 168510]]],
        ['Ndeye Arame Mamie Diop / Bescaye', 24, 'Ndeye Arame Mamie Diop', 1653165, [['2026-12-09', 45000], ['2026-12-10', 105000]]],
        ['Lamine Seck / Leyti Ndiaye', 25, 'Lamine Seck / Leyti Ndiaye', 400, []],
        ['Ficra-Com', 26, 'Ficra-Com', 1, [['2026-12-09', 300000]]],
        ['Pape Mbaye -Bodian- Madjiguene Mbaye', 27, 'Pape Mbaye -Bodian- Madjiguene Mbaye', 49077, [['2026-12-06', 37125]]],
        ['Diop / CB Thiaroye', null, null, 0, []],
        ['Aminata Mbaye VESN', null, null, 0, []],
        ['Mbaye Gningue & Bamba Gaye', 30, 'Mbaye Gningue & Bamba Gaye', 0, []],
    ];

    // doublons à fusionner : [id à supprimer, id gardé]
    const FUSIONS = [[34, 27], [10, 11]]; // Madjiguene -> Pape Mbaye..., Amina Niang -> Yoro Diop & Amina Niang

    private static function norm($s)
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ï' => 'i', 'î' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
        return preg_replace('/[^a-z0-9]/', '', $s);
    }

    public function handle()
    {
        $simuler = (bool) $this->option('simuler');
        if ($simuler) $this->warn('SIMULATION : rien ne sera modifié.');
        if (BonClient::where('libelle', self::LIBELLE_REPORT)->exists()) {
            $this->error('Import déjà fait (des bons "Report de solde au 29/11/2026" existent). Rien n\'a été modifié.');
            return 1;
        }

        DB::beginTransaction();
        try {
            // 1. Fusion des doublons
            foreach (self::FUSIONS as [$ancien, $garde]) {
                $a = Client::find($ancien);
                $g = Client::find($garde);
                if (!$a || !$g) { $this->warn("Fusion $ancien -> $garde ignorée (client introuvable)"); continue; }
                $nb = BonClient::where('client_id', $a->id)->count();
                BonClient::where('client_id', $a->id)->update(['client_id' => $g->id]);
                DB::table('encaissements')->where('client_id', $a->id)->update(['client_id' => $g->id]);
                $a->delete();
                $this->line("Fusion : « {$a->nom} » ($nb bon(s)) rattaché à « {$g->nom} »");
            }

            // 2. Clients, reports de solde, règlements
            $totalReport = 0;
            foreach (self::CLIENTS as [$nom, $id, $attendu, $solde, $reglements]) {
                $client = $id ? Client::find($id) : Client::all()->first(function ($c) use ($nom) { return self::norm($c->nom) === self::norm($nom); });
                if ($id && (!$client || (self::norm($client->nom) !== self::norm($attendu) && self::norm($client->nom) !== self::norm($nom)))) {
                    $this->error("Client #$id introuvable ou nom inattendu (" . optional($client)->nom . " au lieu de $attendu) : $nom ignoré");
                    continue;
                }
                if (!$client) {
                    $client = Client::create(['nom' => $nom, 'telephone' => '-', 'email' => '-', 'adresse' => '-']);
                    $this->line("Créé : $nom");
                } elseif ($client->nom !== $nom) {
                    $this->line("Renommé : « {$client->nom} » -> « $nom »");
                    $client->nom = $nom;
                    $client->save();
                }
                if (abs($solde) >= 0.5) {
                    BonClient::create([
                        'client_id' => $client->id, 'caisse_id' => null, 'montant' => round($solde), 'etat' => 0,
                        'libelle' => self::LIBELLE_REPORT, 'created_at' => '2026-11-29 23:59:00', 'updated_at' => now(),
                    ]);
                    $totalReport += round($solde);
                    $this->line(sprintf('   report au 29/11 : %s F', number_format(round($solde), 0, ',', ' ')));
                }
                foreach ($reglements as [$date, $montant]) {
                    $r = ReglementClient::imputer($client, $date, $montant, 'import');
                    $this->line(sprintf('   règlement du %s : %s F%s', $date, number_format($montant, 0, ',', ' '),
                        $r['avance'] ? ' (dont avance ' . number_format($r['avance'], 0, ',', ' ') . ' F, bons de décembre pas encore saisis)' : ''));
                }
                $du = BonClient::where('client_id', $client->id)->where('etat', 0)->whereNull('encaissement_id')->sum('montant');
                $this->line(sprintf('   => solde dans l\'appli : %s F', number_format($du, 0, ',', ' ')));
            }
            $this->info('Total des reports au 29/11/2026 : ' . number_format($totalReport, 0, ',', ' ') . ' F');
            $simuler ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            return 1;
        }
        $this->info($simuler ? 'Simulation terminée.' : 'Clients mis à jour.');
        $this->line("Les soldes rejoindront ceux du fichier quand toutes les caisses de décembre seront saisies.");
        return 0;
    }
}
