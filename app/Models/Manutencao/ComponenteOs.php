<?php

namespace App\Models\Manutencao;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use App\Services\Manutencao\HorasManutencao;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Componente incluído numa OS (box "Componentes" da tela da OS, só no portal; regra única em
 * App\Services\Manutencao\ComponentesOrdemServico): prioridade, prazo limite, % de andamento (100% = concluído) e
 * situação. Os apontamentos de horas do componente são da OS (os_apontamentos_horas.ordem_componente_id) e somam no
 * total dela. "Excluir" só marca excluido_em/por (some da OS).
 */
class ComponenteOs extends Model
{
    use Auditavel;

    public const PRIORIDADES = ['alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];

    public const SITUACOES = ['andamento' => 'Em andamento', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado'];

    protected $table = 'os_ordem_componentes';

    protected $fillable = ['ordem_servico_id', 'componente_id', 'prioridade', 'prazo', 'percentual', 'situacao', 'observacao'];

    protected $attributes = ['prioridade' => 'media', 'percentual' => 0, 'situacao' => 'andamento'];

    protected function casts(): array
    {
        return ['prazo' => 'date:Y-m-d', 'percentual' => 'integer', 'concluido_em' => 'datetime', 'excluido_em' => 'datetime'];
    }

    /** Os que não foram excluídos. */
    public function scopeValidos(Builder $q): Builder
    {
        return $q->whereNull('os_ordem_componentes.excluido_em');
    }

    /** Em andamento com o prazo vencido (o dia do prazo já passou no fuso local). */
    public function scopeAtrasados(Builder $q): Builder
    {
        return $q->validos()->where('os_ordem_componentes.situacao', 'andamento')->whereNotNull('os_ordem_componentes.prazo')
            ->where('os_ordem_componentes.prazo', '<', CarbonImmutable::now(HorasManutencao::fuso())->format('Y-m-d'));
    }

    public function atrasado(): bool
    {
        return $this->situacao === 'andamento' && $this->prazo !== null
            && $this->prazo->format('Y-m-d') < CarbonImmutable::now(HorasManutencao::fuso())->format('Y-m-d');
    }

    /** Dias de atraso (0 = no prazo ou sem prazo). */
    public function diasAtraso(): int
    {
        if (! $this->atrasado()) {
            return 0;
        }
        $hoje = CarbonImmutable::now(HorasManutencao::fuso())->startOfDay();

        return (int) CarbonImmutable::parse($this->prazo->format('Y-m-d'), HorasManutencao::fuso())->diffInDays($hoje);
    }

    public function componente(): BelongsTo
    {
        return $this->belongsTo(ComponenteManutencao::class, 'componente_id')->withoutGlobalScopes();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class, 'ordem_servico_id');
    }

    public function apontamentos(): HasMany
    {
        return $this->hasMany(ApontamentoHoras::class, 'ordem_componente_id');
    }

    public function excluidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'excluido_por_id');
    }

    public function rotuloPrioridade(): string
    {
        return self::PRIORIDADES[$this->prioridade] ?? (string) $this->prioridade;
    }

    public function rotuloSituacao(): string
    {
        return self::SITUACOES[$this->situacao] ?? (string) $this->situacao;
    }
}
