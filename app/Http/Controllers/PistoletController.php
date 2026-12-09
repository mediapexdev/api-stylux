<?php

namespace App\Http\Controllers;

use App\Models\Pistolet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
    
class PistoletController extends Controller
{
    
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    
    public function index()
    {
        
       return Pistolet::all();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
      
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
    
        //$request["nom"] = "Pist";
        return Pistolet::create($request->all());
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Pistolet $pistolet)
    {
       return $pistolet;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request , Pistolet $pistolet)
    {
      $ancienPrix = $pistolet->prix;
      $pistolet->update($request->all());
      $this->historiserPrix($pistolet, $ancienPrix);
      return 1;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Pistolet $pistolet)
    {
        $pistolet->delete();
        return 1;  
    }

    // Changement de prix depuis l'ecran Pistolets : enregistre comme nouveau prix a partir d'aujourd'hui
    private function historiserPrix(\App\Models\Pistolet $pistolet, $ancienPrix)
    {
        if ($pistolet->prix === null || abs((float) $pistolet->prix - (float) $ancienPrix) < 0.00001) return;
        $aujourdhui = now()->toDateString();
        if (\App\Models\PrixCarburant::prixAu($pistolet->carburant, $aujourdhui) !== null
            && abs(\App\Models\PrixCarburant::prixAu($pistolet->carburant, $aujourdhui) - (float) $pistolet->prix) < 0.00001) return;
        \App\Models\PrixCarburant::enregistrer($pistolet->carburant, $pistolet->prix, $aujourdhui, optional(auth()->user())->id, 'Modifie depuis Pistolets');
    }
}
