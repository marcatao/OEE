<?php

namespace App\Support;

/**
 * Módulo (seção do menu) da página aberta — regra ÚNICA do menu lateral (seção que fica aberta) e do topo de todas as
 * páginas ("Módulo Ordens de Serviço"; pedido do usuário em 11/12/2026). Rota nova numa seção: acrescente o padrão aqui.
 */
final class ModuloAtual
{
    /** chave do bloco do menu => [nome do módulo, padrões das rotas] */
    public const MODULOS = [
        'integra' => ['Integra', ['integra.*']],
        'sugestoes' => ['Sugestões e melhorias', ['sugestoes.*']],
        // OEE (21/12/2026): os antigos módulos Dashboards e Produção, com submódulos no menu (App\Support\MenuOee).
        'oee' => ['OEE', ['dashboard.*', 'timeline*', 'producao-hora*', 'producao.inicio', 'apontamentos.*', 'apontamentos-producao.*',
            'empenhos-op.*', 'falta-produtos.*', 'ordens-producao.*', 'estruturas.*', 'roteiros.*', 'ferramentas.*', 'mao-de-obra.*',
            'operadores.*', 'admin.legendas.*', 'calculadora*']],
        'faturamento' => ['Faturamento', ['faturamento.*']],
        // Compras (18/12/2026): por enquanto só o Administrador de Tecnologia.
        'compras' => ['Compras', ['compras.*']],
        'portaria' => ['Portaria', ['portaria.*']],
        'ordens-servico' => ['Ordens de Serviço', self::ROTAS_DE_CHAMADOS],
        // Manutenção (18/12/2026): as telas de Ordens de serviço abertas pelo bloco Manutenção (?unidade=manutencao).
        'manutencao' => ['Manutenção', []],
        'webmaster' => ['Webmaster', ['webmaster.*']],
        'tecnologia' => ['Tecnologia', ['inventario-ti.*', 'estoque.*', 'painel-ti']],
        'seguranca' => ['Segurança', ['cadastros.*', 'admin.banco*', 'admin.aplicativo*', 'admin.teams*', 'admin.smtp*', 'admin.entra*', 'admin.portaria.*',
            'admin.integra.*', 'admin.biblioteca.*', 'admin.iot.*', 'admin.centros-custo.*', 'admin.apis*', 'admin.monitor-apis*']],
        // Recursos humanos (16/12/2026, pedido do usuário): Aniversariantes, Cardápio, Biblioteca, GRHNET e Igualdade salarial.
        'recursos-humanos' => ['Recursos Humanos', ['aniversariantes.*', 'cardapio.*', 'biblioteca.*', 'igualdade-salarial']],
        'ferramentaria' => ['Ferramentaria', ['ferramentaria.*']],
    ];

    /** Telas de chamados que também aparecem nos blocos de unidade do menu (App\Support\MenuOrdensServico). */
    public const ROTAS_DE_CHAMADOS = ['os.*', 'admin.maquinas.*', 'admin.estrutura*', 'admin.calendarios.*'];

    /** Unidade do endereço => bloco do menu (18/12/2026). */
    public const BLOCO_DA_UNIDADE = ['manutencao' => 'manutencao', 'ferramentaria' => 'ferramentaria', 'tecnologia' => 'tecnologia'];

    /**
     * Unidade do bloco do menu da tela aberta: tela de chamados com `?unidade=` de uma unidade (aberta pelo bloco
     * Manutenção, Ferramentaria ou Tecnologia, ou pela aba da unidade na tela). Null = bloco Ordens de serviço.
     */
    public static function unidadeMenu(): ?string
    {
        $un = request()->query('unidade');

        return is_string($un) && isset(self::BLOCO_DA_UNIDADE[$un]) && request()->routeIs(self::ROTAS_DE_CHAMADOS) ? $un : null;
    }

    /** A página aberta é deste módulo (chave do bloco do menu)? */
    public static function eh(string $chave): bool
    {
        return self::chave() === $chave;
    }

    /** Chave do módulo da página aberta, ou null (Meu perfil, avisos...). */
    public static function chave(): ?string
    {
        if ($un = self::unidadeMenu()) {
            return self::BLOCO_DA_UNIDADE[$un];
        }
        foreach (self::MODULOS as $chave => [, $padroes]) {
            if ($padroes !== [] && request()->routeIs($padroes)) {
                return $chave;
            }
        }

        return null;
    }

    /** Texto do topo: "Módulo Ordens de Serviço"; Meu perfil pelo nome; fora de módulo, null. */
    public static function titulo(): ?string
    {
        if ($chave = self::chave()) {
            return 'Módulo '.self::MODULOS[$chave][0];
        }

        return request()->routeIs('perfil*') ? 'Meu perfil' : null;
    }
}
