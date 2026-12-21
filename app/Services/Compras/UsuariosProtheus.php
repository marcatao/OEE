<?php

namespace App\Services\Compras;

use App\Models\Compras\AprovadorCompra;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Usuários do Protheus × usuários do portal (pedido do usuário em 21/12/2026): o vínculo feito em Compras › Aprovadores
 * (aprovadores da alçada e compradores dos pedidos) grava no CADASTRO do usuário do portal o ID do Protheus
 * (usuarios.id_protheus = USR_ID, o código do CR_USER e do C7_USER) e o login (usuarios.usuario_protheus = USR_CODIGO, da
 * cópia dbo.usuarios_protheus feita pela procedure dos pedidos de compra). Regra ÚNICA:
 *   - vínculo feito na TELA (explícito): o usuário escolhido fica com o ID; se outro usuário do portal tinha o mesmo ID,
 *     ele perde (o ID do Protheus é de UMA pessoa) e a tela avisa;
 *   - depois de cada sincronização (automático, aplicarVinculos): só PREENCHE — usuário com o ID vazio (ou o mesmo) e
 *     ninguém mais com o ID; o login é atualizado quando muda no Protheus. Conflito = nada muda, a tela mostra.
 */
final class UsuariosProtheus
{
    /** Cópia do cadastro do Protheus por código (vazia antes da 1ª sincronização com a tabela nova). */
    public function cadastro(iterable $codigos): Collection
    {
        $codigos = collect($codigos)->map(fn ($c) => trim((string) $c))->filter()->unique()->values();
        if ($codigos->isEmpty() || ! Schema::hasTable('usuarios_protheus')) {
            return collect();
        }

        return $codigos->chunk(1000)->flatMap(fn ($parte) => DB::table('usuarios_protheus')->whereIn('codigo', $parte->all())
            ->get(['codigo', 'login', 'nome', 'email', 'bloqueado'])->all())
            ->keyBy(fn ($u) => trim((string) $u->codigo));
    }

    /** Código do Protheus (CR_USER) do aprovador: o da alçada mais recente. */
    public function codigoDoAprovador(string $chave): ?string
    {
        $chave = trim($chave);
        $codigo = DB::table('pedidos_compra_aprovacoes')
            ->where(fn ($q) => $q->where('cr_aprov', $chave)->orWhere(fn ($w) => $w->where('cr_aprov', '')->where('cr_user', $chave)))
            ->where('cr_user', '<>', '')
            ->orderByDesc('cr_emissao')->orderByDesc('id')->value('cr_user');

        return ($codigo = trim((string) $codigo)) !== '' ? $codigo : null;
    }

