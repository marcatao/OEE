<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Apaga TODAS as plantas, edificações e linhas (pedido do usuário em 14/12/2026: "são de teste"). Exceção autorizada à
 * regra de dados intocáveis: só roda à mão pelo comando `estrutura:limpar` (sem --confirmar só LISTA), nunca em
 * migração. Antes de apagar, solta quem aponta para elas: máquinas ficam sem linha (maquinas.linha_id = vazio) e locais
 * ficam sem edificação (os_locais.edificacao_id = vazio). Máquinas e locais NÃO são apagados.
 */
final class LimpezaEstrutura
{
    /** @return array{plantas: list<object>, edificacoes: list<object>, linhas: list<object>, maquinas: list<object>, locais: list<object>} */
    public function plano(): array
    {
        return [
            'plantas' => DB::table('plantas')->orderBy('codigo')->get(['id', 'codigo', 'nome', 'unidade', 'ativo'])->all(),
            'edificacoes' => DB::table('edificacoes as e')->leftJoin('plantas as p', 'p.id', '=', 'e.planta_id')
                ->orderBy('p.codigo')->orderBy('e.codigo')->get(['e.id', 'e.codigo', 'e.nome', 'p.codigo as planta', 'e.ativo'])->all(),
            'linhas' => DB::table('linhas as l')->leftJoin('plantas as p', 'p.id', '=', 'l.planta_id')->leftJoin('edificacoes as e', 'e.id', '=', 'l.edificacao_id')
                ->orderBy('p.codigo')->orderBy('l.codigo')->get(['l.id', 'l.codigo', 'l.nome', 'p.codigo as planta', 'e.codigo as edificacao', 'l.ativo'])->all(),
            'maquinas' => DB::table('maquinas as m')->join('linhas as l', 'l.id', '=', 'm.linha_id')
                ->orderBy('m.codigo')->get(['m.id', 'm.codigo', 'm.nome', 'm.unidade', 'm.ativo', 'l.codigo as linha'])->all(),
            'locais' => DB::table('os_locais as o')->join('edificacoes as e', 'e.id', '=', 'o.edificacao_id')
                ->orderBy('o.codigo')->get(['o.id', 'o.codigo', 'o.nome', 'e.codigo as edificacao'])->all(),
        ];
    }

    /** @return array<string, int> quantidades soltas e apagadas */
    public function executar(): array
    {
        return DB::transaction(fn () => [
            'maquinas_sem_linha' => DB::table('maquinas')->whereNotNull('linha_id')->update(['linha_id' => null]),
            'locais_sem_edificacao' => DB::table('os_locais')->whereNotNull('edificacao_id')->update(['edificacao_id' => null]),
            'linhas' => DB::table('linhas')->delete(),
            'edificacoes' => DB::table('edificacoes')->delete(),
            'plantas' => DB::table('plantas')->delete(),
        ]);
    }
}
