<?php

namespace App\Support;

use App\Models\Usuario;
use App\Services\Tecnologia\PainelTi;

/**
 * Blocos ORDENS DE SERVIÇO, MANUTENÇÃO, FERRAMENTARIA e TECNOLOGIA do menu lateral (pedido do usuário em 18/12/2026,
 * prévia aprovada) — regra ÚNICA de quais itens cada pessoa vê. As páginas são as MESMAS de antes (mesmas rotas e
 * permissões): nos blocos de unidade o link leva `?unidade=` e a tela abre já filtrada nela (ModuloAtual::unidadeMenu
 * abre o bloco certo). Cada item só aparece com a permissão de sempre e, nos blocos de unidade, só se a unidade está
 * habilitada nos perfis da pessoa (AcessoOs::unidadesHabilitadas). "Meus equipamentos" é de todo usuário logado.
 */
final class MenuOrdensServico
{
    /** Itens de cada bloco, na ordem do menu. */
    public const BLOCOS = [
        'ordens-servico' => ['titulo' => 'Ordens de serviço', 'unidade' => null,
            'itens' => ['ss', 'os', 'apontar', 'tempo_real', 'painel', 'areas', 'mantenedores', 'sugestoes', 'calendarios']],
        'manutencao' => ['titulo' => 'Manutenção', 'unidade' => 'manutencao',
            'itens' => ['ss', 'os', 'apontar', 'indicadores', 'sol_material', 'materiais', 'preventivas', 'rel_horas', 'horas_setor',
                'areas', 'mantenedores', 'equipamentos', 'ativos', 'locais', 'componentes', 'sugestoes', 'maquinas', 'plantas', 'calendarios']],
        'ferramentaria' => ['titulo' => 'Ferramentaria', 'unidade' => 'ferramentaria',
            'itens' => ['ferr_painel', 'ss', 'os', 'apontar', 'ferr_ferramentas', 'ferr_componentes', 'ferr_etapas', 'sol_material', 'materiais',
                'areas', 'mantenedores', 'calendarios', 'sugestoes']],
        'tecnologia' => ['titulo' => 'Tecnologia', 'unidade' => 'tecnologia',
            'itens' => ['painel_ti', 'ss', 'os', 'apontar', 'inventario', 'estoque', 'meus_equipamentos', 'sol_material', 'materiais',
                'areas', 'mantenedores', 'calendarios', 'locais', 'sugestoes']],
    ];

    /** item => [rota, rótulo, ícone, padrão "ativo", filtra pela unidade do bloco?] */
    private const ITENS = [
        'ss' => ['os.solicitacoes.index', 'Solicitações (SS)', 'solicitacao', 'os.solicitacoes.*', true],
        'os' => ['os.ordens.index', 'Ordens de serviço', 'ferramenta', 'os.ordens.*', true],
        'apontar' => ['os.minhas', 'Apontar horas', 'cronometro', 'os.minhas', true],
        'tempo_real' => ['os.tempo-real', 'Apontamentos em tempo real', 'sinal', 'os.tempo-real', true],
        'painel' => ['os.painel', 'Painel', 'dashboard', 'os.painel', true],
        'indicadores' => ['os.indicadores', 'Indicadores', 'relatorio', 'os.indicadores', true],
        'sol_material' => ['os.materiais-solicitacao.index', 'Solicitação de material', 'caixa', 'os.materiais-solicitacao.*', true],
        'materiais' => ['os.materiais.index', 'Materiais', 'caixa', 'os.materiais.*', true],
        'preventivas' => ['os.preventivas.index', 'Preventivas (PAMP)', 'calendario', 'os.preventivas.*', true],
        'rel_horas' => ['os.relatorios.horas', 'Relatório de horas', 'relatorio', 'os.relatorios.horas', true],
        'horas_setor' => ['os.relatorios.setores', 'Horas por setor', 'relatorio', 'os.relatorios.setores*', true],
        'areas' => ['os.cadastros.areas', 'Áreas executantes', 'estrutura', 'os.cadastros.areas*', true],
        'mantenedores' => ['os.cadastros.mantenedores', 'Mantenedores', 'usuarios', 'os.cadastros.mantenedores*', true],
        'equipamentos' => ['os.cadastros.ferramentas', 'Equipamentos', 'caixa', 'os.cadastros.ferramentas*', true],
        'ativos' => ['os.cadastros.ativos', 'Ativos', 'estrutura', 'os.cadastros.ativos*', true],
        'locais' => ['os.cadastros.locais', 'Locais', 'estrutura', 'os.cadastros.locais*', true],
        'componentes' => ['os.cadastros.componentes', 'Componentes', 'estrutura', 'os.cadastros.componentes*', true],
        'sugestoes' => ['os.cadastros.sugestoes', 'Sugestões de descrição', 'legenda', 'os.cadastros.sugestoes*', true],
        'maquinas' => ['admin.maquinas.index', 'Máquinas', 'maquina', 'admin.maquinas.*', true],
        'plantas' => ['admin.estrutura', 'Plantas e linhas', 'estrutura', 'admin.estrutura*', true],
        'calendarios' => ['admin.calendarios.index', 'Calendários', 'calendario', 'admin.calendarios.*', true],
        'ferr_painel' => ['ferramentaria.painel', 'Painel TV - Ferramentaria', 'painel', 'ferramentaria.painel', false],
        'ferr_ferramentas' => ['ferramentaria.ferramentas', 'Ferramentas / moldes', 'ferramenta', 'ferramentaria.ferramentas*', false],
        'ferr_componentes' => ['ferramentaria.componentes', 'Componentes', 'engrenagem', 'ferramentaria.componentes*', false],
        'ferr_etapas' => ['ferramentaria.etapas', 'Etapas', 'roteiro', 'ferramentaria.etapas*', false],
        'painel_ti' => ['painel-ti', 'Painel de TI (TV)', 'painel', 'painel-ti', false],
        'inventario' => ['inventario-ti.index', 'Inventário de TI', 'caixa', ['inventario-ti.index', 'inventario-ti.show', 'inventario-ti.create', 'inventario-ti.edit', 'inventario-ti.tipos', 'inventario-ti.descricoes'], false],
        'estoque' => ['estoque.index', 'Estoque', 'movimento', 'estoque.*', false],
        'meus_equipamentos' => ['inventario-ti.meus', 'Meus equipamentos', 'celular', ['inventario-ti.meus', 'inventario-ti.termos.*'], false],
    ];

