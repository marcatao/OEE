<?php

namespace App\Services\Integra;

use App\Models\Integra\Comentario;
use App\Models\Integra\ComentarioPortal;
use App\Models\Integra\Curtida;
use App\Models\Integra\EventoIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\Tag;
use App\Models\Integra\Visualizacao;
use App\Models\Usuario;
use App\Services\RecursosHumanos\Aniversariantes;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Mural do Integra (fase 3): feed, filtros, curtir, comentar, visualizações e o que o sino avisa. Regra ÚNICA para a
 * tela, o cartão da página inicial e (depois) o assistente e o app. Quem vê o quê vem SEMPRE do AcessoIntegra.
 */
class MuralIntegra
{
    public const COMENTARIO_MAX = 2000;

    /** Dias em que uma postagem nova ou um comentário novo aparece no sino. */
    public const DIAS_AVISO = 7;

    public function __construct(private readonly AcessoIntegra $acesso) {}

    /**
     * Postagens do mural (fixadas primeiro, depois as mais recentes), com contagens e se o usuário curtiu.
     *
     * @param  array{q?: ?string, tag?: ?int, ano?: ?int}  $filtros
     */
    public function feed(Usuario $u, array $filtros, int $pagina = 1, ?int $porPagina = null): Paginator
    {
        return $this->comDetalhes($this->filtrar($this->acesso->noMural($u), $filtros), $u)
            ->orderByRaw($this->ordemFixadas(), [now()->format(DB::getQueryGrammar()->getDateFormat())])
            ->orderByDesc('DT_DESTAQUE')->orderByDesc('ID_POST')
            ->simplePaginate($porPagina ?? (int) config('integra.por_pagina', 10), ['*'], 'pagina', $pagina);
    }

    /** Uma postagem com as contagens (404 se o usuário não a vê). */
    public function postagem(Usuario $u, int $id): Postagem
    {
        $post = $this->comDetalhes($this->acesso->visiveis($u)->whereKey($id), $u)->first();
        if (! $post) {
            throw new NotFoundHttpException;
        }

        return $post;
    }

    /** @param  array{q?: ?string, tag?: ?int, ano?: ?int}  $filtros */
    public function filtrar(Builder $q, array $filtros): Builder
    {
        if ($tag = (int) ($filtros['tag'] ?? 0)) {
            $q->where('TAG', $tag);
        }
        if ($ano = (int) ($filtros['ano'] ?? 0)) {
            $fuso = config('oee.fuso_exibicao', 'America/Sao_Paulo');
            $q->whereBetween('DT_DESTAQUE', [Carbon::create($ano, 1, 1, 0, 0, 0, $fuso)->utc(), Carbon::create($ano, 12, 31, 23, 59, 59, $fuso)->utc()]);
        }
        foreach (preg_split('/\s+/u', trim((string) ($filtros['q'] ?? ''))) ?: [] as $palavra) {
            if (mb_strlen($palavra) < 2) {
                continue;
            }
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $palavra).'%';
            $q->where(fn (Builder $w) => $w->where('MENSAGEM', 'like', $like)
                ->orWhereIn('ID_POST', PostagemPortal::query()->select('id_post')->where('titulo', 'like', $like))
                ->orWhereIn('TAG', Tag::query()->select('ID_TAG')->where('NOME_TAG', 'like', $like)));
        }

