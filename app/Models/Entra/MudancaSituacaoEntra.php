<?php

namespace App\Models\Entra;

use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Usuário ou grupo ativado/desativado pela sincronização com o Entra ID (nos dois sentidos). Nunca apagada. */
class MudancaSituacaoEntra extends Model
{
    protected $table = 'entra_sincronizacao_mudancas';

    public $timestamps = false;

    protected $guarded = [];

    public const ACOES = [
        'ativado' => 'Ativado no portal',
        'desativado' => 'Desativado no portal',
        'ativado_no_entra' => 'Habilitado no Entra ID',
        'desativado_no_entra' => 'Desabilitado no Entra ID',
        'erro_no_entra' => 'Não refletiu no Entra ID',
    ];

    public const SENTIDOS = ['entra_portal' => 'Entra ID → portal', 'portal_entra' => 'Portal → Entra ID'];

    protected function casts(): array
    {
        return ['data_hora' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function feitoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'feito_por_id');
    }

    public static function registrar(array $dados): self
    {
        return static::create($dados + ['data_hora' => now(), 'sincronizacao_id' => SincronizacaoAtual::$id]);
    }
}
