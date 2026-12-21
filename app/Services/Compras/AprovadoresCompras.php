<?php

namespace App\Services\Compras;

use App\Models\Compras\AprovadorCompra;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aprovadores dos pedidos de compra (pedido do usuário em 18/12/2026): quem aparece na alçada copiada da SCR
 * (pedidos_compra_aprovacoes) e o USUÁRIO DO PORTAL de cada um. Regra ÚNICA do vínculo:
 *   1) o vínculo feito na tela Compras › Aprovadores (compras_aprovadores, pelo código do aprovador CR_APROV);
 *   2) sem ele (ou com ele em branco), o usuário do portal cujo "ID Protheus" (usuarios.id_protheus) é o CR_USER da
 *      alçada (automático). A linha do vínculo nunca é apagada: em branco = volta ao automático.
 * Chave do aprovador = CR_APROV (ou o CR_USER quando o código vem vazio).
 * Vincular na tela também grava o ID e o login do Protheus no cadastro do usuário do portal (regra em UsuariosProtheus).
 */
final class AprovadoresCompras
{
    public static function chave(object $a): string
    {
        return trim((string) $a->cr_aprov) ?: trim((string) $a->cr_user);
    }

    /**
     * Usuário do portal de cada aprovador das linhas de alçada dadas.
     *
     * @return array<string, array{usuario: Usuario, origem: string}> chave => usuário + origem (manual | id_protheus)
     */
    public function usuariosDe(iterable $aprovacoes): array
    {
        $linhas = collect($aprovacoes);
        $chaves = $linhas->map(fn ($a) => self::chave($a))->filter()->unique()->values();
        if ($chaves->isEmpty()) {
            return [];
        }
        $resultado = [];
        $manuais = AprovadorCompra::with('usuario')->whereIn('aprovador_cod', $chaves->all())->get()->keyBy('aprovador_cod');
        $codigosUsuario = $linhas->pluck('cr_user')->map(fn ($c) => trim((string) $c))->filter()->unique()->values();
        $porIdProtheus = $codigosUsuario->isEmpty() ? collect()
            : Usuario::whereIn('id_protheus', $codigosUsuario->all())->get()->keyBy(fn ($u) => trim((string) $u->id_protheus));
        foreach ($linhas as $a) {
            $chave = self::chave($a);
            if ($chave === '' || isset($resultado[$chave])) {
                continue;
            }
            $manual = $manuais->get($chave);
            if ($manual?->usuario) {
                $resultado[$chave] = ['usuario' => $manual->usuario, 'origem' => 'manual'];

                continue;
            }
            if ($u = $porIdProtheus->get(trim((string) $a->cr_user))) {
                $resultado[$chave] = ['usuario' => $u, 'origem' => 'id_protheus'];
            }
        }

        return $resultado;
    }

