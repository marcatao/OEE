<?php

namespace App\Models\Manutencao;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Aviso de escalonamento da Manutenção (18/12/2026): SS sem atendimento (tipo `atendimento`) ou OS sem conclusão (tipo
 * `reparo`) além da meta da área, para o Gestor de Manutenção (nível `gestor`) e depois para o Diretor Industrial
 * (`diretor`). Regra única: App\Services\Manutencao\EscalonamentoManutencao. Nunca apagado; `resolvido_em` encerra.
 */
class EscalonamentoOs extends Model
{
    public const TIPOS = ['atendimento' => 'Atendimento', 'reparo' => 'Reparo'];

    public const NIVEIS = ['gestor' => 'Gestor de Manutenção', 'diretor' => 'Diretor Industrial'];

    /** Perfil que recebe cada nível. */
    public const PERFIL_DO_NIVEL = ['gestor' => 'gestor_manutencao', 'diretor' => 'diretor_industrial'];

    public $timestamps = false;

    protected $table = 'os_escalonamentos';

    protected $fillable = ['tipo', 'nivel', 'solicitacao_id', 'ordem_servico_id', 'area_executante_id', 'chave', 'contagem_desde',
        'limite_min', 'avisado_em', 'resolvido_em', 'motivo_resolvido'];

    protected function casts(): array
    {
        return ['contagem_desde' => 'datetime', 'avisado_em' => 'datetime', 'resolvido_em' => 'datetime', 'limite_min' => 'integer'];
    }

    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoServico::class, 'solicitacao_id')->withoutGlobalScopes();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class, 'ordem_servico_id')->withoutGlobalScopes();
    }

    public function areaExecutante(): BelongsTo
    {
        return $this->belongsTo(AreaExecutante::class, 'area_executante_id')->withoutGlobalScopes();
    }

    public function cientes(): HasMany
    {
        return $this->hasMany(EscalonamentoCiente::class, 'escalonamento_id');
    }
}
