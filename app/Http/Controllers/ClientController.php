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
     * sur la même caisse : les totaux des caisses ne changent pas.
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
        $bons = BonClient::where('client_id', $client->id)->where('etat', 0)->whereNull('encaissement_id')
            ->orderBy('created_at')->orderBy('id')->get();
        $du = round($bons->sum('montant'), 2);
        $montant = round((float) $d['montant'], 2);
        if ($montant > $du + 0.001) {
            return response()->json(['message' => 'Le montant (' . number_format($montant, 0, ',', ' ') . ' F) dépasse ce que doit le client (' . number_format($du, 0, ',', ' ') . ' F).'], 422);
        }

        $reste = $montant;
        $soldes = 0;
        $partiel = null;
        \Illuminate\Support\Facades\DB::transaction(function () use ($bons, $client, $synthese, $d, &$reste, &$soldes, &$partiel) {
            foreach ($bons as $bon) {
                if ($reste <= 0.001) break;
                $m = round((float) $bon->montant, 2);
                if ($m > $reste + 0.001) {
                    // bon payé en partie : on le scinde, le reste dû devient un nouveau bon
                    $resteBon = round($m - $reste, 2);
                    $nouveau = $bon->replicate(['encaissement_id']);
                    $nouveau->montant = $resteBon;
                    $nouveau->created_at = $bon->created_at;
                    $nouveau->save();
                    $bon->montant = $reste;
                    $partiel = ['bon_id' => $bon->id, 'paye' => $reste, 'reste' => $resteBon];
                    $m = $reste;
                }
                $enc = Encaissement::create(['client_id' => $client->id, 'synthese_id' => $synthese->id, 'type' => $d['type']]);
                $bon->encaissement_id = $enc->id;
                $bon->save();
                $reste = round($reste - $m, 2);
                $soldes++;
            }
        });

        return [
            'montant' => $montant,
            'bons_regles' => $soldes,
            'bon_partiel' => $partiel,
            'reste_du' => round($du - $montant, 2),
        ];
    }
}
