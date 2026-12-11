<?php

namespace App\Services\Estoque;

use App\Models\Estoque\MovimentoEstoque;
use App\Models\Estoque\ProdutoEstoque;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regra ÚNICA da quantidade do estoque (Tecnologia › Estoque, tela da OS no portal e no app): toda mudança passa por
 * aqui, numa transação com o produto travado (lockForUpdate), nunca deixa a quantidade negativa e grava uma linha em
 * `estoque_movimentacoes` (entrada, ajuste manual, saída por OS, devolução) com o saldo depois, a OS e quem fez.
 */
final class MovimentacaoEstoque
{
    /** Produto novo: grava o cadastro e, com quantidade inicial, a primeira entrada. */
    public function cadastrar(ProdutoEstoque $produto, int $quantidadeInicial, ?Usuario $u): ProdutoEstoque
    {
        $this->exigirInteiroPositivo($quantidadeInicial, true);

        return DB::transaction(function () use ($produto, $quantidadeInicial, $u) {
            $produto->quantidade = 0;
            $produto->save();
            if ($quantidadeInicial > 0) {
                $this->movimentar($produto, 'entrada', $quantidadeInicial, $u, 'Quantidade inicial do cadastro');
            }

            return $produto->refresh();
        });
    }

    /** Entrada (chegou material): soma à quantidade. */
    public function entrada(ProdutoEstoque $produto, int $quantidade, ?Usuario $u, ?string $observacao = null): MovimentoEstoque
    {
        $this->exigirInteiroPositivo($quantidade);

        return $this->movimentar($produto, 'entrada', $quantidade, $u, $observacao);
    }

    /** Ajuste manual: a quantidade passa a ser exatamente $nova (inventário, correção). Sem mudança = nada. */
    public function ajustar(ProdutoEstoque $produto, int $nova, ?Usuario $u, ?string $observacao = null): ?MovimentoEstoque
    {
        $this->exigirInteiroPositivo($nova, true);

        return DB::transaction(function () use ($produto, $nova, $u, $observacao) {
            $atual = $this->travar($produto)->quantidade;

            return $nova === $atual ? null : $this->movimentar($produto, 'ajuste', $nova - $atual, $u, $observacao ?: 'Ajuste manual da quantidade');
        });
    }

    /** Saída para uma OS: baixa na hora; recusa usar mais do que há em estoque. */
    public function saidaOs(ProdutoEstoque $produto, int $quantidade, OrdemServico $os, ?Usuario $u, ?string $observacao = null): MovimentoEstoque
    {
        $this->exigirInteiroPositivo($quantidade);

        return $this->movimentar($produto, 'saida_os', -$quantidade, $u, $observacao ?: "Usado na OS {$os->numeroFormatado()}", $os);
    }

    /** Devolução de uma OS (item removido ou OS cancelada): volta para o estoque. */
    public function devolucaoOs(ProdutoEstoque $produto, int $quantidade, OrdemServico $os, ?Usuario $u, string $observacao): MovimentoEstoque
    {
        $this->exigirInteiroPositivo($quantidade);

        return $this->movimentar($produto, 'devolucao', $quantidade, $u, $observacao, $os);
    }

    private function movimentar(ProdutoEstoque $produto, string $tipo, int $delta, ?Usuario $u, ?string $observacao, ?OrdemServico $os = null): MovimentoEstoque
    {
        return DB::transaction(function () use ($produto, $tipo, $delta, $u, $observacao, $os) {
            $atual = $this->travar($produto);
            $saldo = (int) $atual->quantidade + $delta;
            if ($saldo < 0) {
                throw ValidationException::withMessages(['quantidade' => "Só há {$atual->quantidade} de \"{$atual->descricao}\" em estoque."]);
            }
            ProdutoEstoque::withoutGlobalScopes()->whereKey($atual->id)->update(['quantidade' => $saldo]);
            $produto->quantidade = $saldo;
            $produto->syncOriginalAttribute('quantidade');

            return MovimentoEstoque::create([
                'produto_id' => $atual->id, 'tipo' => $tipo, 'quantidade' => $delta, 'saldo' => $saldo,
                'valor_unitario' => $atual->valor_unitario, 'ordem_servico_id' => $os?->id,
                'observacao' => $observacao !== null ? mb_substr($observacao, 0, 500) : null, 'usuario_id' => $u?->id,
            ]);
        });
    }

    /** Relê o produto travado (outra baixa ao mesmo tempo espera esta terminar). */
    private function travar(ProdutoEstoque $produto): ProdutoEstoque
    {
        return ProdutoEstoque::withoutGlobalScopes()->whereKey($produto->id)->lockForUpdate()->firstOrFail();
    }

    private function exigirInteiroPositivo(int $quantidade, bool $aceitaZero = false): void
    {
        if ($quantidade < 0 || (! $aceitaZero && $quantidade === 0)) {
            throw ValidationException::withMessages(['quantidade' => $aceitaZero ? 'A quantidade não pode ser negativa.' : 'Informe uma quantidade maior que zero.']);
        }
    }
}
