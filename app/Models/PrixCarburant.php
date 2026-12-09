<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PrixCarburant extends Model
{
    protected $table = 'prix_carburants';
    protected $guarded = [];
    protected $casts = ['prix' => 'float'];
    protected static $cache = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function norm($carburant)
    {
        return strtolower(trim((string) $carburant));
    }

    /** Prix en vigueur a une date (null si aucun prix enregistre). */
    public static function prixAu($carburant, $date)
    {
        $date = substr((string) $date, 0, 10);
        $cle = self::norm($carburant) . '|' . $date;
        if (!array_key_exists($cle, self::$cache)) {
            $r = self::where('carburant', self::norm($carburant))->where('date_effet', '<=', $date)
                ->orderByDesc('date_effet')->orderByDesc('id')->first();
            self::$cache[$cle] = $r ? (float) $r->prix : null;
        }
        return self::$cache[$cle];
    }

    /**
     * Applique l'historique aux caisses NON approuvees a partir d'une date
     * et aligne le prix actuel des pistolets. Les caisses approuvees ne bougent pas.
     */
    public static function appliquer($carburant, $depuis)
    {
        self::$cache = [];
        $carburant = self::norm($carburant);
        $lignes = DB::table('compteurs')
            ->join('caisses', 'caisses.id', '=', 'compteurs.caisse_id')
            ->join('pistolets', 'pistolets.id', '=', 'compteurs.pistolet_id')
            ->whereNull('compteurs.deleted_at')->whereNull('caisses.deleted_at')
            ->where('caisses.date_caisse', '>=', substr((string) $depuis, 0, 10))
            ->whereRaw('LOWER(TRIM(pistolets.carburant)) = ?', [$carburant])
            ->select('compteurs.id', 'compteurs.prix', 'caisses.date_caisse', 'caisses.approuve')
            ->get();

        $maj = 0;
        $approuvees = [];
        foreach ($lignes as $l) {
            $prix = self::prixAu($carburant, $l->date_caisse);
            if ($prix === null || abs((float) $l->prix - $prix) < 0.00001) continue;
            if ($l->approuve) { $approuvees[$l->date_caisse] = true; continue; }
            DB::table('compteurs')->where('id', $l->id)->update(['prix' => $prix, 'updated_at' => now()]);
            $maj++;
        }

        $actuel = self::prixAu($carburant, now()->toDateString());
        if ($actuel !== null) {
            DB::table('pistolets')->whereRaw('LOWER(TRIM(carburant)) = ?', [$carburant])->update(['prix' => $actuel]);
        }

        ksort($approuvees);
        return ['compteurs_mis_a_jour' => $maj, 'caisses_approuvees_non_modifiees' => array_keys($approuvees)];
    }

    /** Enregistre (ou corrige) un prix a une date d'effet puis l'applique. */
    public static function enregistrer($carburant, $prix, $dateEffet, $userId = null, $note = null)
    {
        $ligne = self::updateOrCreate(
            ['carburant' => self::norm($carburant), 'date_effet' => substr((string) $dateEffet, 0, 10)],
            ['prix' => $prix, 'user_id' => $userId, 'note' => $note]
        );
        return [$ligne, self::appliquer($carburant, $dateEffet)];
    }
}
