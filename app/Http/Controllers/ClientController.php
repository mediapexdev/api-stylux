<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Client;
use App\Models\Synthese;
use App\Models\BonClient;
use App\Models\Encaissement;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return Client::paginate(26);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        return Client::create($request->all());
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function show(Client $client)
    {
        $client = $client->load('encaissements', 'bonClients');
        return $client;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function edit(Client $client)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Client $client)
    {
        $client->update($request->all());
        return 1;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Client  $client
     * @return \Illuminate\Http\Response
     */
    public function destroy(Client $client)
    {
        $client->delete();
        return 1;
    }

    public function non_encaisse()
    {
        $data = [];
        $clients = Client::whereHas('bonClients')
            ->get();
        foreach ($clients as $client) {
            $nbon = 0;
            $montbon = 0;
            if ($client->bonClients) {
                foreach ($client->bonClients as $key => $bon) {
                    if ($bon->encaissement_id == null) {

                        $nbon += 1;
                        $montbon += $bon->montant;
                    }
                }
            }
            $client->bon_clients_count = $nbon;
            $client->bon_clients_sum_montant = $montbon;
            if ($client->bon_clients_count > 0) {
                $data[] = $client;
            }
        }

        return $data;
    }
    /**
     * return list clients where Bonclient encaissement_id not null
     * based by date comming in request query
     */
    public function encaisse(Request $request)
    {
        $data = [];
        $mois = $request->query('mois');
        $jour = $request->query('jour');
        $annee = $request->query('annee');
        $date = Carbon::createFromDate($annee, $mois, $jour);
        $synthese = Synthese::whereDate('date', '=', $date)->first();
        $clients = Client::whereHas('encaissements', function ($q) use ($synthese) {
            $q->where('synthese_id', $synthese->id);
        })->get();


        foreach ($clients as $client) {
            $nbon = 0;
            $montbon = 0;
            if ($client->bonClients) {
                foreach ($client->bonClients as $bon) {
                    if ($bon->encaissement) {
                        if ($bon->encaissement->synthese_id == $synthese->id) {
                            $nbon += 1;
                            $montbon += $bon->montant;
                        }
                    }
                }
            }
            $client->bonclients_count = $nbon;
            $client->bonclients_montant = $montbon;
        }
        //$clients->bon_clients = null;
        return $clients;
    }
    /**
     * CLIENT BONS 
     */
    public function bonclients(Request $request, $id)
    {
        return BonClient::where('client_id', $id)
            ->where('etat', 0)
            ->where('encaissement_id', null)
            /* ->whereYear('created_at', Carbon::now()->year)
            ->whereMonth('created_at', $request->query('mois'))
            ->whereDay('created_at', $request->query('jour')) */
            ->get();
    }
    /**
     * CLIENT ENCAISSEMENT 
     */
    public function encaissements(Request $request, $id)
    {
        $mois = $request->query('mois');
        $jour = $request->query('jour');
        $annee = $request->query('annee');
        $date = Carbon::createFromDate($annee, $mois, $jour);
        $synthese = Synthese::whereDate('date', '=', $date)->first();
        //return $synthese;
        return Encaissement::where('client_id', $id)
            ->where('synthese_id', $synthese->id)
            ->with('bon')
            ->get();

        /*  BonClient::where('client_id', $id)
            ->where('etat', 0)
            ->where('encaissement_id', "<>", null)
            ->whereYear('created_at', $request->query('annee'))
            ->whereMonth('created_at', $request->query('mois'))
            ->whereDay('created_at', $request->query('jour'))
            ->get(); */
    }

    /**
     * Règlement d'un client pour un montant libre (acompte ou paiement global) :
     * imputé sur ses bons non payés, du plus ancien au plus récent.
     * Si le montant s'arrête au milieu d'un bon, le bon est scindé en deux (partie payée + reste dû),
     * sur la même caisse : les totaux des caisses ne changent pas. Un trop-perçu devient une avance.
     * Réservé au chef de piste, au gérant et à l'admin.
     */
    public function reglement(Request $request, $id)
    {
        if (!in_array((int) optional($request->user())->role_id, [2, 3, 4], true)) {
            abort(403, "Réservé au chef de piste, au gérant et à l'admin.");
        }
        $d = $request->validate([
            'date' => 'required|date',
            'montant' => 'required|numeric|min:1',
            'type' => 'required|in:espece,cheque,tpe,virement',
        ]);
        $client = Client::findOrFail($id);
        $synthese = Synthese::firstOrCreate(['date' => substr($d['date'], 0, 10)]);
        if ((int) $synthese->etat === 1) {
            return response()->json(['message' => 'La synthèse de cette journée est déjà approuvée : choisissez une autre date ou demandez une modification.'], 422);
        }
        $res = null;
        \Illuminate\Support\Facades\DB::transaction(function () use ($client, $d, &$res) {
            $res = \App\Support\ReglementClient::imputer($client, $d['date'], $d['montant'], $d['type']);
        });
        return $res;
    }

    /**
     * Vue des encours : pour chaque client, ce qui reste dû (bons non encaissés, avances déduites),
     * ancienneté des bons, prises et règlements du mois, dernier règlement.
     * Date d'un bon = date de sa caisse (ou date de création pour un bon hors caisse : report, avance).
     */
    public function encours(Request $request)
    {
        $au = Carbon::parse($request->query('au', Carbon::now()->toDateString()))->toDateString();
        $debutMois = Carbon::parse($au)->startOfMonth()->toDateString();

        $bons = \Illuminate\Support\Facades\DB::table('bon_clients as b')
            ->leftJoin('caisses as c', 'c.id', '=', 'b.caisse_id')
            ->leftJoin('encaissements as e', 'e.id', '=', 'b.encaissement_id')
            ->leftJoin('syntheses as s', 's.id', '=', 'e.synthese_id')
            ->whereNull('b.deleted_at')->whereNotNull('b.client_id')->where('b.etat', 0)
            ->select('b.client_id', 'b.montant', 'b.encaissement_id', 'b.libelle',
                \Illuminate\Support\Facades\DB::raw('COALESCE(c.date_caisse, DATE(b.created_at)) as jour'),
                's.date as date_reglement')
            ->get();

        $parClient = $bons->groupBy('client_id');
        $clients = Client::orderBy('nom')->get();
        $ref = Carbon::parse($au);
        $lignes = $clients->map(function ($cl) use ($parClient, $debutMois, $au, $ref) {
            $l = $parClient->get($cl->id, collect());
            $nonPayes = $l->whereNull('encaissement_id');
            $positifs = $nonPayes->filter(function ($b) { return (float) $b->montant > 0; });
            $tranche = function ($min, $max) use ($positifs, $ref) {
                return round($positifs->filter(function ($b) use ($min, $max, $ref) {
                    $age = Carbon::parse($b->jour)->diffInDays($ref, false);
                    return $age >= $min && ($max === null || $age <= $max);
                })->sum('montant'), 2);
            };
            $plusAncien = $positifs->min('jour');
            $regles = $l->whereNotNull('encaissement_id')->whereNotNull('date_reglement');
            return [
                'id' => $cl->id,
                'nom' => $cl->nom,
                'telephone' => $cl->telephone,
                'encours' => round($nonPayes->sum('montant'), 2),
                'avance' => round(-$nonPayes->filter(function ($b) { return (float) $b->montant < 0; })->sum('montant'), 2),
                'nb_bons' => $positifs->count(),
                'plus_ancien' => $plusAncien,
                'age_jours' => $plusAncien ? Carbon::parse($plusAncien)->diffInDays($ref, false) : null,
                't0_30' => $tranche(-100000, 30),
                't31_60' => $tranche(31, 60),
                't61' => $tranche(61, null),
                'prises_mois' => round($l->filter(function ($b) use ($debutMois, $au) {
                    return (float) $b->montant > 0 && !$b->libelle && $b->jour >= $debutMois && $b->jour <= $au;
                })->sum('montant'), 2),
                // règlements = bons encaissés dans le mois (avances utilisées déduites) + avances créées dans le mois
                'reglements_mois' => round($regles->filter(function ($b) use ($debutMois, $au) {
                    return $b->date_reglement >= $debutMois && $b->date_reglement <= $au;
                })->sum('montant') - $l->filter(function ($b) use ($debutMois, $au) {
                    return (float) $b->montant < 0 && strpos((string) $b->libelle, 'Avance') === 0 && $b->jour >= $debutMois && $b->jour <= $au;
                })->sum('montant'), 2),
                'dernier_reglement' => $regles->max('date_reglement'),
            ];
        })->values();

        return ['au' => $au, 'debut_mois' => $debutMois, 'clients' => $lignes];
    }
}