    /**
     * Itens que a pessoa vê no bloco (vazio = o bloco não aparece).
     *
     * @return list<array{rota: string, rotulo: string, icone: string, ativo: string|array, params: array<string, string>}>
     */
    public static function itens(Usuario $u, string $bloco): array
    {
        $def = self::BLOCOS[$bloco];
        $un = $def['unidade'];
        $habilitada = $un === null || in_array($un, AcessoOs::unidadesHabilitadas($u), true);
        $saida = [];
        foreach ($def['itens'] as $chave) {
            [$rota, $rotulo, $icone, $ativo, $filtra] = self::ITENS[$chave];
            // Itens de Ordens de serviço num bloco de unidade: só com a unidade habilitada nos perfis.
            if ($filtra && ! $habilitada) {
                continue;
            }
            if (! self::pode($u, $chave, $un)) {
                continue;
            }
            $saida[] = ['chave' => $chave, 'rota' => $rota, 'rotulo' => $rotulo, 'icone' => $icone, 'ativo' => $ativo,
                'params' => $filtra && $un !== null ? ['unidade' => $un] : []];
        }

        return $saida;
    }

    /**
     * Submódulos do bloco (pedido do usuário em 21/12/2026, como no módulo OEE): as páginas do bloco separadas por tipo,
     * na ordem de SUBMODULOS; dentro de cada um, a ordem do bloco. Os itens são os MESMOS de itens() (mesmas regras).
     *
     * @return list<array{titulo: string, itens: list<array<string, mixed>>}>
     */
    public static function submodulos(Usuario $u, string $bloco): array
    {
        $porTitulo = array_fill_keys(array_keys(self::SUBMODULOS), []);
        foreach (self::itens($u, $bloco) as $item) {
            foreach (self::SUBMODULOS as $titulo => $chaves) {
                if (in_array($item['chave'], $chaves, true)) {
                    $porTitulo[$titulo][] = $item;

                    continue 2;
                }
            }
            $porTitulo['Cadastros'][] = $item; // item sem submódulo definido: nunca some
        }
        $saida = [];
        foreach ($porTitulo as $titulo => $itens) {
            if ($itens) {
                $saida[] = ['titulo' => $titulo, 'itens' => $itens];
            }
        }

        return $saida;
    }

    /** Submódulo (tipo de página) de cada item, na ordem em que aparecem no bloco. */
    public const SUBMODULOS = [
        'Dashboards' => ['painel_ti', 'ferr_painel', 'painel', 'tempo_real', 'indicadores'],
        'Chamados' => ['ss', 'os', 'apontar', 'preventivas'],
        'Materiais e estoque' => ['sol_material', 'materiais', 'estoque'],
        'Equipamentos de TI' => ['inventario', 'meus_equipamentos'],
        'Relatórios' => ['rel_horas', 'horas_setor'],
        'Cadastros' => ['ferr_ferramentas', 'ferr_componentes', 'ferr_etapas', 'areas', 'mantenedores', 'equipamentos', 'ativos', 'locais',
            'componentes', 'sugestoes', 'maquinas', 'plantas', 'calendarios'],
    ];

    private static function pode(Usuario $u, string $chave, ?string $un): bool
    {
        $admin = $un === null ? $u->ehAdmin() : AcessoOs::ehAdminDa($u, $un);

        return match ($chave) {
            'ss', 'os' => $u->pode('os_solicitar') || $u->pode('os_aprovar') || $u->pode('solicitacoes_manutencao') || $u->pode('os_almoxarifado'),
            'apontar' => $u->pode('solicitacoes_manutencao') || $u->pode('os_aprovar'),
            'tempo_real' => $u->pode('os_tempo_real'),
            'painel' => $u->pode('os_painel'),
            'indicadores' => $u->pode('os_indicadores'),
            'sol_material' => $u->pode('os_material'),
            'materiais' => $u->pode('os_almoxarifado') || $u->pode('solicitacoes_manutencao') || $u->pode('os_aprovar'),
            'preventivas' => $u->pode('os_preventivas'),
            'rel_horas', 'horas_setor' => $u->pode('os_relatorios'),
            'areas', 'mantenedores', 'equipamentos', 'ativos', 'locais', 'componentes', 'sugestoes', 'maquinas', 'plantas', 'calendarios' => $admin,
            'ferr_painel', 'ferr_ferramentas', 'ferr_componentes', 'ferr_etapas' => AcessoFerramentaria::habilitada($u) && $u->pode($chave),
            'painel_ti' => PainelTi::podeVer($u),
            'inventario' => $u->pode('inventario_ti'),
            'estoque' => $u->pode('estoque'),
            'meus_equipamentos' => true, // todo usuário logado (só leitura, só os itens no nome dele)
            default => false,
        };
    }
}
