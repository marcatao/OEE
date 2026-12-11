<?php

namespace App\Models\Estoque;

use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Linha do histórico de um produto do estoque: entrada, ajuste manual, saída por OS ou devolução, com a quantidade
 * movimentada (+ entra, − sai), o saldo depois, a OS e quem fez. Gravada só por App\Services\Estoque\MovimentacaoEstoque.
 */
class MovimentoEstoque extends Model
{
    public const TIPOS = ['entrada' => 'Entrada', 'ajuste' => 'Ajuste manual', 'saida_os' => 'Saída por OS', 'devolucao' => 'Devolução'];

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $table = 'estoque_movimentacoes';

    protected $fillable = ['produto_id', 'tipo', 'quantidade', 'saldo', 'valor_unitario', 'ordem_servico_id', 'observacao', 'usuario_id'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'saldo' => 'integer', 'valor_unitario' => 'decimal:2', 'criado_em' => 'datetime'];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(ProdutoEstoque::class, 'produto_id')->withoutGlobalScopes();
    }

    public function ordemServico(): BelongsTo
    {
        return $this->belongsTo(OrdemServico::class, 'ordem_servico_id')->withoutGlobalScopes();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function rotuloTipo(): string
    {
        return self::TIPOS[$this->tipo] ?? (string) $this->tipo;
    }
}
