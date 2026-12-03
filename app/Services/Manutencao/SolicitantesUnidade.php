<?php

namespace App\Services\Manutencao;

use App\Models\Usuario;
use App\Support\AcessoOs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quem pode ser o SOLICITANTE de uma SS numa unidade (campo "Solicitante" da abertura no aplicativo; pedido do usuário
 * em 03/12/2026): usuários ATIVOS cujo perfil dá "solicita" naquela unidade (`oee.perfis_acesso.*.solicita`), seja
 * marcado no próprio usuário, vindo de um grupo ativo ou pela coluna antiga "perfil" = admin. A mesma regra de
 * AcessoOs::unidadesSolicitante, mas em poucas consultas (para buscar entre todos os usuários).
 */
final class SolicitantesUnidade
{
    /** Perfis que solicitam na unidade. @return list<string> */
    public static function perfisQueSolicitam(string $unidade): array
    {
        return array_keys(array_filter(Usuario::perfisDisponiveis(), fn ($p) => in_array($unidade, $p['solicita'] ?? [], true)));
    }

    /**
     * Busca por nome ou e-mail (cada palavra em qualquer parte). Até $limite, por nome.
     *
     * @return Collection<int, Usuario>
     */
    public function buscar(string $unidade, string $termo = '', int $limite = 40): Collection
    {
        $perfis = self::perfisQueSolicitam($unidade);
        if ($perfis === []) {
            return collect();
        }
        // Grupos ativos que dão um desses perfis (o JSON é lido no PHP: funciona igual no SQL Server e no SQLite).
        $grupos = DB::table('grupos')->where('ativo', true)->whereNotNull('perfis')->get(['id', 'perfis'])
            ->filter(fn ($g) => array_intersect((array) (json_decode((string) $g->perfis, true) ?: []), $perfis) !== [])
            ->pluck('id')->map(fn ($i) => (int) $i)->all();

        $consulta = Usuario::query()->where('ativo', true)
            ->where(function ($q) use ($perfis, $grupos) {
                $q->whereIn('id', DB::table('usuario_perfis')->select('usuario_id')->whereIn('perfil', $perfis))
                    ->orWhere(fn ($w) => $w->where('perfil', 'admin')->whereNotIn('id', DB::table('usuario_perfis')->select('usuario_id')));
                if ($grupos !== []) {
                    $q->orWhereIn('id', DB::table('grupo_usuario')->select('usuario_id')->whereIntegerInRaw('grupo_id', $grupos));
                }
            });
        foreach (preg_split('/\s+/', trim($termo)) ?: [] as $palavra) {
            if ($palavra !== '') {
                $consulta->where(fn ($q) => $q->where('nome', 'like', "%{$palavra}%")->orWhere('email', 'like', "%{$palavra}%"));
            }
        }

        return $consulta->orderBy('nome')->limit($limite)->get();
    }

    /** O usuário pode ser o solicitante de uma SS nesta unidade? (a regra exata, para conferir na gravação) */
    public static function podeSer(Usuario $u, string $unidade): bool
    {
        return $u->ativo && in_array($unidade, AcessoOs::unidadesSolicitante($u), true);
    }
}
