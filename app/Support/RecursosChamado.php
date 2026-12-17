<?php

namespace App\Support;

use App\Models\Manutencao\SolicitacaoServico;

/**
 * "O chamado é para:" da abertura da SS (pedido do usuário em 14/12/2026) — regra ÚNICA do portal, da validação e da
 * API do app. Cada unidade tem as suas opções; a escolha define os campos da etapa "Onde":
 *  - maquina:    máquina + componente + local + centro de custo
 *  - ativo:      ativo não produtivo + local + centro de custo
 *  - ferramenta: ferramenta/molde (do portal, ferr_ferramentas; as SS antigas guardam a SH4) + local + centro de custo
 *  - item_ti:    item do inventário de TI + local + centro de custo
 *  - geral:      só local + centro de custo (serviço geral)
 * Fica no código (não no config) para não depender do `config:cache` do servidor.
 */
class RecursosChamado
{
    public const ROTULOS = [
        'maquina' => 'Máquina / Componentes da máquina',
        'ativo' => 'Ativo / Equipamento na fábrica (não produtivo)',
        'ferramenta' => 'Ferramenta / molde',
        'item_ti' => 'Item do inventário de TI',
        'geral' => 'Serviço geral',
    ];

    /** Opções de cada unidade, na ordem da tela. Unidade fora da lista: máquina e serviço geral. */
    public const POR_UNIDADE = [
        'manutencao' => ['maquina', 'ativo', 'geral'],
        // Ferramentaria (17/12/2026): SÓ a ferramenta/molde do portal (Ferramentaria › Ferramentas / moldes) — travado; o
        // "Serviço geral" saiu (pedido do usuário em 17/12/2026; a SS antiga que já é "geral" continua aceita na revisão).
        'ferramentaria' => ['ferramenta'],
        'tecnologia' => ['item_ti', 'geral'],
    ];

    /** Opção já escolhida ao abrir a tela (as outras unidades começam vazias: a escolha é obrigatória). */
    public const PADRAO = ['tecnologia' => 'item_ti', 'ferramentaria' => 'ferramenta'];

    /** Unidades em que "Oferece risco à integridade" não aparece (e é gravado como Não). */
    public const SEM_RISCO = ['tecnologia'];

    /** @return list<string> */
    public static function daUnidade(?string $unidade): array
    {
        return self::POR_UNIDADE[(string) $unidade] ?? ['maquina', 'geral'];
    }

    public static function aceita(?string $unidade, string $recurso): bool
    {
        return in_array($recurso, self::daUnidade($unidade), true);
    }

    public static function padrao(?string $unidade): string
    {
        return self::PADRAO[(string) $unidade] ?? '';
    }

    public static function semRisco(?string $unidade): bool
    {
        return in_array((string) $unidade, self::SEM_RISCO, true);
    }

    /** Unidades (das conhecidas) que oferecem a opção — para os `data-unidades` da tela e o app. */
    public static function unidadesDo(string $recurso): array
    {
        $unidades = array_keys(array_filter(self::POR_UNIDADE, fn ($l) => in_array($recurso, $l, true)));
        foreach (Unidades::areas() as $un) {
            if (! isset(self::POR_UNIDADE[$un]) && in_array($recurso, ['maquina', 'geral'], true)) {
                $unidades[] = $un;
            }
        }

        return array_values(array_unique($unidades));
    }

    /** O que a SS (já gravada) é: pelo campo preenchido; sem nenhum, serviço geral. */
    public static function doChamado(?SolicitacaoServico $ss): string
    {
        if (! $ss || ! $ss->exists) {
            return '';
        }

        return match (true) {
            (bool) ($ss->ferramenta_molde_id || $ss->ferramenta_id) => 'ferramenta',
            (bool) $ss->item_ti_id => 'item_ti',
            (bool) $ss->ativo_manutencao_id => 'ativo',
            (bool) ($ss->maquina_id || $ss->componente_id) => 'maquina',
            default => 'geral',
        };
    }

    /** Lista para o app: [{valor, rotulo, unidades}] e o padrão de cada unidade. */
    public static function paraApi(): array
    {
        return [
            'opcoes' => array_map(fn ($k) => ['valor' => $k, 'rotulo' => self::ROTULOS[$k], 'unidades' => self::unidadesDo($k)], array_keys(self::ROTULOS)),
            'por_unidade' => collect(Unidades::areas())->mapWithKeys(fn ($un) => [$un => self::daUnidade($un)])->all(),
            'padrao' => self::PADRAO,
            'sem_risco' => self::SEM_RISCO,
        ];
    }
}
