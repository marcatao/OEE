<?php

namespace App\Support;

use App\Models\FiltroUsuario;
use App\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Unidade padrão de uma lista (pedido do usuário em 04/12/2026; listas de OS e de SS, como a área padrão do Painel):
 * abas "Todas" + uma por unidade do usuário; "Usar como padrão" grava em filtros_usuarios (tela própria). Sem `unidade`
 * no endereço vale a padrão; `todas` = sem filtro.
 */
final class UnidadePadraoTela
{
    public const TODAS = 'todas';

    /** Unidade pedida no endereço, a padrão gravada (se ainda for do usuário) ou "todas". */
    public static function escolhida(Usuario $u, string $tela, array $unidades, ?string $pedida): string
    {
        $validas = [self::TODAS, ...$unidades];
        if ($pedida !== null && $pedida !== '') {
            return in_array($pedida, $validas, true) ? $pedida : self::TODAS;
        }
        $gravada = self::gravada($u, $tela);

        return in_array($gravada, $validas, true) ? $gravada : self::TODAS;
    }

    public static function gravada(Usuario $u, string $tela): ?string
    {
        return FiltroUsuario::daTela($u, $tela)->where('padrao', true)->first()?->filtros['unidade'] ?? null;
    }

    public static function salvar(Usuario $u, string $tela, string $unidade): void
    {
        DB::transaction(function () use ($u, $tela, $unidade) {
            FiltroUsuario::daTela($u, $tela)->delete();
            FiltroUsuario::create(['usuario_id' => $u->id, 'tela' => $tela, 'nome' => 'Unidade padrão', 'filtros' => ['unidade' => $unidade], 'padrao' => true]);
        });
    }

    /** "há 3 d", "há 5 h", "há 12 min" (listas compactas; a data completa vai no title). */
    public static function ha(?CarbonInterface $quando): string
    {
        if (! $quando) {
            return '—';
        }
        $min = max(0, intdiv(now()->getTimestamp() - $quando->getTimestamp(), 60));

        return match (true) {
            $min >= 1440 => 'há '.intdiv($min, 1440).' d',
            $min >= 60 => 'há '.intdiv($min, 60).' h',
            $min >= 1 => 'há '.$min.' min',
            default => 'agora',
        };
    }
}
