<?php

namespace App\Support;

use App\Models\Usuario;

/**
 * Módulo OEE do menu lateral (pedido do usuário em 21/12/2026: Dashboards + Produção num bloco só, com submódulos).
 * Regra ÚNICA de qual página fica em qual submódulo. Os acessos NÃO mudaram: cada item usa a mesma condição que tinha
 * nos blocos antigos (permissão da tela, ou ehAdmin() nos cadastros de administrador). Página nova do OEE: acrescente
 * aqui e o padrão da rota em ModuloAtual::MODULOS['oee'].
 */
final class MenuOee
{
    /**
     * Submódulos com os links que o usuário pode abrir (submódulo vazio fica de fora).
     *
     * @return list<array{titulo: string, itens: list<array<string, mixed>>}>
     */
    public static function submodulos(Usuario $u): array
    {
        $inicioProducao = collect(config('oee.permissoes_inicio_producao', []))->contains(fn ($p) => $u->pode($p));
        $pode = fn (string $p) => $u->pode($p);
        $admin = $u->ehAdmin();

        $grupos = [
            'Dashboards' => [
                [$inicioProducao, ['rota' => 'producao.inicio', 'rotulo' => 'Início', 'icone' => 'painel']],
                [$pode('dashboard_maquina'), ['rota' => 'dashboard.maquinas', 'rotulo' => 'Dashboard por máquina', 'icone' => 'dashboard', 'ativo' => 'dashboard.*']],
                [$pode('timeline'), ['rota' => 'timeline', 'rotulo' => 'Timeline', 'icone' => 'timeline']],
                [$pode('producao_hora'), ['rota' => 'producao-hora', 'rotulo' => 'Produção por hora', 'icone' => 'barras']],
            ],
            'Produção' => [
                [$pode('apontamentos'), ['rota' => 'apontamentos.index', 'rotulo' => 'Apontamento real', 'icone' => 'apontamento', 'ativo' => 'apontamentos.*']],
                [$pode('apontamentos_producao'), ['rota' => 'apontamentos-producao.index', 'rotulo' => 'Apontamentos OP', 'icone' => 'movimento', 'ativo' => 'apontamentos-producao.*']],
                [$pode('ordens_producao'), ['rota' => 'ordens-producao.index', 'rotulo' => 'Ordens de produção', 'icone' => 'ordem_producao', 'ativo' => 'ordens-producao.*']],
                [$pode('empenhos_op'), ['rota' => 'empenhos-op.index', 'rotulo' => 'Empenhos OP', 'icone' => 'caixa', 'ativo' => 'empenhos-op.*']],
                [$pode('falta_produtos'), ['rota' => 'falta-produtos.index', 'rotulo' => 'Falta de produtos', 'icone' => 'alerta', 'ativo' => 'falta-produtos.index']],
                [$pode('estruturas'), ['rota' => 'estruturas.index', 'rotulo' => 'Estruturas de produto', 'icone' => 'estrutura', 'ativo' => 'estruturas.*']],
                [$pode('roteiros'), ['rota' => 'roteiros.index', 'rotulo' => 'Roteiros de operação', 'icone' => 'roteiro', 'ativo' => 'roteiros.*']],
                [$pode('ferramentas'), ['rota' => 'ferramentas.index', 'rotulo' => 'Ferramentas', 'icone' => 'ferramenta', 'ativo' => 'ferramentas.*']],
            ],
            'Relatórios' => [
                // Relatório mensal da falta de produtos: antes só abria pelo gráfico; mesma permissão da tela.
                [$pode('falta_produtos'), ['rota' => 'falta-produtos.relatorio', 'rotulo' => 'Falta de produtos (mensal)', 'icone' => 'relatorio']],
                [$pode('calculadora'), ['rota' => 'calculadora', 'rotulo' => 'Calculadora de OEE', 'icone' => 'calculadora']],
            ],
            'Cadastros' => [
                [$admin, ['rota' => 'admin.maquinas.index', 'rotulo' => 'Máquinas', 'icone' => 'maquina', 'ativo' => 'admin.maquinas.*']],
                [$admin, ['rota' => 'admin.estrutura', 'rotulo' => 'Plantas e linhas', 'icone' => 'estrutura', 'ativo' => 'admin.estrutura*']],
                [$admin, ['rota' => 'admin.calendarios.index', 'rotulo' => 'Calendários', 'icone' => 'calendario', 'ativo' => 'admin.calendarios.*']],
                [$admin, ['rota' => 'admin.legendas.index', 'rotulo' => 'Legendas', 'icone' => 'legenda', 'ativo' => 'admin.legendas.*']],
                [$pode('operadores'), ['rota' => 'operadores.index', 'rotulo' => 'Operadores', 'icone' => 'usuarios', 'ativo' => 'operadores.*']],
                [$pode('mao_obra'), ['rota' => 'mao-de-obra.index', 'rotulo' => 'Mão de obra', 'icone' => 'relogio', 'ativo' => 'mao-de-obra.*']],
            ],
        ];

        $saida = [];
        foreach ($grupos as $titulo => $itens) {
            $visiveis = array_values(array_map(fn ($i) => $i[1], array_filter($itens, fn ($i) => $i[0])));
            if ($visiveis) {
                $saida[] = ['titulo' => $titulo, 'itens' => $visiveis];
            }
        }

        return $saida;
    }
}
