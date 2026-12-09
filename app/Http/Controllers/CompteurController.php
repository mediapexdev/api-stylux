<?php

namespace App\Http\Controllers;

use App\Models\Compteur;
use Illuminate\Http\Request;

class CompteurController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return Compreur::all();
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
        $donnees = self::nettoyer($request->all());
        $prix = $this->prixPeriode($donnees['caisse_id'] ?? null, $donnees['pistolet_id'] ?? null);
        if ($prix !== null) $donnees['prix'] = $prix;
        return Compteur::create($donnees);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Compteur  $compteur
     * @return \Illuminate\Http\Response
     */
    public function show(Compteur $compteur)
    {
       return $compteur;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Compteur  $compteur
     * @return \Illuminate\Http\Response
     */
    public function edit(Compteur $compteur)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Compteur  $compteur
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Compteur $compteur)
    {
         $donnees = self::nettoyer($request->except(['id', 'created_at', 'updated_at', 'deleted_at', 'pistolet']));
         $caisse = \App\Models\Caisse::find($compteur->caisse_id);
         if ($caisse && $caisse->approuve) {
             unset($donnees['prix']); // caisse approuvee : prix fige
         } else {
             $prix = $this->prixPeriode($compteur->caisse_id, $compteur->pistolet_id);
             if ($prix !== null) $donnees['prix'] = $prix;
         }
         $compteur->update($donnees);
         return 1;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Compteur  $compteur
     * @return \Illuminate\Http\Response
     */
    public function destroy(Compteur $compteur)
    {
        $compteur->delete();
        return 1;
    }

    // Prix en vigueur a la date de la caisse (null si pas d'historique)
    private function prixPeriode($caisseId, $pistoletId)
    {
        $caisse = $caisseId ? \App\Models\Caisse::find($caisseId) : null;
        $pistolet = $pistoletId ? \App\Models\Pistolet::find($pistoletId) : null;
        if (!$caisse || !$pistolet) return null;
        return \App\Models\PrixCarburant::prixAu($pistolet->carburant, $caisse->date_caisse);
    }

    // Index non relevé envoyé vide : NULL (la base en mode strict refuse '' dans une colonne numérique)
    private static function nettoyer(array $d)
    {
        foreach (['indexOuvE', 'indexOuvM', 'indexFerE', 'indexFerM', 'prix'] as $k) {
            if (array_key_exists($k, $d) && ($d[$k] === '' || $d[$k] === 'null')) $d[$k] = null;
        }
        return $d;
    }
}
