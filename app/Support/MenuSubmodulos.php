<?php

namespace App\Support;

use App\Models\Usuario;

/**
 * Submódulos dos blocos do menu lateral (pedido do usuário em 21/12/2026: "submódulos igual criamos no módulo OEE,
 * separando por tipo de páginas"). Regra ÚNICA de qual página fica em qual submódulo nos blocos Compras, Faturamento,
 * Portaria, Recursos humanos, Webmaster e Segurança (OEE = MenuOee; chamados = MenuOrdensServico::submodulos).
 * Os acessos NÃO mudaram: cada item usa a mesma condição que tinha no bloco antigo. Submódulo sem link some; bloco sem
 * nenhum submódulo não aparece. Página nova num desses blocos: acrescente aqui.
 */
final class MenuSubmodulos
{
    /** Blocos daqui, na ordem do menu, com o título. */
    public const BLOCOS = [
        'compras' => 'Compras',
        'faturamento' => 'Faturamento',
        'portaria' => 'Portaria',
        'recursos-humanos' => 'Recursos humanos',
        'webmaster' => 'Webmaster',
        'seguranca' => 'Segurança',
    ];

    /**
     * @return list<array{titulo: string, itens: list<array<string, mixed>>}>
     */
    public static function submodulos(Usuario $u, string $bloco): array
    {
        $pode = fn (string $p) => $u->pode($p);
        $seg = $u->podeSeguranca();
        $l = fn (string $rota, string $rotulo, string $icone, ?string $ativo = null) => array_filter(
            ['rota' => $rota, 'rotulo' => $rotulo, 'icone' => $icone, 'ativo' => $ativo], fn ($v) => $v !== null);

        $grupos = match ($bloco) {
            'compras' => [
                'Pedidos' => [
                    [$pode('compras_pedidos'), $l('compras.pedidos.index', 'Pedidos de compra', 'caixa', 'compras.pedidos.*')],
                ],
                'Dashboards' => [
                    [$pode('compras_pedidos'), $l('compras.centro-custo', 'Visão por centro de custo', 'barras')],
                ],
                'Cadastros' => [
                    [$pode('compras_pedidos'), $l('compras.aprovadores', 'Aprovadores', 'usuarios')],
                ],
            ],
            'faturamento' => [
                'Pedidos' => [
                    [$pode('faturamento_pedidos'), $l('faturamento.pedidos.index', 'Pedidos de venda', 'caminhao', 'faturamento.pedidos.*')],
                ],
                'Configuração' => [
                    [$pode('faturamento_etapas'), $l('faturamento.etapas.index', 'Etapas dos pedidos', 'engrenagem', 'faturamento.etapas.*')],
                ],
            ],
            'portaria' => [
                'Registros' => [
                    [$pode('portaria_visitas'), $l('portaria.visitas', 'Visitas', 'usuarios', 'portaria.visitas*')],
                    [$pode('portaria_frotas'), $l('portaria.frotas', 'Frotas', 'caminhao', 'portaria.frotas*')],
                    [$pode('portaria_gestores'), $l('portaria.gestores', 'Gestores', 'perfil', 'portaria.gestores*')],
                    [$pode('portaria_notas'), $l('portaria.notas', 'Notas fiscais', 'caixa', 'portaria.notas*')],
                ],
                'Relatórios' => [
                    [$pode('portaria_visitas_relatorio'), $l('portaria.relatorios.visitas', 'Visitas - Relatório', 'relatorio')],
                    [$pode('portaria_frotas_relatorio'), $l('portaria.relatorios.frotas', 'Frotas - Relatório', 'relatorio')],
                    [$pode('portaria_gestores_relatorio'), $l('portaria.relatorios.gestores', 'Gestores - Relatório', 'relatorio')],
                    [$pode('portaria_notas_relatorio'), $l('portaria.relatorios.notas', 'Notas fiscais - Relatório', 'relatorio')],
                ],
                'Cadastros' => [
                    [$pode('portaria_remover'), $l('portaria.fornecedores', 'Fornecedores das notas', 'maleta', 'portaria.fornecedores*')],
                ],
            ],
            'recursos-humanos' => [
                'Para o colaborador' => [
                    [$pode('aniversariantes'), $l('aniversariantes.index', 'Aniversariantes', 'bolo', 'aniversariantes.*')],
                    [$pode('cardapio'), $l('cardapio.index', 'Cardápio', 'cardapio', 'cardapio.*')],
                    [$pode('biblioteca'), $l('biblioteca.index', 'Biblioteca', 'livro', 'biblioteca.*')],
                ],
                'Documentos e portais' => [
                    // GRHNET (15/12/2026): portal externo de ponto e salário, para todos com menu, em nova aba.
                    [true, ['href' => (string) config('oee.grhnet_url'), 'rotulo' => 'GRHNET', 'icone' => 'relogio',
                        'titulo' => 'GRHNET — ponto e salário (abre em nova aba)']],
                    [$pode('igualdade_salarial'), $l('igualdade-salarial', 'Igualdade salarial', 'balanca', 'igualdade-salarial')],
                ],
            ],
            'webmaster' => [
                'Páginas do site' => [
                    [$pode('webmaster_contato'), $l('webmaster.contato.mensagens', 'Contato', 'mensagem', 'webmaster.contato.*')],
                    [$pode('webmaster_trabalhe'), $l('webmaster.trabalhe.curriculos', 'Trabalhe conosco', 'maleta', 'webmaster.trabalhe.*')],
                ],
            ],
            'seguranca' => [
                'Usuários e grupos' => [
                    [$seg, $l('cadastros.usuarios.index', 'Usuários', 'usuarios', 'cadastros.usuarios.*')],
                    [$seg, $l('cadastros.grupos.index', 'Grupos', 'grupos', 'cadastros.grupos.*')],
                    [$seg, $l('admin.entra', 'Sincronização Entra ID', 'atualizar', 'admin.entra*')],
                ],
                'Controle de acessos' => [
                    [$pode('seguranca_auditoria'), $l('cadastros.auditoria', 'Auditoria de acessos', 'escudo', 'cadastros.auditoria*')],
                    [$pode('seguranca_painel'), $l('cadastros.painel-acessos', 'Painel de logins', 'barras')],
                    [$pode('seguranca_historico'), $l('cadastros.acessos', 'Histórico de logins', 'historico')],
                    [$pode('seguranca_paginas'), $l('cadastros.acessos-paginas', 'Acesso às páginas', 'relatorio')],
                    [$pode('seguranca_sessoes'), $l('cadastros.sessoes', 'Sessões ativas', 'sinal', 'cadastros.sessoes*')],
                ],
                'APIs' => [
                    [$pode('seguranca_apis'), $l('admin.apis', 'Controle de APIs', 'sinal', 'admin.apis*')],
                    [$pode('seguranca_apis'), $l('admin.monitor-apis', 'Monitoramento de APIs', 'dashboard', 'admin.monitor-apis*')],
                ],
                'Cadastros' => [
                    [$seg, $l('admin.iot.index', 'Dispositivos IoT', 'iot', 'admin.iot.*')],
                    [$seg, $l('admin.centros-custo.index', 'Centros de custo', 'centro_custo', 'admin.centros-custo.*')],
                ],
                'Sistema e integrações' => [
                    [$seg, $l('admin.banco', 'Banco de dados', 'banco')],
                    [$seg, $l('admin.aplicativo', 'Aplicativo', 'celular')],
                    [$seg, $l('admin.teams', 'Parâmetros do Teams', 'mensagem', 'admin.teams*')],
                    [$seg, $l('admin.smtp', 'SMTP (e-mail)', 'envelope', 'admin.smtp*')],
                ],
                'Importações' => [
                    [$seg, $l('admin.portaria.importar', 'Importar Portaria', 'atualizar', 'admin.portaria.*')],
                    [$seg, $l('admin.integra.importar', 'Importar Integra', 'atualizar', 'admin.integra.*')],
                    [$seg, $l('admin.biblioteca.importar', 'Importar Biblioteca', 'atualizar', 'admin.biblioteca.*')],
                ],
            ],
            default => [],
        };

        // Portaria: como antes, o bloco só aparece com alguma das telas de registro ou relatório (o "Fornecedores das
        // notas" sozinho, do Administrador de Tecnologia, não abre o bloco; ele chega pela tela das notas).
        if ($bloco === 'portaria' && ! collect(['portaria_visitas', 'portaria_frotas', 'portaria_gestores', 'portaria_notas',
            'portaria_visitas_relatorio', 'portaria_frotas_relatorio', 'portaria_gestores_relatorio', 'portaria_notas_relatorio'])
            ->contains($pode)) {
            return [];
        }

        return self::agrupar($grupos);
    }

    /**
     * Tira os itens sem acesso e os submódulos vazios.
     *
     * @param  array<string, list<array{0: bool, 1: array<string, mixed>}>>  $grupos
     * @return list<array{titulo: string, itens: list<array<string, mixed>>}>
     */
    public static function agrupar(array $grupos): array
    {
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
