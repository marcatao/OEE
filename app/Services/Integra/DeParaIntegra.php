<?php

namespace App\Services\Integra;

use App\Models\Grupo;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\EventoIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Usuario;
use App\Services\Portaria\ImportadorPortaria;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * De-Para do Integra (pedido do usuário em 04/12/2026): o portal só considera GRUPOS DO ENTRA ID. Gera as planilhas
 * com os grupos e os usuários da Intranet atual (para o administrador preencher o grupo do Entra ID de cada grupo e o
 * usuário do portal de cada código), importa a planilha preenchida e aplica o De-Para dos grupos no público das
 * postagens vindas da Intranet (as editadas no portal ficam como estão).
 *
 * Nomes e e-mails da GER001 aparecem SÓ na planilha, para o administrador reconhecer cada código: nada é gravado da
 * GER001 (as pessoas do portal continuam vindo de `usuarios`).
 */
class DeParaIntegra
{
    public const TODOS = 'TODOS';

    /** Rotas das páginas do Integra na Intranet 4 (PRT003.ROUTE), para mostrar quem publicava. */
    private const PAGINAS_INTEGRA = ['integra_index', 'criar_post_integra', 'editar_post', 'salvar_postagem', 'publica_post',
        'deleta_postagem', 'tags', 'savetheuploadedfile'];

    public function origem(): Connection
    {
        return DB::connection(config('integra.conexao_origem', 'intranet'));
    }

    /** Grupos do portal que podem ser público do Integra: só os do Entra ID e ativos. */
    public static function gruposEntra(): Builder
    {
        return Grupo::query()->whereNotNull('entra_id')->where('entra_id', '<>', '')->where('ativo', true);
    }

