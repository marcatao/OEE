<?php

namespace App\Models\Estoque;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produto do estoque simples de consumíveis (Tecnologia › Estoque, pedido do usuário em 10/12/2026): toner, cabos,
 * capinhas… — NÃO é o almoxarifado (Materiais) nem o patrimônio (Inventário de TI). A quantidade só muda pela regra
 * única App\Services\Estoque\MovimentacaoEstoque (cada mudança vira uma linha do histórico). Desativado, nunca excluído.
 */
class ProdutoEstoque extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'estoque_produtos';

    protected $fillable = ['unidade', 'descricao', 'marca', 'valor_unitario', 'centro_custo', 'observacao', 'ativo'];

    protected $attributes = ['unidade' => 'tecnologia', 'quantidade' => 0, 'ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'quantidade' => 'integer', 'valor_unitario' => 'decimal:2'];
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('estoque_produtos.ativo', true);
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(MovimentoEstoque::class, 'produto_id');
    }

    /** Só o administrador da unidade do produto edita e movimenta à mão ("Todas" = quem administra alguma área). */
    public function podeEditar(?Usuario $u): bool
    {
        if (! $u) {
            return false;
        }
        $areas = $u->areasAdministradas();

        return $this->unidade === 'ambos' ? $areas !== [] : in_array((string) $this->unidade, $areas, true);
    }

    public function valorFormatado(): string
    {
        return $this->valor_unitario === null ? '—' : 'R$ '.number_format((float) $this->valor_unitario, 2, ',', '.');
    }
}
