<?php

namespace App\Models\Teams;

use Illuminate\Database\Eloquent\Model;

/** Último estado de uma falta (ZB5) já visto pelo gatilho "Falta de produto atendida ou alterada" do Teams. */
class EstadoFaltaTeams extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'teams_faltas_estado';

    protected $primaryKey = 'falta_id';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['zb5_qtdsol' => 'float', 'zb5_qtdate' => 'float', 'excluida' => 'boolean', 'visto_em' => 'datetime'];
    }
}