        return $q;
    }

    /**
     * Filtros do mural com as quantidades: tags e anos das postagens que o usuário vê.
     *
     * @return array{tags: Collection<int, array{id: int, nome: string, total: int}>, anos: array<int, int>}
     */
    public function facetas(Usuario $u, ?int $ano = null): array
    {
        // Assuntos com as contagens do ANO escolhido (como na Intranet, ano → assuntos); sem ano, de todos os anos.
        $porTag = $this->filtrar($this->acesso->noMural($u), ['ano' => $ano])->whereNotNull('TAG')->selectRaw('TAG, count(*) as total')->groupBy('TAG')
            ->pluck('total', 'TAG')->mapWithKeys(fn ($t, $id) => [(int) $id => (int) $t]);
        $tags = Tag::query()->whereIntegerInRaw('ID_TAG', $porTag->keys()->all())->orderBy('NOME_TAG')->get(['ID_TAG', 'NOME_TAG'])
            ->map(fn ($t) => ['id' => (int) $t->ID_TAG, 'nome' => trim((string) $t->NOME_TAG), 'total' => $porTag[(int) $t->ID_TAG] ?? 0]);
        $fuso = config('oee.fuso_exibicao', 'America/Sao_Paulo');
        $anos = [];
        foreach ($this->acesso->noMural($u)->whereNotNull('DT_DESTAQUE')->pluck('DT_DESTAQUE') as $data) {
            $ano = (int) Carbon::parse($data, 'UTC')->setTimezone($fuso)->year;
            $anos[$ano] = ($anos[$ano] ?? 0) + 1;
        }
        krsort($anos);

        return ['tags' => $tags->values(), 'anos' => $anos];
    }

    /** Curtir / descurtir (como na Intranet, descurtir apaga a curtida da própria pessoa). */
    public function curtir(Usuario $u, Postagem $p): array
    {
        $this->exigirInteracao($u, $p);
        DB::transaction(function () use ($u, $p) {
            $minha = Curtida::query()->where('ID_POST', $p->ID_POST)->where('ID_FUNC', $u->id)->lockForUpdate()->get();
            if ($minha->isNotEmpty()) {
                Curtida::query()->whereKey($minha->modelKeys())->delete();
            } else {
                Curtida::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $u->id, 'DT_CURTIU' => now()]);
            }
        });

        return [
            'curtiu' => Curtida::query()->where('ID_POST', $p->ID_POST)->where('ID_FUNC', $u->id)->exists(),
            'total' => Curtida::query()->where('ID_POST', $p->ID_POST)->count(),
        ];
    }

    public function comentar(Usuario $u, Postagem $p, string $texto): Comentario
    {
        $this->exigirInteracao($u, $p);
        $texto = trim(preg_replace("/\r\n?/", "\n", $texto) ?? '');
        if ($texto === '') {
            throw ValidationException::withMessages(['texto' => 'Escreva o comentário.']);
        }
        if (mb_strlen($texto) > self::COMENTARIO_MAX) {
            throw ValidationException::withMessages(['texto' => 'O comentário passa de '.self::COMENTARIO_MAX.' caracteres.']);
        }
        $comentario = Comentario::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $u->id, 'DN_COMENTARIO' => $texto, 'DT_COMENTARIO' => now()]);
        $this->marcarLeitura($u, (int) $p->ID_POST);

        return $comentario;
    }

    /** Excluir comentário = esconder (a linha da REP004 fica); quem fez fica no histórico. */
    public function excluirComentario(Usuario $u, Comentario $c, ?string $ip = null): void
    {
        if (! $this->acesso->podeExcluirComentario($u, $c) || ! $c->postagem || ! $this->acesso->podeVer($u, $c->postagem)) {
            throw new NotFoundHttpException;
        }
        ComentarioPortal::updateOrCreate(['id_comentario' => $c->ID_COMENTARIO], ['excluido_em' => now(), 'excluido_por_id' => $u->id]);
        EventoIntegra::create(['id_post' => $c->ID_POST, 'id_comentario' => $c->ID_COMENTARIO, 'acao' => 'excluir_comentario',
            'detalhes' => ['autor_id' => $c->ID_FUNC, 'proprio' => (int) $c->ID_FUNC === (int) $u->id], 'usuario_id' => $u->id, 'ip' => $ip, 'em' => now()]);
    }

    /** Comentários visíveis da postagem, do mais antigo ao mais novo; marca como lidos. */
    public function comentarios(Usuario $u, Postagem $p): Collection
    {
        $lista = $p->comentarios()->visiveis()->with('usuario')->orderBy('DT_COMENTARIO')->orderBy('ID_COMENTARIO')->get();
        $this->marcarLeitura($u, (int) $p->ID_POST);

        return $lista;
    }

    /**
     * Registra a 1ª visualização de cada postagem que apareceu na tela (só as que o usuário vê no mural).
     *
     * @param  list<int>  $ids
     * @return list<int> as postagens registradas agora (1ª vez que a pessoa viu)
     */
    public function registrarVisualizacoes(Usuario $u, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $validos = $this->acesso->noMural($u)->whereIntegerInRaw('ID_POST', array_slice($ids, 0, 100))->pluck('ID_POST')->map(fn ($i) => (int) $i)->all();
        $ja = Visualizacao::query()->where('ID_FUNC', $u->id)->whereIntegerInRaw('ID_POST', $validos ?: [0])->pluck('ID_POST')->map(fn ($i) => (int) $i)->flip();
        $novos = array_values(array_filter($validos, fn ($i) => ! isset($ja[$i])));
        foreach ($novos as $id) {
            Visualizacao::create(['ID_POST' => $id, 'ID_FUNC' => $u->id, 'DT_VISUALIZACAO' => now()]);
        }

        return $novos;
    }

    public function marcarLeitura(Usuario $u, int $idPost): void
    {
        DB::table('integra_leituras')->updateOrInsert(['usuario_id' => $u->id, 'id_post' => $idPost], ['comentarios_lidos_em' => now()]);
    }

    /** O autor viu as curtidas da postagem (abriu a postagem): o aviso do sino das curtidas some. */
    public function marcarCurtidasLidas(Usuario $u, int $idPost): void
    {
        $atualizadas = DB::table('integra_leituras')->where('usuario_id', $u->id)->where('id_post', $idPost)->update(['curtidas_lidas_em' => now()]);
        if ($atualizadas === 0) {
            DB::table('integra_leituras')->insert(['usuario_id' => $u->id, 'id_post' => $idPost, 'comentarios_lidos_em' => now(), 'curtidas_lidas_em' => now()]);
        }
    }

    /**
     * Curtidas de OUTRAS pessoas nas postagens do usuário (12/12/2026, Integra como central de comunicação), dos
     * últimos dias e depois da última vez que ele abriu a postagem: um aviso por postagem.
     *
     * @return list<array{post: Postagem, quantos: int, ultima: Curtida}>
     */
    public function curtidasNovas(Usuario $u, int $limite = 10): array
    {
        $curtidas = Curtida::query()
            ->where('DT_CURTIU', '>=', now()->subDays(self::DIAS_AVISO))
            ->where(fn (Builder $w) => $w->whereNull('ID_FUNC')->orWhere('ID_FUNC', '<>', $u->id))
            ->whereIn('ID_POST', Postagem::query()->select('ID_POST')->where('STATUS', Postagem::PUBLICADA)
                ->where(fn (Builder $w) => $w->where('AUTOR', $u->id)->orWhereIn('ID_POST', $this->homenageadoEm($u))))
            ->with('usuario')->orderBy('DT_CURTIU')->limit(500)->get();
        if ($curtidas->isEmpty()) {
            return [];
        }
        $leituras = DB::table('integra_leituras')->where('usuario_id', $u->id)
            ->whereIntegerInRaw('id_post', $curtidas->pluck('ID_POST')->unique()->map(fn ($i) => (int) $i)->all())
            ->whereNotNull('curtidas_lidas_em')
            ->pluck('curtidas_lidas_em', 'id_post')->mapWithKeys(fn ($d, $p) => [(int) $p => Carbon::parse($d, 'UTC')]);
        $porPost = [];
        foreach ($curtidas as $c) {
            $lido = $leituras[(int) $c->ID_POST] ?? null;
            if (! $c->DT_CURTIU || ($lido && $c->DT_CURTIU->lessThanOrEqualTo($lido))) {
                continue;
            }
            $porPost[(int) $c->ID_POST] ??= ['quantos' => 0, 'ultima' => $c];
            $porPost[(int) $c->ID_POST]['quantos']++;
            $porPost[(int) $c->ID_POST]['ultima'] = $c;
        }
        if ($porPost === []) {
            return [];
        }
        $posts = Postagem::query()->with('portal')->whereIntegerInRaw('ID_POST', array_keys($porPost))->get()->keyBy(fn ($p) => (int) $p->ID_POST);
        $lista = [];
        foreach ($porPost as $id => $d) {
            if ($post = $posts->get($id)) {
                $lista[] = ['post' => $post] + $d;
            }
        }
        usort($lista, fn ($a, $b) => $b['ultima']->DT_CURTIU <=> $a['ultima']->DT_CURTIU);

        return array_slice($lista, 0, $limite);
    }

    /**
     * Postagens dos aniversariantes do dia em que o usuário é homenageado (ligado ao login): ele acompanha curtidas e
     * comentários delas como se fosse o autor (pedido do usuário em 16/12/2026).
     *
     * @return list<int>
     */
    public function homenageadoEm(Usuario $u): array
    {
        // Cegonha (21/12/2026): o colaborador ligado à postagem do bebê também acompanha.
        return array_values(array_unique([...app(Aniversariantes::class)->postagensDe($u), ...app(CegonhaIntegra::class)->postagensDe($u)]));
    }

    /** O usuário recebe no sino as curtidas desta postagem (autor ou aniversariante dela)? */
    public function acompanhaCurtidas(Usuario $u, Postagem $p): bool
    {
        return (int) $p->AUTOR === (int) $u->id || in_array((int) $p->ID_POST, $this->homenageadoEm($u), true);
    }

    /** Postagens novas (últimos dias) que o usuário ainda não viu: aviso do sino. */
    public function postagensNovas(Usuario $u, int $limite = 10): Collection
    {
        return $this->acesso->noMural($u)
            ->where(fn (Builder $w) => $w->whereNull('AUTOR')->orWhere('AUTOR', '<>', $u->id))
            ->where('DT_DESTAQUE', '>=', now()->subDays(self::DIAS_AVISO))
            ->whereNotIn('ID_POST', Visualizacao::query()->select('ID_POST')->where('ID_FUNC', $u->id))
            ->with(['autor', 'portal', 'tag'])->orderByDesc('DT_DESTAQUE')->limit($limite)->get();
    }

    /**
     * Comentários de OUTRAS pessoas, depois da última leitura, nas postagens que o usuário acompanha, como nas redes
     * sociais (pedido do usuário em 12/12/2026): o AUTOR é avisado de todos; quem COMENTOU, só dos que vieram depois do
     * primeiro comentário dele; curtir não faz acompanhar. Um aviso por postagem.
     *
     * @return list<array{post: Postagem, quantos: int, ultimo: Comentario}>
     */
    public function comentariosNovos(Usuario $u, int $limite = 10): array
    {
        $homenagens = $this->homenageadoEm($u);
        $seguidas = Postagem::query()->select('ID_POST')->where(fn (Builder $w) => $w->where('AUTOR', $u->id)
            ->orWhereIn('ID_POST', $homenagens)
            ->orWhereIn('ID_POST', Comentario::query()->select('ID_POST')->where('ID_FUNC', $u->id)));
        $comentarios = Comentario::query()->visiveis()
            ->where('DT_COMENTARIO', '>=', now()->subDays(self::DIAS_AVISO))
            ->where(fn (Builder $w) => $w->whereNull('ID_FUNC')->orWhere('ID_FUNC', '<>', $u->id))
            ->whereIn('ID_POST', $seguidas)
            ->whereIn('ID_POST', $this->acesso->noMural($u)->select('ID_POST'))
            ->with('usuario')->orderBy('DT_COMENTARIO')->limit(500)->get();
        if ($comentarios->isEmpty()) {
            return [];
        }
        $leituras = DB::table('integra_leituras')->where('usuario_id', $u->id)
            ->whereIntegerInRaw('id_post', $comentarios->pluck('ID_POST')->unique()->map(fn ($i) => (int) $i)->all())
            ->pluck('comentarios_lidos_em', 'id_post')->mapWithKeys(fn ($d, $p) => [(int) $p => Carbon::parse($d, 'UTC')]);
        // Postagens de outros autores: só contam os comentários depois do primeiro comentário do usuário nelas.
        $idsPosts = $comentarios->pluck('ID_POST')->unique()->map(fn ($i) => (int) $i)->all();
        $minhas = Postagem::query()->whereIntegerInRaw('ID_POST', $idsPosts)->where('AUTOR', $u->id)->pluck('ID_POST')
            ->map(fn ($i) => (int) $i)->merge($homenagens)->unique()->flip();
        $entrei = Comentario::query()->where('ID_FUNC', $u->id)->whereIntegerInRaw('ID_POST', $idsPosts)
            ->selectRaw('ID_POST, min(DT_COMENTARIO) as primeiro')->groupBy('ID_POST')->pluck('primeiro', 'ID_POST')
            ->mapWithKeys(fn ($d, $p) => [(int) $p => Carbon::parse($d, 'UTC')]);
        $porPost = [];
        foreach ($comentarios as $c) {
            $lido = $leituras[(int) $c->ID_POST] ?? null;
            if ($lido && $c->DT_COMENTARIO->lessThanOrEqualTo($lido)) {
                continue;
            }
            $desde = $entrei[(int) $c->ID_POST] ?? null;
            if (! isset($minhas[(int) $c->ID_POST]) && (! $desde || $c->DT_COMENTARIO->lessThanOrEqualTo($desde))) {
                continue;
            }
            $porPost[(int) $c->ID_POST] ??= ['quantos' => 0, 'ultimo' => $c];
            $porPost[(int) $c->ID_POST]['quantos']++;
            $porPost[(int) $c->ID_POST]['ultimo'] = $c;
        }
        if ($porPost === []) {
            return [];
        }
        $posts = Postagem::query()->with('portal')->whereIntegerInRaw('ID_POST', array_keys($porPost))->get()->keyBy(fn ($p) => (int) $p->ID_POST);
        $lista = [];
        foreach ($porPost as $id => $d) {
            if ($post = $posts->get($id)) {
                $lista[] = ['post' => $post] + $d;
            }
        }
        usort($lista, fn ($a, $b) => $b['ultimo']->DT_COMENTARIO <=> $a['ultimo']->DT_COMENTARIO);

        return array_slice($lista, 0, $limite);
    }

    private function comDetalhes(Builder $q, Usuario $u): Builder
    {
        return $q->with(['autor', 'tag', 'portal', 'publicos.grupo'])
            ->withCount(['curtidas', 'visualizacoes', 'comentarios' => fn ($c) => $c->visiveis()])
            ->withExists(['curtidas as curtiu' => fn ($c) => $c->where('ID_FUNC', $u->id)]);
    }

    /** Fixadas (fixado_ate no futuro) primeiro. */
    private function ordemFixadas(): string
    {
        $g = DB::getQueryGrammar();

        return 'CASE WHEN EXISTS (SELECT 1 FROM '.$g->wrapTable('integra_postagens').' fx WHERE fx.id_post = '.$g->wrap('REP001.ID_POST')
            .' AND fx.fixado_ate > ?) THEN 0 ELSE 1 END';
    }

    private function exigirInteracao(Usuario $u, Postagem $p): void
    {
        if (! $this->acesso->podeInteragir($u, $p)) {
            throw new NotFoundHttpException;
        }
    }
}
