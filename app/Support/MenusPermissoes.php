<?php

namespace App\Support;

/**
 * Em qual menu do sistema fica cada página do catálogo de permissões (`oee.permissoes`) — para agrupar as "Páginas
 * liberadas" na edição do usuário (pedido do usuário em 14/12/2026). Página nova: o padrão é Produção; acrescente aqui
 * se ela for de outro menu.
 */
final class MenusPermissoes
{
    /** Menus na ordem do menu lateral. */
    public const MENUS = ['integra' => 'Integra', 'dashboards' => 'Dashboards', 'producao' => 'Produção', 'faturamento' => 'Faturamento',
        'compras' => 'Compras', 'portaria' => 'Portaria', 'ordens-servico' => 'Ordens de serviço', 'tecnologia' => 'Tecnologia', 'seguranca' => 'Segurança',
        'recursos-humanos' => 'Recursos humanos', 'ferramentaria' => 'Ferramentaria'];

    public static function menuDa(string $chave): string
    {
        return match (true) {
            str_starts_with($chave, 'ferr_') => 'ferramentaria',
            str_starts_with($chave, 'cardapio'), str_starts_with($chave, 'biblioteca'), str_starts_with($chave, 'aniversariantes'), $chave === 'igualdade_salarial' => 'recursos-humanos',
            str_starts_with($chave, 'integra'), str_starts_with($chave, 'sugestoes'),
            in_array($chave, ['assistente'], true) => 'integra',
            in_array($chave, ['dashboard_maquina', 'timeline', 'producao_hora'], true) => 'dashboards',
            str_starts_with($chave, 'faturamento_') => 'faturamento',
            str_starts_with($chave, 'compras_') => 'compras',
            str_starts_with($chave, 'portaria_') => 'portaria',
            str_starts_with($chave, 'os_'), $chave === 'solicitacoes_manutencao' => 'ordens-servico',
            in_array($chave, ['inventario_ti', 'painel_ti', 'estoque'], true) => 'tecnologia',
            str_starts_with($chave, 'seguranca_') => 'seguranca',
            default => 'producao',
        };
    }

    /**
     * Catálogo agrupado pelos menus, na ordem do menu lateral (menus vazios ficam de fora).
     *
     * @param  array<string, string>  $catalogo  chave => rótulo
     * @return array<string, array{nome: string, paginas: array<string, string>}>
     */
    public static function agrupar(array $catalogo): array
    {
        $grupos = array_map(fn ($nome) => ['nome' => $nome, 'paginas' => []], self::MENUS);
        foreach ($catalogo as $chave => $rotulo) {
            $grupos[self::menuDa($chave)]['paginas'][$chave] = $rotulo;
        }

        return array_filter($grupos, fn ($g) => $g['paginas'] !== []);
    }
}
