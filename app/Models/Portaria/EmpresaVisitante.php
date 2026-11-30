<?php

namespace App\Models\Portaria;

use Illuminate\Database\Eloquent\Model;

/** Empresa dos visitantes (chave = NOME; o ID continua sendo o número usado nas visitas). Mesma tabela e campos do sistema antigo da Intranet (PORT002). */
class EmpresaVisitante extends Model
{
    public $timestamps = false;

    protected $table = 'PORT002';

    protected $primaryKey = 'ID';

    protected $guarded = [];
}
