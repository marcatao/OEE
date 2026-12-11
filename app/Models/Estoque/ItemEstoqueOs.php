<?php

namespace App\Models\Estoque;

use App\Models\Concerns\Auditavel;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Produto do estoque de consumíveis usado numa OS (quadro "Estoque" da OS, portal e app). Gravado só por
 * App\Services\Estoque\EstoqueOrdemServico: incluir baixa o estoque; remover (ou cancelar a OS) devolve e marca
 * `removido_em` — nunca apaga. `criado_por` = quem lançou.
 */
class ItemEstoqueOs extends Model
{
    use Auditavel;

    protected $table = 'os_estoque_itens';

    protected $fillable = ['ordem_servico_id', 'produto_id', 'quantidade', 'valor_unitario', 'movimento_saida_id'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'valor_unitario' => 'decimal:2', 'removido_em' => 'datetime'];
    }

    /** Só os que estão na OS (não removidos). */
    public function scopeValidos(Builder $q): Builder
    {
        return $q->whereNull('os_estoque_itens.removido_em');
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(ProdutoEstoque::class, 'produto_id')->withoutGlobalScopes();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class, 'ordem_servico_id')->withoutGlobalScopes();
    }

    public function removidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'removido_por_id');
    }

    /** Valor do item (quantidade × valor unitário do momento); sem valor = null. */
    public function valorTotal(): ?float
    {
        return $this->valor_unitario === null ? null : round($this->quantidade * (float) $this->valor_unitario, 2);
    }
}
