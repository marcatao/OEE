<?php

namespace App\Models\Entra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma execução da sincronização com o Entra ID (agendada ou pedida na tela). */
class ExecucaoSincronizacaoEntra extends Model
{
    protected $table = 'entra_sincronizacoes';

    public $timestamps = false;

    protected $guarded = [];

    public const ORIGENS = ['agendada' => 'Agendada', 'manual' => 'Pedida na tela'];

    public const SITUACOES = ['executando' => 'Executando', 'sucesso' => 'Concluída', 'erro' => 'Erro'];

    protected function casts(): array
    {
        return ['iniciado_em' => 'datetime', 'terminado_em' => 'datetime', 'resumo' => 'array'];
    }

    public function solicitadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitado_por_id');
    }
}
