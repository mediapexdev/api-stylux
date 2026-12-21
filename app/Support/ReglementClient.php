<?php

namespace App\Support;

use App\Models\BonClient;
use App\Models\Client;
use App\Models\Encaissement;
use App\Models\Synthese;
use Carbon\Carbon;

/**
 * Imputation d'un règlement client sur ses bons non payés, du plus ancien au plus récent.
 * - un bon payé en partie est scindé en deux (partie payée + reste dû, même caisse) ;
 * - ce qui dépasse le dû devient une AVANCE (bon négatif hors caisse), déduite des prochains bons.
 * A appeler dans une transaction.
 */
class ReglementClient
{
    public static function imputer(Client $client, $date, $montant, $type)
    {
        $date = substr((string) $date, 0, 10);
        $synthese = Synthese::firstOrCreate(['date' => $date]);
        $bons = BonClient::where('client_id', $client->id)->where('etat', 0)->whereNull('encaissement_id')
            ->orderBy('created_at')->orderBy('id')->get();
        $du = round($bons->sum('montant'), 2);
        $reste = round((float) $montant, 2);
        $soldes = 0;
        $partiel = null;

        // les avances (bons négatifs) s'ajoutent d'abord au montant disponible
        foreach ($bons->filter(function ($b) { return (float) $b->montant < 0; }) as $bon) {
            $enc = Encaissement::create(['client_id' => $client->id, 'synthese_id' => $synthese->id, 'type' => $type]);
            $bon->encaissement_id = $enc->id;
            $bon->save();
            $reste = round($reste - (float) $bon->montant, 2);
        }
        foreach ($bons->filter(function ($b) { return (float) $b->montant > 0; }) as $bon) {
            if ($reste <= 0.001) break;
            $m = round((float) $bon->montant, 2);
            if ($m > $reste + 0.001) {
                $resteBon = round($m - $reste, 2);
                $nouveau = $bon->replicate(['encaissement_id']);
                $nouveau->montant = $resteBon;
                $nouveau->created_at = $bon->created_at;
                $nouveau->save();
                $bon->montant = $reste;
                $partiel = ['bon_id' => $bon->id, 'paye' => $reste, 'reste' => $resteBon];
                $m = $reste;
            }
            $enc = Encaissement::create(['client_id' => $client->id, 'synthese_id' => $synthese->id, 'type' => $type]);
            $bon->encaissement_id = $enc->id;
            $bon->save();
            $reste = round($reste - $m, 2);
            $soldes++;
        }

        $avance = 0;
        if ($reste > 0.001) {
            // trop-perçu : avance du client
            BonClient::create([
                'client_id' => $client->id, 'caisse_id' => null, 'montant' => -$reste, 'etat' => 0,
                'libelle' => 'Avance (règlement du ' . Carbon::parse($date)->format('d/m/Y') . ')',
                'created_at' => $date . ' 23:59:00', 'updated_at' => now(),
            ]);
            $avance = $reste;
        }
        return ['montant' => round((float) $montant, 2), 'bons_regles' => $soldes, 'bon_partiel' => $partiel,
            'avance' => $avance, 'reste_du' => round(max(0, $du - (float) $montant), 2)];
    }
}
