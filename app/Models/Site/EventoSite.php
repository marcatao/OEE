<?php

namespace App\Models\Site;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico do atendimento de um contato ou currículo do site (nota, situação, responsável, resposta, aviso). */
class EventoSite extends Model
{
    public const CONTATO = 'contato';

    public const CURRICULO = 'curriculo';

    public const TIPOS = ['nota' => 'Anotação', 'situacao' => 'Situação', 'responsavel' => 'Responsável',
        'resposta' => 'Resposta enviada', 'aviso' => 'Aviso por e-mail'];

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $table = 'site_eventos';

    protected $fillable = ['registro', 'registro_id', 'tipo', 'texto', 'usuario_id'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
