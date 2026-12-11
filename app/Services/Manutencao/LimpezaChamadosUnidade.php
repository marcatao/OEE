<?php

namespace App\Services\Manutencao;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Limpa TODOS os chamados (SS e OS) de UMA unidade, com tudo o que depende deles: interações e anexos, histórico,
 * avaliações/assinaturas, apontamentos de horas, materiais, checklist, componentes, mantenedores da OS, estoque da OS,
 * recusas do app, anexos da SS, solicitações de material e pedidos de compra (cópia do portal; a muro do Protheus não
 * é tocada). Pedido do usuário em 11/12/2026: deixar a Tecnologia limpa para começar em produção, mantendo
 * Manutenção e Ferramentaria — por isso só aceita `tecnologia` (UNIDADES_PERMITIDAS).
 *
 * Cadastros (áreas, mantenedores, ativos, componentes, planos, itens de TI, produtos do estoque) NÃO são apagados. O que
 * só APONTA para um chamado em outra tabela perde o vínculo (fica vazio): apontamento real com SS vinculada e
 * movimentação de estoque com OS (o saldo do produto não muda). SS de Tecnologia cuja OS é de outra unidade fica.
 *
 * Usado pelo comando `os:limpar-unidade` (sem --confirmar só conta). Tudo numa transação, por subconsultas (nada de
 * listas de ids: limite de 2.100 parâmetros do SQL Server); os arquivos dos anexos são apagados depois do commit.
 */
class LimpezaChamadosUnidade
{
    public const UNIDADES_PERMITIDAS = ['tecnologia'];

    public function __construct(private readonly string $unidade = 'tecnologia')
    {
        if (! in_array($unidade, self::UNIDADES_PERMITIDAS, true)) {
            throw new InvalidArgumentException("Unidade não permitida para limpeza: {$unidade}. Só: ".implode(', ', self::UNIDADES_PERMITIDAS).'.');
        }
    }