    /**
     * Todos os aprovadores que aparecem nas alçadas copiadas, com o vínculo e os números deles.
     *
     * @return Collection<int, array>
     */
    public function lista(string $busca = '', string $vinculo = ''): Collection
    {
        $linhas = DB::table('pedidos_compra_aprovacoes')
            ->get(['cr_filial', 'cr_num', 'cr_aprov', 'cr_user', 'cr_grupo', 'cr_status', 'cr_datalib', 'cr_emissao', 'cr_total', 'aprovador_nome']);
        $usuarios = $this->usuariosDe($linhas);
        $manuais = AprovadorCompra::with('atualizadoPor', 'criadoPor')->get()->keyBy('aprovador_cod');
        $codigosProtheus = $linhas->pluck('cr_user')->map(fn ($c) => trim((string) $c))->filter()->unique()->values();
        $protheus = app(UsuariosProtheus::class);
        $cadastro = $protheus->cadastro($codigosProtheus);
        $donos = $codigosProtheus->isEmpty() ? collect()
            : Usuario::whereIn('id_protheus', $codigosProtheus->all())->get()->keyBy(fn ($u) => trim((string) $u->id_protheus));
        $termo = Str::lower(Str::ascii(trim($busca)));

        return $linhas->groupBy(fn ($a) => self::chave($a))->filter(fn ($g, $chave) => $chave !== '')
            ->map(function (Collection $g, string $chave) use ($usuarios, $manuais, $protheus, $cadastro, $donos) {
                $nome = trim((string) $g->pluck('aprovador_nome')->filter(fn ($n) => trim((string) $n) !== '')->first());
                $pedidos = fn ($status) => $g->where('cr_status', $status)->unique(fn ($a) => rtrim($a->cr_filial).'|'.trim($a->cr_num));
                $aguardando = $pedidos('02');
                $manual = $manuais->get($chave);
                $codigoProtheus = trim((string) $g->where('cr_user', '<>', '')->sortByDesc('cr_emissao')->first()?->cr_user);
                $usuario = $usuarios[$chave]['usuario'] ?? null;

                return [
                    'codigo_protheus' => $codigoProtheus,
                    'login_protheus' => $cadastro->get($codigoProtheus)?->login,
                    'cadastro' => ($usuarios[$chave]['origem'] ?? null) === 'manual'
                        ? $protheus->situacao($usuario, $codigoProtheus, $donos->get($codigoProtheus)) : null,
                    'codigo' => $chave,
                    'nome' => $nome !== '' ? $nome : 'Aprovador '.$chave,
                    'usuarios_protheus' => $g->pluck('cr_user')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all(),
                    'grupos' => $g->pluck('cr_grupo')->map(fn ($c) => trim((string) $c))->filter()->unique()->sort()->values()->all(),
                    'aguardando' => $aguardando->count(),
                    'valor_aguardando' => (float) $aguardando->sum('cr_total'),
                    'aprovados' => $pedidos('03')->count(),
                    'ultima_aprovacao' => (string) $g->where('cr_status', '03')->max('cr_datalib'),
                    'usuario' => $usuarios[$chave]['usuario'] ?? null,
                    'origem' => $usuarios[$chave]['origem'] ?? null,
                    'alterado_em' => $manual?->atualizado_em ?? $manual?->criado_em,
                    'alterado_por' => ($manual?->atualizadoPor ?? $manual?->criadoPor)?->nome,
                ];
            })
            ->filter(fn ($a) => $termo === '' || str_contains(Str::lower(Str::ascii(implode(' ', [
                $a['nome'], $a['codigo'], implode(' ', $a['usuarios_protheus']), $a['usuario']?->nome, $a['usuario']?->email,
            ]))), $termo))
            ->filter(fn ($a) => match ($vinculo) {
                'sem' => ! $a['usuario'],
                'com' => (bool) $a['usuario'],
                default => true,
            })
            ->sortBy([['aguardando', 'desc'], ['nome', 'asc']])->values();
    }

    /**
     * Vincula o aprovador a um usuário do portal (null = volta ao automático pelo ID Protheus) e grava o ID/login do
     * Protheus no cadastro do usuário escolhido.
     *
     * @return array{mudou: bool, cadastro: array{situacao: string, outro: ?Usuario}|null}
     */
    public function vincular(string $codigo, ?int $usuarioId): array
    {
        $mudou = $this->gravarVinculo($codigo, $usuarioId);
        $cadastro = $usuarioId === null ? null
            : app(UsuariosProtheus::class)->gravar(Usuario::findOrFail($usuarioId), app(UsuariosProtheus::class)->codigoDoAprovador(trim($codigo)), true);

        return ['mudou' => $mudou, 'cadastro' => $cadastro];
    }

    /** Grava a linha do vínculo. False se nada mudou. */
    private function gravarVinculo(string $codigo, ?int $usuarioId): bool
    {
        $codigo = trim($codigo);
        if ($codigo === '' || ! DB::table('pedidos_compra_aprovacoes')->where(fn ($q) => $q->where('cr_aprov', $codigo)
            ->orWhere(fn ($w) => $w->where('cr_aprov', '')->where('cr_user', $codigo)))->exists()) {
            throw new \InvalidArgumentException('Aprovador não encontrado nas alçadas dos pedidos.');
        }
        if ($usuarioId !== null && ! Usuario::whereKey($usuarioId)->exists()) {
            throw new \InvalidArgumentException('Usuário do portal não encontrado.');
        }

        return DB::transaction(function () use ($codigo, $usuarioId) {
            $atual = AprovadorCompra::where('aprovador_cod', $codigo)->lockForUpdate()->first();
            if (! $atual) {
                if ($usuarioId === null) {
                    return false;
                }
                AprovadorCompra::create(['aprovador_cod' => $codigo, 'usuario_id' => $usuarioId]);

                return true;
            }
            if (($atual->usuario_id === null ? null : (int) $atual->usuario_id) === $usuarioId) {
                return false;
            }
            $atual->update(['usuario_id' => $usuarioId]);

            return true;
        });
    }
}