    /**
     * Grava no usuário do portal o ID (e o login, se conhecido) do Protheus.
     *
     * @return array{situacao: string, outro: ?Usuario} situacao: gravado | igual | ocupado (outro usuário tem o ID) |
     *                                                  diferente (o usuário já tem outro ID) | sem_codigo
     */
    public function gravar(Usuario $usuario, ?string $codigo, bool $explicito): array
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '') {
            return ['situacao' => 'sem_codigo', 'outro' => null];
        }
        $login = trim((string) ($this->cadastro([$codigo])->get($codigo)?->login ?? '')) ?: null;

        return DB::transaction(function () use ($usuario, $codigo, $login, $explicito) {
            $usuario = Usuario::whereKey($usuario->id)->lockForUpdate()->first();
            $outro = Usuario::where('id_protheus', $codigo)->whereKeyNot($usuario->id)->lockForUpdate()->first();
            $atual = trim((string) $usuario->id_protheus);

            if (! $explicito && ($outro || ($atual !== '' && $atual !== $codigo))) {
                return ['situacao' => $outro ? 'ocupado' : 'diferente', 'outro' => $outro];
            }
            if ($outro) { // explícito: o ID do Protheus é de uma pessoa só
                $outro->forceFill(['id_protheus' => null, 'usuario_protheus' => null])->save();
            }
            $novoLogin = $login ?? ($atual === $codigo ? $usuario->usuario_protheus : null);
            if ($atual === $codigo && (string) $usuario->usuario_protheus === (string) $novoLogin) {
                return ['situacao' => 'igual', 'outro' => $outro];
            }
            $usuario->forceFill(['id_protheus' => $codigo, 'usuario_protheus' => $novoLogin])->save();

            return ['situacao' => 'gravado', 'outro' => $outro];
        });
    }

    /** Tira o ID do Protheus de quem o tem (desvincular um comprador na tela). Devolve o usuário que o tinha. */
    public function liberar(string $codigo): ?Usuario
    {
        $u = Usuario::where('id_protheus', trim($codigo))->first();
        $u?->forceFill(['id_protheus' => null, 'usuario_protheus' => null])->save();

        return $u;
    }

    /**
     * Depois da sincronização dos pedidos de compra: grava o ID/login nos usuários vinculados aos aprovadores e
     * atualiza o login de quem já tem o ID. Nunca tira o ID de ninguém.
     *
     * @return array{gravados: int, conflitos: int}
     */
    public function aplicarVinculos(): array
    {
        $gravados = 0;
        $conflitos = 0;
        foreach (AprovadorCompra::with('usuario')->whereNotNull('usuario_id')->get() as $vinculo) {
            if (! $vinculo->usuario) {
                continue;
            }
            $r = $this->gravar($vinculo->usuario, $this->codigoDoAprovador($vinculo->aprovador_cod), false);
            $gravados += $r['situacao'] === 'gravado' ? 1 : 0;
            $conflitos += in_array($r['situacao'], ['ocupado', 'diferente'], true) ? 1 : 0;
        }
        // Login que mudou (ou chegou) no Protheus para quem já tem o ID.
        $comId = Usuario::whereNotNull('id_protheus')->where('id_protheus', '<>', '')->get(['id', 'id_protheus', 'usuario_protheus']);
        $cadastro = $this->cadastro($comId->pluck('id_protheus'));
        foreach ($comId as $u) {
            $login = trim((string) ($cadastro->get(trim((string) $u->id_protheus))?->login ?? ''));
            if ($login !== '' && $login !== (string) $u->usuario_protheus) {
                Usuario::whereKey($u->id)->update(['usuario_protheus' => $login]);
                $gravados++;
            }
        }

        return ['gravados' => $gravados, 'conflitos' => $conflitos];
    }

    /**
     * Situação do cadastro do usuário vinculado (texto para a tela): o ID do Protheus está no cadastro dele?
     *
     * @return array{nivel: string, texto: string}|null nivel: ok | aviso
     */
    public function situacao(?Usuario $usuario, ?string $codigo, ?Usuario $donoDoId = null): ?array
    {
        $codigo = trim((string) $codigo);
        if (! $usuario || $codigo === '') {
            return null;
        }
        $atual = trim((string) $usuario->id_protheus);
        if ($atual === $codigo) {
            return ['nivel' => 'ok', 'texto' => 'Cadastro do usuário: ID Protheus '.$codigo
                .($usuario->usuario_protheus ? ' · login '.$usuario->usuario_protheus : '')];
        }
        if ($donoDoId && (int) $donoDoId->id !== (int) $usuario->id) {
            return ['nivel' => 'aviso', 'texto' => 'O ID Protheus '.$codigo.' está no cadastro de '.$donoDoId->nome
                .'. Salve o vínculo de novo para passar para '.$usuario->nome.'.'];
        }

        return ['nivel' => 'aviso', 'texto' => $atual !== ''
            ? 'O cadastro de '.$usuario->nome.' tem outro ID Protheus ('.$atual.'). Salve o vínculo de novo para trocar por '.$codigo.'.'
            : 'O ID Protheus '.$codigo.' ainda não está no cadastro do usuário. Salve o vínculo de novo para gravar.'];
    }

    /**
     * Compradores dos pedidos copiados (C7_USER), com o nome, os números e o usuário do portal (pelo ID Protheus).
     *
     * @return Collection<int, array>
     */
    public function compradores(string $busca = '', string $vinculo = ''): Collection
    {
        $linhas = DB::table('pedidos_compra_protheus')->where('c7_user', '<>', '')
            ->selectRaw("c7_user, c7_filial, c7_num, MAX(COALESCE(comprador_nome, '')) AS nome, MAX(c7_emissao) AS ultima")
            ->groupBy('c7_user', 'c7_filial', 'c7_num')->get() // um por pedido
            ->groupBy(fn ($l) => trim((string) $l->c7_user))
            ->map(fn (Collection $g, $codigo) => (object) ['c7_user' => $codigo, 'nome' => (string) $g->max('nome'),
                'pedidos' => $g->count(), 'ultima' => (string) $g->max('ultima')])->values();
        $codigos = $linhas->pluck('c7_user')->map(fn ($c) => trim((string) $c));
        $cadastro = $this->cadastro($codigos);
        $usuarios = $codigos->isEmpty() ? collect()
            : Usuario::whereIn('id_protheus', $codigos->all())->get()->keyBy(fn ($u) => trim((string) $u->id_protheus));
        $termo = Str::lower(Str::ascii(trim($busca)));

        return $linhas->map(function ($l) use ($cadastro, $usuarios) {
            $codigo = trim((string) $l->c7_user);
            $cad = $cadastro->get($codigo);
            $nome = trim((string) $l->nome) ?: trim((string) ($cad->nome ?? ''));

            return [
                'codigo' => $codigo,
                'nome' => $nome !== '' ? $nome : 'Usuário '.$codigo,
                'login' => $cad->login ?? null,
                'bloqueado' => (bool) ($cad->bloqueado ?? false),
                'pedidos' => (int) $l->pedidos,
                'ultima' => (string) $l->ultima,
                'usuario' => $usuarios->get($codigo),
            ];
        })
            ->filter(fn ($c) => $termo === '' || str_contains(Str::lower(Str::ascii(implode(' ', [
                $c['nome'], $c['codigo'], $c['login'], $c['usuario']?->nome, $c['usuario']?->email,
            ]))), $termo))
            ->filter(fn ($c) => match ($vinculo) {
                'sem' => ! $c['usuario'],
                'com' => (bool) $c['usuario'],
                default => true,
            })
            ->sortBy([['pedidos', 'desc'], ['nome', 'asc']])->values();
    }
}
