<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Compteur extends Model
{
    use HasFactory,SoftDeletes;
    protected $guarded=[];


    // Les ventes se calculent sur les index MECANIQUES.
    // Repli sur l'electronique uniquement si l'index mecanique de fermeture n'a pas ete saisi.
    public function utiliseMeca()
    {
        return $this->indexFerM !== null && $this->indexFerM !== '' && (float) $this->indexFerM > 0;
    }

    public function estFerme()
    {
        return $this->utiliseMeca() || ($this->indexFerE !== null && $this->indexFerE !== '');
    }

    public function ouverture()
    {
        return (float) ($this->utiliseMeca() ? $this->indexOuvM : $this->indexOuvE);
    }

    public function fermeture()
    {
        return (float) ($this->utiliseMeca() ? $this->indexFerM : $this->indexFerE);
    }

    /** Litres vendus (0 tant que la caisse n'est pas fermee) */
    public function litres()
    {
        return $this->estFerme() ? $this->fermeture() - $this->ouverture() : 0;
    }

    public function pistolet()
    {
        return  $this->belongsTo(Pistolet::class);
    }

}
