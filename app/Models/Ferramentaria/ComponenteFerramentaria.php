<?php

namespace App\Models\Ferramentaria;

use App\Models\Concerns\Auditavel;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Componente de uma SS/OS da Ferramentaria (o card do Kanban; regra única em
 * App\Services\Ferramentaria\ComponentesFerramentaria): nasce na 1ª aprovação (componente do cadastro, imagem,
 * quantidade, prioridade 1–50 única entre os "em uso"), ganha as etapas na 2ª e, com a OS, o vínculo com o componente
 * da OS (`ordem_componente_id`, para as horas e a regra de concluir a OS). Status = etapas concluídas ÷ marcadas.
 */
class ComponenteFerramentaria extends Model
{
    use Auditavel;

    public const ESTADOS = ['andamento' => 'Andamento', 'parado' => 'Parado'];

    public const PRIORIDADE_MAX = 50;

    protected $table = 'ferr_componentes';

    protected $fillable = ['solicitacao_id', 'ordem_servico_id', 'ordem_componente_id', 'componente_id', 'quantidade', 'prioridade',
        'imagem_caminho', 'imagem_nome', 'imagem_mime', 'estado', 'etapa_atual_id', 'concluido_em'];

    protected $attributes = ['estado' => 'andamento'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'prioridade' => 'integer', 'concluido_em' => 'datetime', 'excluido_em' => 'datetime'];
    }

    public function scopeValidos(Builder $q): Builder
    {
        return $q->whereNull('ferr_componentes.excluido_em');
    }

    /**
     * "Em uso" (a prioridade está ocupada): da SS ainda em aprovação (pendente) ou da OS em aberto. OS finalizada,
     * cancelada ou SS rejeitada/cancelada = a posição fica livre (ninguém sobe sozinho).
     */
    public function scopeEmUso(Builder $q): Builder
    {
        return $q->validos()->where(fn ($w) => $w
            ->where(fn ($s) => $s->whereNull('ferr_componentes.ordem_servico_id')
                ->whereHas('solicitacao', fn ($ss) => $ss->withoutGlobalScopes()->where('status', 'pendente')))
            ->orWhereHas('ordemServico', fn ($os) => $os->withoutGlobalScopes()->whereIn('status', OrdemServico::STATUS_ABERTOS)));
    }

    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoServico::class, 'solicitacao_id')->withoutGlobalScopes();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class, 'ordem_servico_id')->withoutGlobalScopes();
    }

    public function componenteOs(): BelongsTo
    {
        return $this->belongsTo(ComponenteOs::class, 'ordem_componente_id');
    }

    public function componente(): BelongsTo
    {
        return $this->belongsTo(ComponenteManutencao::class, 'componente_id')->withoutGlobalScopes();
    }

    public function etapaAtual(): BelongsTo
    {
        return $this->belongsTo(EtapaFerramentaria::class, 'etapa_atual_id')->withoutGlobalScopes();
    }

    /** Etapas marcadas, na ordem do roteiro. */
    public function etapas(): HasMany
    {
        return $this->hasMany(ComponenteEtapa::class, 'ferr_componente_id')->orderBy('ordem')->orderBy('id');
    }

    /** Apontamentos de horas do componente (pelo componente da OS). */
    public function apontamentos(): HasMany
    {
        return $this->hasMany(ApontamentoHoras::class, 'ordem_componente_id', 'ordem_componente_id');
    }

    public function nome(): string
    {
        return (string) ($this->componente?->descricao ?? 'Componente');
    }

    public function rotuloEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    public function parado(): bool
    {
        return $this->estado === 'parado';
    }

    /** Etapas marcadas (Y). */
    public function totalEtapas(): int
    {
        return $this->etapas->count();
    }

    /** Etapas concluídas pelo "Concluir etapa" (X). */
    public function etapasConcluidas(): int
    {
        return $this->etapas->whereNotNull('concluida_em')->count();
    }

    public function percentual(): int
    {
        $total = $this->totalEtapas();

        return $total > 0 ? (int) floor($this->etapasConcluidas() * 100 / $total) : 0;
    }

    /** "FRESA/TORNO -> RETÍFICA -> FIO". */
    public function roteiro(): string
    {
        return $this->etapas->map(fn ($e) => $e->etapa?->nome)->filter()->join(' -> ');
    }
}
