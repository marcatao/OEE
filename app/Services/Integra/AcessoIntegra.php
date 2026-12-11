<?php

namespace App\Services\Integra;

use App\Models\Integra\Comentario;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regra ÚNICA de quem vê e quem mexe no Integra (telas, rotas, assistente e app usam esta classe).
 *
 * - `integra` (todo usuário ATIVO, mesmo sem perfil: `oee.permissoes_todos_ativos`): vê as postagens no ar do público
 *   dele ("Todos" ou um grupo do ENTRA ID, ativo, de que é membro — grupos locais do portal não contam), curte, comenta
 *   e exclui o próprio comentário.
 * - `integra_publicar`: cria postagens e edita/exclui/agenda as SUAS.
 * - `integra_moderar` (restrita): edita, exclui e fixa QUALQUER postagem, exclui comentários, mantém tags e vê todas as
 *   postagens publicadas (também as agendadas e as de público sem De-Para).
 * Rascunho só o autor vê. Excluída (STATUS 9) ninguém vê no mural.
 */
class AcessoIntegra
{
    public function podeVerMural(Usuario $u): bool
    {
        return $u->pode('integra');
    }

    public function podePublicar(Usuario $u): bool
    {
        return $u->pode('integra_publicar') || $this->podeModerar($u);
    }

    public function podeModerar(Usuario $u): bool
    {
        return $u->pode('integra_moderar');
    }

    /** Ids dos grupos do ENTRA ID, ativos, de que o usuário é membro (o Integra só considera esses). @return list<int> */
    public function gruposDo(Usuario $u): array
    {
        return DB::table('grupo_usuario')->join('grupos', 'grupos.id', '=', 'grupo_usuario.grupo_id')
            ->where('grupo_usuario.usuario_id', $u->id)->where('grupos.ativo', true)
            ->whereNotNull('grupos.entra_id')->where('grupos.entra_id', '<>', '')
            ->pluck('grupos.id')->map(fn ($id) => (int) $id)->all();
    }

    /** Postagens que o usuário vê no mural (no ar e do público dele) + os rascunhos e agendadas dele. */
    public function visiveis(Usuario $u): Builder
    {
        $q = Postagem::query();
        if (! $this->podeVerMural($u)) {
            return $q->whereRaw('1 = 0');
        }
        $agendadas = PostagemPortal::query()->select('id_post')->where('publicar_em', '>', now());
        $autor = (int) $u->id;

        if ($this->podeModerar($u)) {
            return $q->where(fn (Builder $w) => $w->where('STATUS', Postagem::PUBLICADA)
                ->orWhere(fn (Builder $r) => $r->where('STATUS', Postagem::RASCUNHO)->where('AUTOR', $autor)));
        }

        $grupos = $this->gruposDo($u);
        $doPublico = PublicoPostagem::query()->select('id_post')
            ->where(fn (Builder $w) => $w->whereNull('grupo_id')->when($grupos !== [], fn (Builder $g) => $g->orWhereIn('grupo_id', $grupos)));

        // Postagem vinda da Intranet SEM público (nenhum grupo com De-Para) é só dos moderadores: nem o autor a vê.
        $semPublicoDaIntranet = PostagemPortal::query()->select('id_post')->where('origem', 'intranet')
            ->whereNotIn('id_post', PublicoPostagem::query()->select('id_post'));

        return $q->where(fn (Builder $w) => $w
            ->where(fn (Builder $p) => $p->where('STATUS', Postagem::PUBLICADA)
                ->whereNotIn('ID_POST', $agendadas)
                ->whereIn('ID_POST', $doPublico))
            ->orWhere(fn (Builder $p) => $p->where('AUTOR', $autor)->where('STATUS', Postagem::RASCUNHO))
            ->orWhere(fn (Builder $p) => $p->where('AUTOR', $autor)->where('STATUS', Postagem::PUBLICADA)
                ->whereNotIn('ID_POST', $semPublicoDaIntranet)));
    }

    /** Só as que estão no ar no mural (publicadas, fora do agendamento) e do público do usuário. */
    public function noMural(Usuario $u): Builder
    {
        return $this->visiveis($u)->where('STATUS', Postagem::PUBLICADA)
            ->whereNotIn('ID_POST', PostagemPortal::query()->select('id_post')->where('publicar_em', '>', now()));
    }

    public function podeVer(Usuario $u, Postagem $p): bool
    {
        return ! $p->excluida() && $this->visiveis($u)->whereKey($p->getKey())->exists();
    }

    /** Curtir e comentar: só postagem no ar que a pessoa vê. */
    public function podeInteragir(Usuario $u, Postagem $p): bool
    {
        return $p->noAr() && $this->podeVer($u, $p);
    }

    public function ehAutor(Usuario $u, Postagem $p): bool
    {
        return (int) $p->AUTOR === (int) $u->id;
    }

    public function podeEditar(Usuario $u, Postagem $p): bool
    {
        if ($p->excluida()) {
            return false;
        }
        // Rascunho é só do autor (o moderador nem o vê).
        if ($p->rascunho()) {
            return $this->ehAutor($u, $p) && $this->podePublicar($u);
        }

        return $this->podeModerar($u) || ($this->ehAutor($u, $p) && $this->podePublicar($u));
    }

    public function podeExcluir(Usuario $u, Postagem $p): bool
    {
        return $this->podeEditar($u, $p);
    }

    public function podeFixar(Usuario $u, Postagem $p): bool
    {
        return ! $p->excluida() && ! $p->rascunho() && $this->podeModerar($u);
    }

    /** Quem viu e quem curtiu (lista de nomes): o autor e os moderadores. */
    public function podeVerAudiencia(Usuario $u, Postagem $p): bool
    {
        return $this->ehAutor($u, $p) || $this->podeModerar($u);
    }

    public function podeExcluirComentario(Usuario $u, Comentario $c): bool
    {
        if ($c->excluido()) {
            return false;
        }

        return (int) $c->ID_FUNC === (int) $u->id || $this->podeModerar($u);
    }
}
