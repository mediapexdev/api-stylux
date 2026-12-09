<?php

namespace App\Http\Controllers;

use App\Models\PrixCarburant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PrixCarburantController extends Controller
{
    public function index()
    {
        $aujourdhui = now()->toDateString();
        $lignes = PrixCarburant::with('user:id,name')->orderBy('carburant')->orderByDesc('date_effet')->orderByDesc('id')->get();
        $courant = [];
        foreach ($lignes as $p) {
            $d = substr((string) $p->date_effet, 0, 10);
            if ($d <= $aujourdhui && !isset($courant[$p->carburant])) $courant[$p->carburant] = $p->id;
        }
        return $lignes->map(function ($p) use ($aujourdhui, $courant) {
            $p->date_effet = substr((string) $p->date_effet, 0, 10);
            $p->en_vigueur = ($courant[$p->carburant] ?? null) === $p->id;
            $p->a_venir = $p->date_effet > $aujourdhui;
            return $p;
        });
    }

    private function valider(Request $request)
    {
        return $request->validate([
            'carburant' => 'required|in:super,gasoil',
            'prix' => 'required|numeric|min:1',
            'date_effet' => 'required|date',
            'note' => 'nullable|string|max:255',
        ]);
    }

    public function store(Request $request)
    {
        $v = $this->valider($request);
        [$ligne, $res] = PrixCarburant::enregistrer($v['carburant'], $v['prix'], $v['date_effet'], optional(Auth::user())->id, $v['note'] ?? null);
        return ['prix' => $ligne] + $res;
    }

    public function update(Request $request, PrixCarburant $prixCarburant)
    {
        $v = $this->valider($request);
        $ancien = $prixCarburant->replicate();
        $prixCarburant->update([
            'carburant' => PrixCarburant::norm($v['carburant']), 'prix' => $v['prix'],
            'date_effet' => $v['date_effet'], 'note' => $v['note'] ?? null, 'user_id' => optional(Auth::user())->id,
        ]);
        $depuis = min(substr($ancien->date_effet, 0, 10), substr($v['date_effet'], 0, 10));
        if (PrixCarburant::norm($ancien->carburant) !== PrixCarburant::norm($v['carburant'])) {
            PrixCarburant::appliquer($ancien->carburant, $ancien->date_effet);
        }
        return ['prix' => $prixCarburant] + PrixCarburant::appliquer($v['carburant'], $depuis);
    }

    public function destroy(PrixCarburant $prixCarburant)
    {
        if (PrixCarburant::where('carburant', $prixCarburant->carburant)->count() <= 1) {
            return response()->json(['message' => 'Impossible de supprimer le seul prix de ce carburant.'], 422);
        }
        $carburant = $prixCarburant->carburant;
        $date = $prixCarburant->date_effet;
        $prixCarburant->delete();
        return PrixCarburant::appliquer($carburant, $date);
    }
}