    /**
     * Planilha "grupos": cada grupo da Intranet (PRT016) com membros, postagens, páginas do Integra que ele liberava e o
     * De-Para atual. Preencha a coluna `grupo_entra` com o NOME (ou o id do Entra) do grupo, TODOS ou deixe vazio.
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function planilhaGrupos(): array
    {
        $grupos = $this->origem()->table(config('integra.tabela_grupos_origem', 'PRT016'))->orderBy('DN_GRUPO')->get(['ID_GRUPO', 'DN_GRUPO']);
        $membros = $this->origem()->table('PRT017')->selectRaw('ID_GRUPO, count(*) as total')->groupBy('ID_GRUPO')->pluck('total', 'ID_GRUPO');
        $postagens = [];
        foreach ($this->origem()->table('REP001_')->selectRaw('ID_GRUPO, count(distinct ID_POST) as total')->groupBy('ID_GRUPO')->get() as $r) {
            $postagens[(int) $r->ID_GRUPO] = (int) $r->total;
        }
        $paginas = $this->paginasIntegraPorGrupo();
        $dePara = DeParaGrupoIntegra::with('grupo')->get()->keyBy(fn ($d) => (int) $d->id_grupo_intranet);

        $linhas = [];
        foreach ($grupos as $g) {
            $id = (int) $g->ID_GRUPO;
            $atual = $dePara->get($id);
            $linhas[] = [$id, trim((string) $g->DN_GRUPO), (int) ($membros[$id] ?? 0), $postagens[$id] ?? 0,
                implode(', ', $paginas[$id] ?? []), $this->rotuloDePara($atual), $this->rotuloDePara($atual)];
        }

        return [['id_grupo_intranet', 'nome_intranet', 'membros', 'postagens', 'paginas_integra', 'de_para_atual', 'grupo_entra'], $linhas];
    }

    /**
     * Planilha "usuarios": cada código de funcionário da Intranet que está nos grupos (PRT017) ou no Integra, com os
     * grupos da Intranet, as páginas do Integra liberadas direto para ele e o usuário do portal atual. Preencha
     * `usuario_portal` com o E-MAIL do usuário do portal (vazio = não muda).
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function planilhaUsuarios(): array
    {
        $codigos = [];
        foreach ($this->origem()->table('PRT017')->get(['ID_GRUPO', 'CD_FUNC']) as $m) {
            $codigos[(int) $m->CD_FUNC][] = (int) $m->ID_GRUPO;
        }
        // Autores das postagens e dos assuntos (curtidas e comentários da Intranet não são importados).
        foreach ([['REP001', 'AUTOR'], ['REP002', 'DN_USUARIO']] as [$tabela, $campo]) {
            foreach ($this->origem()->table($tabela)->whereNotNull($campo)->distinct()->pluck($campo) as $c) {
                $codigos[(int) $c] ??= [];
            }
        }
        // REP006 = quem podia publicar no Integra antigo ("poderes"): ajuda a escolher quem recebe integra_publicar.
        $publicavam = $this->publicadoresAntigos();
        foreach (array_keys($publicavam) as $cd) {
            $codigos[$cd] ??= [];
        }
        unset($codigos[0]);
        ksort($codigos);
        $nomesGrupos = $this->origem()->table(config('integra.tabela_grupos_origem', 'PRT016'))->pluck('DN_GRUPO', 'ID_GRUPO')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)]);
        $intranet = $this->pessoasIntranet(array_keys($codigos));
        $paginas = $this->paginasIntegraPorUsuario();
        $dePara = DeParaUsuarioPortaria::with('usuario.grupos')->get()->keyBy(fn ($d) => (int) $d->cd_func);

        $linhas = [];
        foreach ($codigos as $cd => $grupos) {
            $usuario = $dePara->get($cd)?->usuario;
            $entra = $usuario ? $usuario->grupos->filter(fn ($g) => $g->doEntra() && $g->ativo)->pluck('nome')->sort()->join(', ') : '';
            $linhas[] = [$cd, $intranet[$cd]['nome'] ?? '', $intranet[$cd]['email'] ?? '',
                collect(array_unique($grupos))->map(fn ($g) => $nomesGrupos[$g] ?? $g)->sort()->join(', '),
                implode(', ', $paginas[$cd] ?? []), isset($publicavam[$cd]) ? 'SIM' : '',
                $usuario?->nome ?? '', $usuario?->email ?? '', $entra, $usuario?->email ?? ''];
        }

        return [['cd_func', 'nome_intranet', 'email_intranet', 'grupos_intranet', 'paginas_integra', 'podia_publicar_rep006',
            'usuario_portal_nome', 'usuario_portal_email', 'grupos_entra_do_usuario', 'usuario_portal'], $linhas];
    }

    /** @return array<int, true> CD_FUNC de quem podia publicar no Integra antigo (REP006; sem a tabela = vazio) */
    private function publicadoresAntigos(): array
    {
        try {
            return $this->origem()->table('REP006')->pluck('ID_FUNC')->mapWithKeys(fn ($c) => [(int) $c => true])->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** Planilha "grupos do Entra ID" (os nomes que valem na coluna grupo_entra). @return array{0: list<string>, 1: list<list<mixed>>} */
    public function planilhaGruposEntra(): array
    {
        $linhas = self::gruposEntra()->withCount(['usuarios' => fn ($q) => $q->where('ativo', true)])->orderBy('nome')->get()
            ->map(fn ($g) => [$g->nome, $g->entra_id, $g->usuarios_count, implode(', ', $g->permissoes())])->all();

        return [['grupo_entra', 'id_entra', 'membros_ativos', 'permissoes_no_portal'], $linhas];
    }

    /**
     * Importa a planilha preenchida (CSV com ; ou ,). Reconhece pelo cabeçalho: com `id_grupo_intranet` + `grupo_entra`
     * = grupos; com `cd_func` + `usuario_portal` = usuários.
     *
     * @return array{tipo: string, alterados: int, iguais: int, vazios: int, erros: list<string>}
     */
    public function importar(string $arquivo, ?Usuario $por = null): array
    {
        $linhas = $this->lerCsv($arquivo);
        $cabecalho = array_map(fn ($c) => mb_strtolower(trim((string) $c)), array_shift($linhas) ?? []);
        if (in_array('id_grupo_intranet', $cabecalho, true) && in_array('grupo_entra', $cabecalho, true)) {
            return $this->importarGrupos($cabecalho, $linhas, $por);
        }
        if (in_array('cd_func', $cabecalho, true) && in_array('usuario_portal', $cabecalho, true)) {
            return $this->importarUsuarios($cabecalho, $linhas, $por);
        }
        throw new RuntimeException('Planilha não reconhecida: use a planilha de grupos (colunas id_grupo_intranet e grupo_entra) ou a de usuários (cd_func e usuario_portal), baixadas nesta tela.');
    }

    /**
     * Aplica o De-Para dos grupos no público de TODAS as postagens vindas da Intranet que não foram editadas no portal
     * (o público passa a ser exatamente o do De-Para). As editadas no portal ficam como estão.
     *
     * @return array{postagens: int, alteradas: int, editadas_puladas: int, sem_publico: int}
     */
    public function aplicarNasPostagens(?Usuario $por = null): array
    {
        $r = ['postagens' => 0, 'alteradas' => 0, 'editadas_puladas' => 0, 'sem_publico' => 0];
        PostagemPortal::query()->where('origem', 'intranet')->orderBy('id_post')->select(['id_post', 'editado_em'])
            ->chunk(500, function (Collection $lote) use (&$r, $por) {
                $editadas = $lote->filter(fn ($p) => $p->editado_em !== null);
                $r['editadas_puladas'] += $editadas->count();
                $ids = $lote->reject(fn ($p) => $p->editado_em !== null)->pluck('id_post')->map(fn ($i) => (int) $i)->all();
                $s = $this->recalcularPublicos($ids, substituir: true, por: $por);
                $r['postagens'] += count($ids);
                $r['alteradas'] += $s['alteradas'];
                $r['sem_publico'] += $s['sem_publico'];
            });

        return $r;
    }

    /**
     * Público no portal das postagens vindas da Intranet pelos grupos dela (REP001_ + texto REP001.ID_GRUPO) e o De-Para
     * (só grupos do Entra ID ativos). $substituir = o público fica EXATAMENTE o do De-Para; senão só acrescenta.
     *
     * @param  list<int>  $ids
     * @return array{alteradas: int, novos: int, sem_publico: int, sem_de_para: int}
     */
    public function recalcularPublicos(array $ids, bool $substituir, ?Usuario $por = null): array
    {
        $r = ['alteradas' => 0, 'novos' => 0, 'sem_publico' => 0, 'sem_de_para' => 0];
        if ($ids === []) {
            return $r;
        }
        $grupos = [];
        foreach (DB::table('REP001_')->whereIntegerInRaw('ID_POST', $ids)->get(['ID_POST', 'ID_GRUPO']) as $x) {
            $grupos[(int) $x->ID_POST][] = (int) $x->ID_GRUPO;
        }
        foreach (Postagem::query()->whereIntegerInRaw('ID_POST', $ids)->get(['ID_POST', 'ID_GRUPO']) as $p) {
            preg_match_all('/\d+/', (string) $p->ID_GRUPO, $m);
            $grupos[(int) $p->ID_POST] = [...($grupos[(int) $p->ID_POST] ?? []), ...array_map('intval', $m[0])];
        }
        $entra = self::gruposEntra()->pluck('id')->map(fn ($i) => (int) $i)->flip();
        $dePara = DeParaGrupoIntegra::query()->get()->keyBy(fn ($d) => (int) $d->id_grupo_intranet);
        $atuais = [];
        foreach (PublicoPostagem::query()->whereIntegerInRaw('id_post', $ids)->get(['id', 'id_post', 'grupo_id']) as $a) {
            $atuais[(int) $a->id_post][$a->grupo_id === null ? 'todos' : (string) (int) $a->grupo_id] = (int) $a->id;
        }

        foreach ($ids as $id) {
            $desejados = [];
            $faltou = false;
            foreach (array_unique(array_filter($grupos[$id] ?? [])) as $g) {
                $d = $dePara->get($g);
                if ($d?->todos) {
                    $desejados['todos'] = null;
                } elseif ($d?->grupo_id && isset($entra[(int) $d->grupo_id])) {
                    $desejados[(string) (int) $d->grupo_id] = (int) $d->grupo_id;
                } else {
                    $faltou = true;
                }
            }
            if ($faltou) {
                $r['sem_de_para']++;
            }
            if (isset($desejados['todos'])) {
                $desejados = ['todos' => null]; // Todos já cobre qualquer grupo
            }
            $tem = $atuais[$id] ?? [];
            $novos = array_diff_key($desejados, $tem);
            $sair = $substituir ? array_diff_key($tem, $desejados) : [];
            foreach ($novos as $grupoId) {
                PublicoPostagem::create(['id_post' => $id, 'grupo_id' => $grupoId]);
            }
            if ($sair) {
                PublicoPostagem::query()->whereIntegerInRaw('id', array_values($sair))->delete();
            }
            if ($novos || $sair) {
                $r['alteradas']++;
                $r['novos'] += count($novos);
                if ($substituir) {
                    EventoIntegra::create(['id_post' => $id, 'acao' => 'publico_de_para', 'detalhes' => [
                        'antes' => array_keys($tem), 'depois' => array_keys($desejados)], 'usuario_id' => $por?->id, 'em' => now()]);
                }
            }
            if ($desejados === [] && ($substituir || $tem === [])) {
                $r['sem_publico']++;
            }
        }

        return $r;
    }

    /**
     * Confere, para UM usuário, as postagens publicadas que ele vê HOJE na Intranet 4 (a mesma regra de lá: autor, ou
     * ID_GRUPO = '33', ou membro, pela PRT017, de um grupo da postagem na REP001_) contra as que ele verá no portal
     * (AcessoIntegra::noMural, só as vindas da Intranet). Cada diferença vem com o motivo, para acertar o De-Para antes
     * de liberar a produção.
     *
     * @return array{codigos: list<int>, intranet: int, portal: int, iguais: int, nao_importadas: int,
     *     so_intranet: list<array{id: int, motivo: string}>, so_portal: list<array{id: int, motivo: string}>}
     */
    public function compararVisibilidade(Usuario $u, int $limite = 200): array
    {
        $codigos = DeParaUsuarioPortaria::query()->where('usuario_id', $u->id)->pluck('cd_func')->map(fn ($c) => (int) $c)->all();
        $todos = (string) (int) config('integra.grupo_todos_intranet', 33);
        $o = $this->origem();
        $intranet = $o->table('REP001')->where('STATUS', 1)
            ->where(function ($w) use ($o, $codigos, $todos) {
                $w->whereRaw('LTRIM(RTRIM('.$o->getQueryGrammar()->wrap('ID_GRUPO').')) = ?', [$todos]);
                if ($codigos !== []) {
                    $w->orWhereIn('AUTOR', $codigos)
                        ->orWhereIn('ID_POST', $o->table('REP001_')->select('ID_POST')
                            ->whereIn('ID_GRUPO', $o->table('PRT017')->select('ID_GRUPO')->whereIn('CD_FUNC', $codigos)));
                }
            })->pluck('ID_POST')->map(fn ($i) => (int) $i)->flip();

        $daIntranet = PostagemPortal::query()->where('origem', 'intranet')->select('id_post');
        $portal = app(AcessoIntegra::class)->noMural($u)->whereIn('ID_POST', $daIntranet)->pluck('ID_POST')->map(fn ($i) => (int) $i)->flip();
        $importadas = Postagem::query()->whereIn('ID_POST', $daIntranet)->get(['ID_POST', 'STATUS'])->keyBy(fn ($p) => (int) $p->ID_POST);

        $soIntranet = array_values(array_diff(array_keys($intranet->all()), array_keys($portal->all())));
        $naoImportadas = array_values(array_filter($soIntranet, fn ($id) => ! $importadas->has($id)));
        $soIntranet = array_values(array_filter($soIntranet, fn ($id) => $importadas->has($id)));
        $soPortal = array_values(array_diff(array_keys($portal->all()), array_keys($intranet->all())));

        return [
            'codigos' => $codigos,
            'intranet' => $intranet->count(),
            'portal' => $portal->count(),
            'iguais' => count(array_intersect_key($intranet->all(), $portal->all())),
            'nao_importadas' => count($naoImportadas),
            'so_intranet' => $this->motivos(array_slice($soIntranet, 0, $limite), $u, $importadas, vePortal: false),
            'so_portal' => $this->motivos(array_slice($soPortal, 0, $limite), $u, $importadas, vePortal: true),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, motivo: string}>
     */
    private function motivos(array $ids, Usuario $u, Collection $importadas, bool $vePortal): array
    {
        if ($ids === []) {
            return [];
        }
        $gruposPost = [];
        foreach (DB::table('REP001_')->whereIntegerInRaw('ID_POST', $ids)->get(['ID_POST', 'ID_GRUPO']) as $r) {
            $gruposPost[(int) $r->ID_POST][] = (int) $r->ID_GRUPO;
        }
        $dePara = DeParaGrupoIntegra::with('grupo')->get()->keyBy(fn ($d) => (int) $d->id_grupo_intranet);
        $meus = app(AcessoIntegra::class)->gruposDo($u);
        $publicos = PublicoPostagem::query()->with('grupo')->whereIntegerInRaw('id_post', $ids)->get()->groupBy(fn ($p) => (int) $p->id_post);
        $lista = [];
        foreach ($ids as $id) {
            if ((int) ($importadas[$id]->STATUS ?? 1) === Postagem::EXCLUIDA) {
                $lista[] = ['id' => $id, 'motivo' => 'Excluída no portal.'];

                continue;
            }
            if ($vePortal) {
                $nomes = ($publicos[$id] ?? collect())->map(fn ($p) => $p->grupo_id === null ? 'Todos' : ($p->grupo?->nome ?? '?'))->join(', ');
                $lista[] = ['id' => $id, 'motivo' => 'No portal o público é '.($nomes ?: 'nenhum').'; na Intranet ele não era membro dos grupos da postagem.'];

                continue;
            }
            $partes = [];
            foreach (array_unique($gruposPost[$id] ?? []) as $g) {
                $d = $dePara->get($g);
                $nome = $d?->nome_intranet ?: "grupo {$g}";
                if (! $d || (! $d->todos && ! $d->grupo_id)) {
                    $partes[] = "{$nome}: sem De-Para";
                } elseif ($d->grupo_id && ! in_array((int) $d->grupo_id, $meus, true)) {
                    $partes[] = "{$nome} → {$d->grupo?->nome}: o usuário não é membro no Entra ID".($d->grupo && ! $d->grupo->ativo ? ' (grupo inativo)' : '');
                }
            }
            $editada = PostagemPortal::query()->whereKey($id)->whereNotNull('editado_em')->exists();
            $lista[] = ['id' => $id, 'motivo' => ($partes ? implode('; ', $partes) : 'público alterado no portal').($editada ? ' (editada no portal: o De-Para não muda o público dela)' : '')];
        }

        return $lista;
    }

    /** @return array{tipo: string, alterados: int, iguais: int, vazios: int, erros: list<string>} */
    private function importarGrupos(array $cabecalho, array $linhas, ?Usuario $por): array
    {
        $iId = array_search('id_grupo_intranet', $cabecalho, true);
        $iNome = array_search('nome_intranet', $cabecalho, true);
        $iDestino = array_search('grupo_entra', $cabecalho, true);
        $entra = self::gruposEntra()->get(['id', 'nome', 'entra_id']);
        $porNome = $entra->groupBy(fn ($g) => mb_strtoupper(trim($g->nome)));
        $porId = $entra->keyBy(fn ($g) => mb_strtolower(trim((string) $g->entra_id)));
        $r = ['tipo' => 'grupos', 'alterados' => 0, 'iguais' => 0, 'vazios' => 0, 'erros' => []];

        DB::transaction(function () use ($linhas, $iId, $iNome, $iDestino, $porNome, $porId, $por, &$r) {
            foreach ($linhas as $n => $linha) {
                $id = (int) ($linha[$iId] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $destino = trim((string) ($linha[$iDestino] ?? ''));
                [$grupoId, $todos] = [null, false];
                if ($destino === '' || mb_strtoupper($destino) === 'NENHUM') {
                    $r['vazios']++;
                } elseif (mb_strtoupper($destino) === self::TODOS) {
                    $todos = true;
                } elseif ($g = $porId->get(mb_strtolower($destino))) {
                    $grupoId = (int) $g->id;
                } elseif (($achados = $porNome->get(mb_strtoupper($destino))) && $achados->count() === 1) {
                    $grupoId = (int) $achados->first()->id;
                } else {
                    $r['erros'][] = 'Linha '.($n + 2).": grupo \"{$destino}\" ".(($achados ?? collect())->count() > 1
                        ? 'tem mais de um grupo do Entra ID com esse nome — use o id do Entra.' : 'não é um grupo do Entra ID ativo no portal.');

                    continue;
                }
                $item = DeParaGrupoIntegra::firstOrNew(['id_grupo_intranet' => $id]);
                if ($item->exists && (bool) $item->todos === $todos && ($item->grupo_id === null ? null : (int) $item->grupo_id) === $grupoId) {
                    $r['iguais']++;

                    continue;
                }
                $item->fill(['grupo_id' => $grupoId, 'todos' => $todos]);
                $item->nome_intranet ??= $iNome !== false && trim((string) ($linha[$iNome] ?? '')) !== '' ? mb_substr(trim((string) $linha[$iNome]), 0, 150) : null;
                $item->criado_por_id ??= $por?->id;
                $item->save();
                $r['alterados']++;
            }
        });

        return $r;
    }

    /** @return array{tipo: string, alterados: int, iguais: int, vazios: int, erros: list<string>} */
    private function importarUsuarios(array $cabecalho, array $linhas, ?Usuario $por): array
    {
        $iCd = array_search('cd_func', $cabecalho, true);
        $iEmail = array_search('usuario_portal', $cabecalho, true);
        $usuarios = Usuario::query()->get(['id', 'email'])->keyBy(fn ($u) => mb_strtolower(trim((string) $u->email)));
        $atual = DeParaUsuarioPortaria::query()->pluck('usuario_id', 'cd_func')->mapWithKeys(fn ($u, $c) => [(int) $c => (int) $u]);
        $portaria = app(ImportadorPortaria::class);
        $r = ['tipo' => 'usuarios', 'alterados' => 0, 'iguais' => 0, 'vazios' => 0, 'erros' => []];

        DB::transaction(function () use ($linhas, $iCd, $iEmail, $usuarios, $atual, $portaria, $por, &$r) {
            foreach ($linhas as $n => $linha) {
                $cd = (int) ($linha[$iCd] ?? 0);
                if ($cd <= 0) {
                    continue;
                }
                $email = mb_strtolower(trim((string) ($linha[$iEmail] ?? '')));
                if ($email === '') {
                    $r['vazios']++;

                    continue;
                }
                $u = $usuarios->get($email);
                if (! $u) {
                    $r['erros'][] = 'Linha '.($n + 2).": não há usuário no portal com o e-mail \"{$email}\" (importe as contas do Entra ID em Segurança › Usuários).";

                    continue;
                }
                if (($atual[$cd] ?? null) === (int) $u->id) {
                    $r['iguais']++;

                    continue;
                }
                $portaria->definirDePara($cd, (int) $u->id, $por);
                $r['alterados']++;
            }
        });

        return $r;
    }

    /** @return list<list<string>> */
    private function lerCsv(string $arquivo): array
    {
        $texto = (string) file_get_contents($arquivo);
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto) ?? '';
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252'); // salvo pelo Excel em ANSI
        }
        $linhas = preg_split('/\r\n|\r|\n/', trim($texto)) ?: [];
        $separador = substr_count($linhas[0] ?? '', ';') >= substr_count($linhas[0] ?? '', ',') ? ';' : ',';

        return array_values(array_map(fn ($l) => array_map(fn ($c) => preg_replace("/^'(?=[=+\-@])/", '', (string) $c), str_getcsv($l, $separador, '"', '')),
            array_filter($linhas, fn ($l) => trim($l) !== '')));
    }

    /** @return array<int, list<string>> ID_GRUPO => páginas do Integra liberadas ao grupo (PRT019 + PRT003) */
    private function paginasIntegraPorGrupo(): array
    {
        try {
            $r = [];
            foreach ($this->origem()->table('PRT019')->join('PRT003', 'PRT003.CD_PAG', '=', 'PRT019.ID_PAGINA')
                ->whereIn('PRT003.ROUTE', self::PAGINAS_INTEGRA)->get(['PRT019.ID_GRUPO', 'PRT003.ROUTE']) as $x) {
                $r[(int) $x->ID_GRUPO][] = (string) $x->ROUTE;
            }

            return array_map(fn ($l) => array_values(array_unique($l)), $r);
        } catch (Throwable) {
            return []; // estrutura diferente na Intranet: a coluna fica vazia
        }
    }

    /** @return array<int, list<string>> CD_FUNC => páginas do Integra liberadas direto (PRT013 + PRT003) */
    private function paginasIntegraPorUsuario(): array
    {
        try {
            $r = [];
            foreach ($this->origem()->table('PRT013')->join('PRT003', 'PRT003.CD_PAG', '=', 'PRT013.CD_PAGINA')
                ->whereIn('PRT003.ROUTE', self::PAGINAS_INTEGRA)->get(['PRT013.CD_FUNC', 'PRT003.ROUTE']) as $x) {
                $r[(int) $x->CD_FUNC][] = (string) $x->ROUTE;
            }

            return array_map(fn ($l) => array_values(array_unique($l)), $r);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Nome e e-mail da GER001 só para a planilha (reconhecer o código); nada é gravado.
     *
     * @param  list<int>  $codigos
     * @return array<int, array{nome: string, email: string}>
     */
    private function pessoasIntranet(array $codigos): array
    {
        try {
            $r = [];
            foreach (array_chunk($codigos, 1000) as $bloco) {
                foreach ($this->origem()->table('GER001')->whereIntegerInRaw('CD_FUNC', $bloco)->get(['CD_FUNC', 'DN_NM', 'EMAIL']) as $p) {
                    $r[(int) $p->CD_FUNC] = ['nome' => trim((string) $p->DN_NM), 'email' => trim((string) $p->EMAIL)];
                }
            }

            return $r;
        } catch (Throwable) {
            return [];
        }
    }

    private function rotuloDePara(?DeParaGrupoIntegra $d): string
    {
        if (! $d) {
            return '';
        }

        return $d->todos ? self::TODOS : ($d->grupo?->doEntra() ? $d->grupo->nome : '');
    }
}