    /**
     * Passos na ordem em que são executados (filhos antes dos pais).
     *
     * @return list<array{rotulo: string, tabela: string, acao: 'apagar'|'desvincular', coluna?: string, filtro: \Closure(Builder): void}>
     */
    private function passos(): array
    {
        $os = fn (Builder $q) => $this->idsOs($q);
        $ss = fn (Builder $q) => $this->idsSs($q);
        $sm = fn (Builder $q) => $q->select('id')->from('solicitacoes_material')->where('unidade', $this->unidade);
        $pedidos = fn (Builder $q) => $q->select('id')->from('pedidos_compra')
            ->where(fn (Builder $w) => $w->whereIn('ordem_servico_id', $os)->orWhereIn('solicitacao_material_id', $sm));

        return [
            ['rotulo' => 'Anexos das interações da OS', 'tabela' => 'os_interacao_anexos', 'acao' => 'apagar',
                'filtro' => fn (Builder $q) => $q->whereIn('interacao_id', fn (Builder $s) => $s->select('id')->from('os_interacoes')->whereIn('ordem_servico_id', $os))],
            ['rotulo' => 'Interações (conversa) da OS', 'tabela' => 'os_interacoes', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Apontamentos de horas', 'tabela' => 'os_apontamentos_horas', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Componentes da OS', 'tabela' => 'os_ordem_componentes', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Estoque usado na OS', 'tabela' => 'os_estoque_itens', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Movimentações de estoque (perdem o nº da OS)', 'tabela' => 'estoque_movimentacoes', 'acao' => 'desvincular', 'coluna' => 'ordem_servico_id',
                'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Materiais da OS', 'tabela' => 'os_materiais', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Checklist da OS', 'tabela' => 'os_checklist', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Assinaturas das avaliações', 'tabela' => 'os_assinaturas', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Mantenedores da OS', 'tabela' => 'os_ordem_mantenedores', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)],
            ['rotulo' => 'Itens de pedidos/solicitações de compra', 'tabela' => 'pedidos_compra_itens', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('pedido_compra_id', $pedidos)],
            ['rotulo' => 'Itens de compra de outra unidade (perdem o item da solicitação de material)', 'tabela' => 'pedidos_compra_itens', 'acao' => 'desvincular', 'coluna' => 'solicitacao_material_item_id',
                'filtro' => fn (Builder $q) => $q->whereIn('solicitacao_material_item_id', fn (Builder $s) => $s->select('id')->from('solicitacoes_material_itens')->whereIn('solicitacao_material_id', $sm))],
            ['rotulo' => 'Pedidos/solicitações de compra (cópia do portal)', 'tabela' => 'pedidos_compra', 'acao' => 'apagar',
                'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)->orWhereIn('solicitacao_material_id', $sm)],
            ['rotulo' => 'Itens das solicitações de material', 'tabela' => 'solicitacoes_material_itens', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('solicitacao_material_id', $sm)],
            ['rotulo' => 'Solicitações de material', 'tabela' => 'solicitacoes_material', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->where('unidade', $this->unidade)],
            ['rotulo' => 'Histórico de SS e OS', 'tabela' => 'os_historico', 'acao' => 'apagar',
                'filtro' => fn (Builder $q) => $q->whereIn('ordem_servico_id', $os)->orWhereIn('solicitacao_id', $ss)],
            ['rotulo' => 'Ordens de serviço (OS)', 'tabela' => 'ordens_servico', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->where('unidade', $this->unidade)],
            ['rotulo' => 'Anexos (fotos/vídeos) da SS', 'tabela' => 'ss_anexos', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('solicitacao_id', $ss)],
            ['rotulo' => 'Recusas de SS no aplicativo', 'tabela' => 'os_recusas_aplicativo', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $q->whereIn('solicitacao_id', $ss)],
            ['rotulo' => 'Apontamentos reais (perdem a SS vinculada)', 'tabela' => 'apontamentos_estado', 'acao' => 'desvincular', 'coluna' => 'solicitacao_vinculada_id',
                'filtro' => fn (Builder $q) => $q->whereIn('solicitacao_vinculada_id', $ss)],
            ['rotulo' => 'Solicitações de serviço (SS)', 'tabela' => 'solicitacoes_servico', 'acao' => 'apagar', 'filtro' => fn (Builder $q) => $this->idsSs($q, false)],
        ];
    }

    /** OS da unidade. */
    private function idsOs(Builder $q): void
    {
        $q->select('id')->from('ordens_servico')->where('unidade', $this->unidade);
    }

    /**
     * SS da unidade, menos as que viraram OS de OUTRA unidade (a OS fica, então a SS também).
     * $subconsulta = false: aplica o mesmo filtro direto na consulta da tabela (para o DELETE da própria SS).
     */
    private function idsSs(Builder $q, bool $subconsulta = true): void
    {
        if ($subconsulta) {
            $q->select('id')->from('solicitacoes_servico');
        }
        $q->where('unidade', $this->unidade)
            ->whereNotIn('id', fn (Builder $s) => $s->select('solicitacao_id')->from('ordens_servico')
                ->whereNotNull('solicitacao_id')->where('unidade', '<>', $this->unidade));
    }

    private function consulta(array $passo): Builder
    {
        $q = DB::table($passo['tabela']);
        $q->where(fn (Builder $w) => ($passo['filtro'])($w));

        return $q;
    }

    private function existe(array $passo): bool
    {
        return Schema::hasTable($passo['tabela']) && (! isset($passo['coluna']) || Schema::hasColumn($passo['tabela'], $passo['coluna']));
    }

    /**
     * Quanto seria apagado/desvinculado em cada tabela (nada é alterado).
     *
     * @return list<array{rotulo: string, tabela: string, acao: string, quantidade: int}>
     */
    public function plano(): array
    {
        $linhas = [];
        foreach ($this->passos() as $p) {
            $linhas[] = ['rotulo' => $p['rotulo'], 'tabela' => $p['tabela'], 'acao' => $p['acao'],
                'quantidade' => $this->existe($p) ? $this->consulta($p)->count() : 0];
        }

        return $linhas;
    }

    /** SS da unidade que ficam porque a OS delas é de outra unidade. */
    public function ssMantidas(): int
    {
        return DB::table('solicitacoes_servico')->where('unidade', $this->unidade)->count()
            - DB::table('solicitacoes_servico')->where(fn (Builder $q) => $this->idsSs($q, false))->count();
    }

    /** Caminhos (disco local) dos anexos que serão apagados. */
    private function arquivos(): array
    {
        $caminhos = DB::table('os_interacao_anexos')
            ->whereIn('interacao_id', fn (Builder $s) => $s->select('id')->from('os_interacoes')->whereIn('ordem_servico_id', fn (Builder $o) => $this->idsOs($o)))
            ->pluck('caminho')->all();
        if (Schema::hasTable('ss_anexos')) {
            $caminhos = array_merge($caminhos, DB::table('ss_anexos')->whereIn('solicitacao_id', fn (Builder $s) => $this->idsSs($s))->pluck('caminho')->all());
        }

        return array_values(array_unique(array_filter(array_map('strval', $caminhos))));
    }

    /**
     * Apaga tudo (numa transação) e depois os arquivos que ninguém mais usa.
     *
     * @return array{linhas: list<array{rotulo: string, tabela: string, acao: string, quantidade: int}>, arquivos: int}
     */
    public function executar(): array
    {
        $arquivos = $this->arquivos();
        $linhas = DB::transaction(function () {
            $linhas = [];
            foreach ($this->passos() as $p) {
                $n = 0;
                if ($this->existe($p)) {
                    $q = $this->consulta($p);
                    $n = $p['acao'] === 'apagar' ? $q->delete() : $q->update([$p['coluna'] => null]);
                }
                $linhas[] = ['rotulo' => $p['rotulo'], 'tabela' => $p['tabela'], 'acao' => $p['acao'], 'quantidade' => (int) $n];
            }

            return $linhas;
        });

        // Só apaga o arquivo que nenhum anexo restante (de outra unidade) usa. Em lotes (limite de parâmetros do SQL Server).
        $restantes = [];
        foreach (array_chunk($arquivos, 1000) as $lote) {
            $restantes = array_merge($restantes, DB::table('os_interacao_anexos')->whereIn('caminho', $lote)->pluck('caminho')->all());
            if (Schema::hasTable('ss_anexos')) {
                $restantes = array_merge($restantes, DB::table('ss_anexos')->whereIn('caminho', $lote)->pluck('caminho')->all());
            }
        }
        $apagar = array_values(array_diff($arquivos, array_map('strval', $restantes)));
        $disco = Storage::disk('local');
        $apagados = 0;
        foreach ($apagar as $c) {
            if ($disco->exists($c)) {
                $disco->delete($c);
                $apagados++;
            }
        }

        return ['linhas' => $linhas, 'arquivos' => $apagados];
    }

    /** Quantos arquivos de anexo existem para apagar (para a simulação). */
    public function quantidadeArquivos(): int
    {
        return count($this->arquivos());
    }
}
