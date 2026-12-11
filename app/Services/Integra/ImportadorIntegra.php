<?php

namespace App\Services\Integra;

use App\Models\Grupo;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\ImportacaoIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Usuario;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Importa o histórico do Integra da Intranet 4 (só LEITURA) para as tabelas de mesmo nome no portal (config/integra.php),
 * no mesmo molde da importação da Portaria. Vem SÓ a postagem — quem publicou (AUTOR), o texto com as imagens e a data —,
 * o assunto (REP002) e os grupos (REP001_); curtidas, comentários e visualizações da Intranet (REP003–REP005) NÃO vêm
 * (pedido do usuário em 11/12/2026).
 *
 * - Nunca duplica: cada registro mantém o ID da Intranet e o que já está no portal é pulado (REP001_ por ID_POST +
 *   ID_GRUPO). Pode rodar quantas vezes quiser.
 * - Pessoas (CD_FUNC) viram `usuarios.id` pelo De-Para da Intranet (`portaria_de_para_usuarios`, o mesmo da Portaria);
 *   sem De-Para ficam vazias e a tela avisa; ao importar de novo, os já importados ganham só as pessoas que faltavam.
 * - Grupos da Intranet (PRT016) viram o PÚBLICO da postagem no portal (`integra_publicos`) pelo De-Para dos grupos
 *   (`integra_de_para_grupos`: grupo do Entra ID ou "Todos"; o 33 nasce como Todos). Postagem sem nenhum grupo com
 *   De-Para fica SÓ para os moderadores (nem o autor a vê no mural); ligando o grupo e importando de novo (ou "Aplicar nas
 *   postagens"), o público passa a ser o do De-Para.
 * - Datas locais → UTC; MENSAGEM (HTML) vem como está (a tela sanitiza na exibição), menos as imagens COLADAS no texto
 *   (data:image;base64), que viram arquivo compactado no portal e no texto ficam como `images/embutida-HASH.webp`;
 *   rascunhos (STATUS 0) também vêm.
 * - Imagens citadas no HTML (…/intranet4/images/arquivo) são copiadas das pastas da Intranet para o disco privado do
 *   portal (`integra_imagens`), COMPACTADAS ao máximo sem perda visível (CompactacaoImagem); a que não existir só é contada.
 *
 * Roda em ETAPAS curtas (botão da tela), retomando do último ID; trava `integra-importar`.
 */
class ImportadorIntegra
{
    private const TRAVA = 'integra-importar';

    private const MAX_CODIGOS = 300;

    /** Etapas depois das tabelas: público das postagens e cópia das imagens. */
    private const ETAPAS_FINAIS = ['publicos' => 'Público das postagens', 'imagens' => 'Imagens das postagens'];

    /** @var array<int, int>|null CD_FUNC => usuarios.id */
    private ?array $dePara = null;

    public function __construct(private CompactacaoImagem $compactacao) {}

    /** @return array<string, array> */
    public function tabelas(): array
    {
        return config('integra.tabelas', []);
    }

    /** @return array<string, string> etapa => descrição (tabelas + etapas finais) */
    public function etapas(): array
    {
        return array_map(fn ($c) => $c['descricao'], $this->tabelas()) + self::ETAPAS_FINAIS;
    }

    public function origem(): Connection
    {
        return DB::connection(config('integra.conexao_origem', 'intranet'));
    }

    /** @return array{0: bool, 1: string} a Intranet responde e tem as tabelas do Integra? */
    public function testarOrigem(): array
    {
        try {
            $faltando = [];
            foreach ([...array_keys($this->tabelas()), $this->tabelaGrupos()] as $tabela) {
                if (! $this->origem()->getSchemaBuilder()->hasTable($tabela)) {
                    $faltando[] = $tabela;
                }
            }

            return $faltando
                ? [false, 'Conectou na Intranet, mas não encontrou '.implode(', ', $faltando).'.']
                : [true, 'Conexão com a Intranet OK: as tabelas do Integra ('.implode(', ', array_keys($this->tabelas())).') e os grupos ('.$this->tabelaGrupos().') foram encontrados.'];
        } catch (Throwable $e) {
            return [false, 'Não foi possível ler a Intranet: '.$this->mensagemCurta($e)];
        }
    }

    /**
     * Antes de importar: quantos registros há na Intranet e no portal e quais códigos de pessoa ainda não têm De-Para.
     *
     * @return array<string, array{descricao: string, origem: int, portal: int, sem_de_para: array<string, array<int, int>>}>
     */
    public function conferencia(): array
    {
        $dePara = $this->dePara();
        $resultado = [];
        foreach ($this->tabelas() as $tabela => $cfg) {
            $semDePara = [];
            foreach ($cfg['pessoas'] as $campo) {
                $codigos = $this->origem()->table($tabela)
                    ->selectRaw("{$this->origem()->getQueryGrammar()->wrap($campo)} as codigo, count(*) as total")
                    ->whereNotNull($campo)->where($campo, '<>', 0)->groupBy($campo)->get();
                $faltam = [];
                foreach ($codigos as $c) {
                    if (! isset($dePara[(int) $c->codigo])) {
                        $faltam[(int) $c->codigo] = (int) $c->total;
                    }
                }
                arsort($faltam);
                $semDePara[$campo] = $faltam;
            }
            $resultado[$tabela] = [
                'descricao' => $cfg['descricao'],
                'origem' => (int) $this->origem()->table($tabela)->count(),
                'portal' => (int) DB::table($tabela)->count(),
                'sem_de_para' => $semDePara,
            ];
        }

        return $resultado;
    }

    /**
     * Grupos da Intranet usados nas postagens (REP001_ e o texto REP001.ID_GRUPO) entram no De-Para dos grupos, com o
     * nome da PRT016. O 33 nasce como "Todos"; os outros, ligados ao grupo do portal de MESMO nome (sem diferença de
     * maiúsculas), se houver. Não troca o que já existe.
     *
     * @return int quantos grupos novos entraram
     */
    public function prepararGruposDePara(?Usuario $por = null): int
    {
        $ids = $this->origem()->table('REP001_')->distinct()->pluck('ID_GRUPO')->map(fn ($g) => (int) $g)->all();
        foreach ($this->origem()->table('REP001')->whereNotNull('ID_GRUPO')->distinct()->pluck('ID_GRUPO') as $texto) {
            array_push($ids, ...$this->gruposDoTexto($texto));
        }
        $ids = array_values(array_unique(array_filter($ids, fn ($g) => $g > 0)));
        $existentes = DeParaGrupoIntegra::pluck('id_grupo_intranet')->map(fn ($g) => (int) $g)->flip();
        $faltam = array_values(array_filter($ids, fn ($g) => ! isset($existentes[$g])));
        if ($faltam === []) {
            return 0;
        }
        $nomes = [];
        foreach (array_chunk($faltam, 1000) as $bloco) {
            foreach ($this->origem()->table($this->tabelaGrupos())->whereIntegerInRaw('ID_GRUPO', $bloco)->get(['ID_GRUPO', 'DN_GRUPO']) as $g) {
                $nomes[(int) $g->ID_GRUPO] = trim((string) $g->DN_GRUPO);
            }
        }
        // Sugestão inicial: o grupo do ENTRA ID de mesmo nome (só um com esse nome); o administrador confere na planilha.
        $portal = DeParaIntegra::gruposEntra()->get(['id', 'nome'])->groupBy(fn ($g) => mb_strtoupper(trim($g->nome)))
            ->filter(fn ($l) => $l->count() === 1)->map(fn ($l) => (int) $l->first()->id)->all();
        $todos = (int) config('integra.grupo_todos_intranet', 33);
        foreach ($faltam as $id) {
            $nome = $nomes[$id] ?? null;
            DeParaGrupoIntegra::create([
                'id_grupo_intranet' => $id,
                'nome_intranet' => $nome !== null ? mb_substr($nome, 0, 150) : null,
                'todos' => $id === $todos,
                'grupo_id' => $id === $todos ? null : ($portal[mb_strtoupper((string) $nome)] ?? null),
                'criado_por_id' => $por?->id,
            ]);
        }

        return count($faltam);
    }

    /** Liga um grupo da Intranet a um grupo do ENTRA ID, a "Todos" ou a nada (só moderadores). */
    public function definirDeParaGrupo(int $idGrupoIntranet, ?int $grupoId, bool $todos, ?Usuario $por = null): DeParaGrupoIntegra
    {
        if (! $todos && $grupoId !== null && ! DeParaIntegra::gruposEntra()->whereKey($grupoId)->exists()) {
            throw ValidationException::withMessages(['destino' => 'Escolha um grupo do Entra ID ativo.']);
        }
        $item = DeParaGrupoIntegra::firstOrNew(['id_grupo_intranet' => $idGrupoIntranet]);
        $item->fill(['grupo_id' => $todos ? null : $grupoId, 'todos' => $todos]);
        $item->criado_por_id ??= $por?->id;
        $item->save();

        return $item;
    }

    /** @return array<int, int> CD_FUNC => usuarios.id */
    public function dePara(): array
    {
        return $this->dePara ??= DeParaUsuarioPortaria::query()->pluck('usuario_id', 'cd_func')
            ->mapWithKeys(fn ($u, $c) => [(int) $c => (int) $u])->all();
    }

    public function emAndamento(): ?ImportacaoIntegra
    {
        return ImportacaoIntegra::where('situacao', 'executando')->latest('iniciado_em')->latest('id')->first();
    }

    /** Abre uma importação (ou devolve a que está em andamento). */
    public function iniciar(?Usuario $por = null): ImportacaoIntegra
    {
        if ($andamento = $this->emAndamento()) {
            return $andamento;
        }
        if ($this->dePara() === []) {
            throw new RuntimeException('O De-Para das pessoas está vazio: carregue-o em Segurança › Importar Portaria (é o mesmo da Intranet) antes de importar.');
        }
        [$ok, $mensagem] = $this->testarOrigem();
        if (! $ok) {
            throw new RuntimeException($mensagem);
        }
        $this->prepararGruposDePara($por);
        $progresso = [];
        foreach (array_keys($this->etapas()) as $etapa) {
            $progresso[$etapa] = ['ultimo_id' => 0, 'lidos' => 0, 'novos' => 0, 'ja_existiam' => 0, 'completados' => 0,
                'duplicados' => 0, 'sem_de_para' => 0, 'faltando' => 0, 'codigos' => [], 'terminou' => false];
        }

        return ImportacaoIntegra::create([
            'situacao' => 'executando',
            'tabela_atual' => array_key_first($progresso),
            'progresso' => $progresso,
            'usuario_id' => $por?->id,
            'iniciado_em' => now(),
            'sinal_em' => now(),
        ]);
    }

    /** Continua de onde parou por no máximo $segundos (a tela chama de novo até terminar). */
    public function continuar(ImportacaoIntegra $registro, int $segundos): ImportacaoIntegra
    {
        if ($registro->situacao !== 'executando') {
            return $registro;
        }
        $trava = Cache::lock(self::TRAVA, $segundos + 120);
        if (! $trava->get()) {
            return $registro->fresh();
        }
        try {
            $limite = microtime(true) + $segundos;
            $progresso = $registro->progresso;
            do {
                $etapa = $registro->tabela_atual;
                if ($etapa === null) {
                    break;
                }
                $terminou = match ($etapa) {
                    'publicos' => $this->loteDePublicos($progresso[$etapa]),
                    'imagens' => $this->loteDeImagens($progresso[$etapa]),
                    'REP001_' => $this->loteDeGrupos($progresso[$etapa]),
                    default => $this->processarLote($etapa, $progresso[$etapa]),
                };
                if ($terminou) {
                    $progresso[$etapa]['terminou'] = true;
                    $registro->tabela_atual = $this->proximaEtapa($etapa);
                }
                $registro->progresso = $progresso;
                $registro->sinal_em = now();
                $registro->save();
            } while (microtime(true) < $limite);

            if ($registro->tabela_atual === null) {
                $registro->fill(['situacao' => 'sucesso', 'concluido_em' => now(), 'mensagem' => $this->resumo($progresso)])->save();
            }
        } catch (Throwable $e) {
            report($e);
            $registro->fill(['situacao' => 'erro', 'concluido_em' => now(),
                'mensagem' => 'A importação parou com erro em '.($registro->tabela_atual ?? '-').': '.$this->mensagemCurta($e)
                    .' O que já foi importado ficou gravado; ao importar de novo, continua sem duplicar.'])->save();
        } finally {
            $trava->release();
        }

        return $registro;
    }

    private function proximaEtapa(string $atual): ?string
    {
        $chaves = array_keys($this->etapas());
        $i = array_search($atual, $chaves, true);

        return $chaves[$i + 1] ?? null;
    }

    /** Tabela com chave própria (REP002, REP001): lê um lote a partir do último ID. */
    private function processarLote(string $tabela, array &$p): bool
    {
        $cfg = $this->tabelas()[$tabela];
        $chave = $cfg['chave'];
        $lidas = $this->origem()->table($tabela)->select($cfg['colunas'])
            ->where($chave, '>', (int) $p['ultimo_id'])->orderBy($chave)->limit($cfg['lote'])->get();
        if ($lidas->isEmpty()) {
            return true;
        }
        $linhas = [];
        foreach ($lidas as $lida) {
            $linhas[] = $this->converter($cfg, (array) $lida, $p);
        }
        $ids = array_map(fn ($l) => (int) $l[$chave], $linhas);
        $existentes = DB::table($tabela)->whereIntegerInRaw($chave, $ids)->get([$chave, ...$cfg['pessoas']])
            ->keyBy(fn ($r) => (int) $r->{$chave});

        $novas = [];
        foreach ($linhas as $linha) {
            if ($atual = $existentes->get((int) $linha[$chave])) {
                $p['ja_existiam']++;
                $this->completarPessoas($tabela, $cfg, $atual, $linha, $p);
            } else {
                if ($tabela === 'REP001') {
                    $linha['MENSAGEM'] = $this->extrairImagensColadas((string) $linha['MENSAGEM'], (int) $linha['ID_POST'], $p);
                }
                $novas[] = $linha;
            }
        }
        $gravadas = $this->inserir($tabela, $novas, $p, identidade: true);
        if ($tabela === 'REP001') {
            $this->criarDadosDoPortal($ids);
        }

        $p['lidos'] += count($linhas);
        $p['novos'] += $gravadas;
        $p['ultimo_id'] = max($ids);

        return $lidas->count() < $cfg['lote'];
    }

    /** REP001_ (sem chave): um lote de POSTAGENS, com todas as linhas de cada uma; pula o par já existente. */
    private function loteDeGrupos(array &$p): bool
    {
        $cfg = $this->tabelas()['REP001_'];
        $posts = $this->origem()->table('REP001_')->where('ID_POST', '>', (int) $p['ultimo_id'])
            ->distinct()->orderBy('ID_POST')->limit($cfg['lote'])->pluck('ID_POST')->map(fn ($i) => (int) $i)->all();
        if ($posts === []) {
            return true;
        }
        $linhas = $this->origem()->table('REP001_')->whereIntegerInRaw('ID_POST', $posts)->get(['ID_POST', 'ID_GRUPO']);
        $usados = DB::table('REP001_')->whereIntegerInRaw('ID_POST', $posts)->get(['ID_POST', 'ID_GRUPO'])
            ->mapWithKeys(fn ($r) => [((int) $r->ID_POST).'|'.((int) $r->ID_GRUPO) => true])->all();
        $novas = [];
        foreach ($linhas as $l) {
            $k = ((int) $l->ID_POST).'|'.((int) $l->ID_GRUPO);
            if (isset($usados[$k])) {
                $p['ja_existiam']++;

                continue;
            }
            $usados[$k] = true;
            $novas[] = ['ID_POST' => (int) $l->ID_POST, 'ID_GRUPO' => (int) $l->ID_GRUPO];
        }
        $p['novos'] += $this->inserir('REP001_', $novas, $p, identidade: false);
        $p['lidos'] += $linhas->count();
        $p['ultimo_id'] = max($posts);

        return count($posts) < $cfg['lote'];
    }

    /**
     * Público no portal das postagens vindas da Intranet: grupos da REP001_ + os do texto REP001.ID_GRUPO, pelo De-Para
     * dos grupos (só grupos do Entra ID). O público das NÃO editadas no portal fica exatamente o do De-Para (regra única
     * DeParaIntegra::recalcularPublicos); as editadas no portal ficam como estão.
     */
    private function loteDePublicos(array &$p): bool
    {
        $lote = 500;
        $posts = PostagemPortal::query()->where('origem', 'intranet')->where('id_post', '>', (int) $p['ultimo_id'])
            ->orderBy('id_post')->limit($lote)->get(['id_post', 'editado_em']);
        if ($posts->isEmpty()) {
            return true;
        }
        $ids = $posts->whereNull('editado_em')->pluck('id_post')->map(fn ($i) => (int) $i)->values()->all();
        $r = app(DeParaIntegra::class)->recalcularPublicos($ids, substituir: true);
        $p['lidos'] += $posts->count();
        $p['novos'] += $r['novos'];
        $p['sem_de_para'] += $r['sem_de_para'];
        $p['ultimo_id'] = (int) $posts->max('id_post');

        return $posts->count() < $lote;
    }

    /** Copia as imagens citadas no HTML das postagens vindas da Intranet (uma vez cada arquivo). */
    private function loteDeImagens(array &$p): bool
    {
        $lote = 50;
        $posts = Postagem::query()->whereIn('ID_POST', PostagemPortal::query()->select('id_post')->where('origem', 'intranet'))
            ->where('ID_POST', '>', (int) $p['ultimo_id'])->orderBy('ID_POST')->limit($lote)->get(['ID_POST', 'MENSAGEM']);
        if ($posts->isEmpty()) {
            return true;
        }
        $disco = Storage::disk(config('integra.disco', 'local'));
        $pastas = array_map(fn ($pasta) => rtrim((string) $pasta, '\\/'), (array) config('integra.pastas_imagens_origem', []));
        foreach ($posts as $post) {
            foreach ($this->imagensDoHtml((string) $post->MENSAGEM) as $nome) {
                $p['lidos']++;
                if (ImagemIntegra::query()->where('origem', 'intranet')->where('nome_original', $nome)->exists()) {
                    $p['ja_existiam']++;

                    continue;
                }
                // Procura nas pastas da Intranet 4 e do Integra antigo; só copia o que é de fato uma imagem.
                $arquivo = collect($pastas)->map(fn ($pasta) => $pasta.DIRECTORY_SEPARATOR.$nome)->first(fn ($c) => is_file($c));
                if ($arquivo === null || @getimagesize($arquivo) === false) {
                    $p['faltando']++;

                    continue;
                }
                // Compactada ao máximo sem perda visível; o nome da Intranet fica em nome_original (é ele que o HTML cita).
                $bytes = (string) file_get_contents($arquivo);
                $img = $this->compactacao->compactar($bytes);
                $destino = $this->caminhoNoDisco(pathinfo($nome, PATHINFO_FILENAME), $img['compactada'] ? $img['extensao'] : pathinfo($nome, PATHINFO_EXTENSION));
                $disco->put($destino, $img['conteudo']);
                ImagemIntegra::create(['id_post' => (int) $post->ID_POST, 'arquivo' => $destino, 'nome_original' => $nome,
                    'tipo' => $img['compactada'] ? $img['tipo'] : $this->tipoImagem($nome), 'tamanho' => strlen($img['conteudo']),
                    'origem' => 'intranet', 'enviado_em' => now()]);
                $p['novos']++;
                $p['bytes_antes'] = ($p['bytes_antes'] ?? 0) + strlen($bytes);
                $p['bytes_depois'] = ($p['bytes_depois'] ?? 0) + strlen($img['conteudo']);
            }
        }
        $p['ultimo_id'] = (int) $posts->max('ID_POST');

        return $posts->count() < $lote;
    }

    /**
     * Nomes dos arquivos de imagem da Intranet 4 citados no HTML (src/href com …/intranet4/images/ ou images/). Só o
     * nome do arquivo, sem pastas (nada de "..").
     *
     * @return list<string>
     */
    public function imagensDoHtml(string $html): array
    {
        preg_match_all('~(?:src|href)\s*=\s*["\']([^"\']+)["\']~i', $html, $m);
        $nomes = [];
        foreach ($m[1] as $url) {
            if ($nome = HtmlPostagem::nomeImagemIntranet($url)) {
                $nomes[$nome] = true;
            }
        }

        return array_keys($nomes);
    }

    /**
     * Imagens COLADAS no texto (src="data:image/...;base64,..."; o Summernote da Intranet gravava assim, vários MB por
     * postagem): cada uma vira um arquivo compactado no portal (`integra_imagens`, origem intranet, uma vez por conteúdo)
     * e o texto passa a citar `images/embutida-HASH.ext`, que a exibição troca pelo endereço da imagem no portal
     * (HtmlPostagem). Imagem que não abre fica como estava.
     */
    private function extrairImagensColadas(string $html, int $idPost, array &$p): string
    {
        if (stripos($html, 'data:image/') === false) {
            return $html;
        }

        $novo = preg_replace_callback('~(["\'])\s*data:image/[a-z0-9.+-]++;base64,([a-z0-9+/=\s]++)\1~i', function ($m) use ($idPost, &$p) {
            $bytes = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
            if ($bytes === false || @getimagesizefromstring($bytes) === false) {
                return $m[0];
            }
            $img = $this->compactacao->compactar($bytes);
            $nome = 'embutida-'.substr(hash('sha256', $bytes), 0, 24).'.'.$img['extensao'];
            if (! ImagemIntegra::query()->where('origem', 'intranet')->where('nome_original', $nome)->exists()) {
                $destino = $this->caminhoNoDisco(pathinfo($nome, PATHINFO_FILENAME), $img['extensao']);
                Storage::disk(config('integra.disco', 'local'))->put($destino, $img['conteudo']);
                ImagemIntegra::create(['id_post' => $idPost, 'arquivo' => $destino, 'nome_original' => $nome, 'tipo' => $img['tipo'],
                    'tamanho' => strlen($img['conteudo']), 'origem' => 'intranet', 'enviado_em' => now()]);
                $p['imagens_coladas'] = ($p['imagens_coladas'] ?? 0) + 1;
                $p['bytes_antes'] = ($p['bytes_antes'] ?? 0) + strlen($bytes);
                $p['bytes_depois'] = ($p['bytes_depois'] ?? 0) + strlen($img['conteudo']);
            }

            return $m[1].'images/'.$nome.$m[1];
        }, $html);

        return $novo ?? $html; // erro do PCRE (texto enorme): fica como veio, nunca vazio
    }

    private function caminhoNoDisco(string $nome, string $extensao): string
    {
        return trim((string) config('integra.pasta', 'integra'), '/').'/intranet/'.$nome.'.'.strtolower($extensao);
    }

    /** Dados do portal (1 para 1) das postagens importadas que ainda não têm. */
    private function criarDadosDoPortal(array $ids): void
    {
        $ja = PostagemPortal::query()->whereIntegerInRaw('id_post', $ids)->pluck('id_post')->map(fn ($i) => (int) $i)->flip();
        $novos = [];
        foreach (Postagem::query()->whereIntegerInRaw('ID_POST', $ids)->get(['ID_POST', 'STATUS', 'DT_POST']) as $post) {
            if (isset($ja[(int) $post->ID_POST])) {
                continue;
            }
            $novos[] = ['id_post' => (int) $post->ID_POST, 'origem' => 'intranet', 'avisar_email' => false,
                'publicado_em' => (int) $post->STATUS === Postagem::PUBLICADA ? $post->DT_POST?->format(DB::getQueryGrammar()->getDateFormat()) : null];
        }
        foreach (array_chunk($novos, 300) as $bloco) {
            PostagemPortal::insert($bloco);
        }
    }

    /** Linha da Intranet no formato do portal: pessoas pelo De-Para e datas em UTC. */
    private function converter(array $cfg, array $linha, array &$p): array
    {
        $dePara = $this->dePara();
        $semPessoa = false;
        foreach ($cfg['pessoas'] as $campo) {
            $codigo = $linha[$campo];
            if ($codigo === null || $codigo === '' || (int) $codigo === 0) {
                $linha[$campo] = null;

                continue;
            }
            $codigo = (int) $codigo;
            if (isset($dePara[$codigo])) {
                $linha[$campo] = $dePara[$codigo];
            } else {
                $linha[$campo] = null;
                $semPessoa = true;
                $codigos = &$p['codigos'][$campo];
                $codigos ??= [];
                if (isset($codigos[$codigo]) || count($codigos) < self::MAX_CODIGOS) {
                    $codigos[$codigo] = ($codigos[$codigo] ?? 0) + 1;
                }
                unset($codigos);
            }
        }
        if ($semPessoa) {
            $p['sem_de_para']++;
        }
        foreach ($cfg['datas'] as $campo) {
            $linha[$campo] = $this->dataUtc($linha[$campo], $p);
        }
        // Campos inteiros vindos como texto na Intranet ('' ou lixo): vazio no portal, nunca 0 inventado.
        foreach ($cfg['inteiros'] ?? [] as $campo) {
            $valor = is_string($linha[$campo]) ? trim($linha[$campo]) : $linha[$campo];
            $linha[$campo] = $valor === null || $valor === '' || ! is_numeric($valor) ? null : (int) $valor;
        }
        foreach ($linha as $campo => $valor) {
            if (is_resource($valor)) {
                $linha[$campo] = stream_get_contents($valor);
            }
        }

        return $linha;
    }

    /** Já importado: ganha só as pessoas que estavam vazias e que o De-Para passou a ter. */
    private function completarPessoas(string $tabela, array $cfg, object $atual, array $linha, array &$p): void
    {
        $mudar = [];
        foreach ($cfg['pessoas'] as $campo) {
            if ((int) ($atual->{$campo} ?? 0) === 0 && (int) ($linha[$campo] ?? 0) > 0) {
                $mudar[$campo] = (int) $linha[$campo];
            }
        }
        if ($mudar) {
            DB::table($tabela)->where($cfg['chave'], (int) $atual->{$cfg['chave']})->update($mudar);
            $p['completados']++;
        }
    }

    /** Grava mantendo o ID da Intranet (IDENTITY_INSERT no SQL Server), em blocos dentro do limite de parâmetros. */
    private function inserir(string $tabela, array $linhas, array &$p, bool $identidade): int
    {
        if ($linhas === []) {
            return 0;
        }
        // Postagens: blocos pequenos (o HTML pode trazer imagens coladas dentro do texto, de vários MB).
        $porBloco = $tabela === 'REP001' ? 5 : max(1, intdiv(2000, count($linhas[0])));
        $sqlsrv = $identidade && DB::getDriverName() === 'sqlsrv';
        $gravadas = 0;
        if ($sqlsrv) {
            DB::unprepared("SET IDENTITY_INSERT [{$tabela}] ON");
        }
        try {
            foreach (array_chunk($linhas, $porBloco) as $bloco) {
                try {
                    DB::table($tabela)->insert($bloco);
                    $gravadas += count($bloco);
                } catch (QueryException $e) {
                    if (! $this->chaveRepetida($e)) {
                        throw $e;
                    }
                    foreach ($bloco as $linha) {
                        try {
                            DB::table($tabela)->insert($linha);
                            $gravadas++;
                        } catch (QueryException $e) {
                            if (! $this->chaveRepetida($e)) {
                                throw $e;
                            }
                            $p['duplicados']++;
                        }
                    }
                }
            }
        } finally {
            if ($sqlsrv) {
                DB::unprepared("SET IDENTITY_INSERT [{$tabela}] OFF");
            }
        }

        return $gravadas;
    }

    private function chaveRepetida(QueryException $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        return in_array((int) ($e->errorInfo[1] ?? 0), [2627, 2601], true)
            || str_contains($e->getMessage(), 'Violation of PRIMARY KEY constraint')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }

    /** "12, 33" → [12, 33] (texto REP001.ID_GRUPO da Intranet). @return list<int> */
    private function gruposDoTexto(mixed $texto): array
    {
        preg_match_all('/\d+/', (string) $texto, $m);

        return array_values(array_filter(array_map('intval', $m[0]), fn ($g) => $g > 0));
    }

    private function tabelaGrupos(): string
    {
        return (string) config('integra.tabela_grupos_origem', 'PRT016');
    }

    private function tipoImagem(string $nome): string
    {
        return match (strtolower(pathinfo($nome, PATHINFO_EXTENSION))) {
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp',
            default => 'image/jpeg',
        };
    }

    private function resumo(array $progresso): string
    {
        $n = fn (int $v) => number_format($v, 0, ',', '.');
        $tabelas = array_intersect_key($progresso, $this->tabelas());
        $soma = fn (string $c) => array_sum(array_map(fn ($t) => (int) ($t[$c] ?? 0), $tabelas));
        $partes = [$n($soma('novos')).' registros importados', $n($soma('ja_existiam')).' já estavam no portal (não duplicados)'];
        if ($soma('completados')) {
            $partes[] = $n($soma('completados')).' já importados ganharam a pessoa pelo De-Para';
        }
        $partes[] = $n((int) ($progresso['publicos']['novos'] ?? 0)).' públicos de postagem ligados aos grupos do portal';
        $partes[] = $n((int) ($progresso['imagens']['novos'] ?? 0)).' imagens copiadas';
        if ($coladas = (int) ($progresso['REP001']['imagens_coladas'] ?? 0)) {
            $partes[] = $n($coladas).' imagens coladas no texto viraram arquivo';
        }
        $antes = (int) ($progresso['imagens']['bytes_antes'] ?? 0) + (int) ($progresso['REP001']['bytes_antes'] ?? 0);
        $depois = (int) ($progresso['imagens']['bytes_depois'] ?? 0) + (int) ($progresso['REP001']['bytes_depois'] ?? 0);
        if ($antes > 0) {
            $mb = fn (int $b) => number_format($b / 1048576, 1, ',', '.').' MB';
            $partes[] = 'imagens compactadas de '.$mb($antes).' para '.$mb($depois).' ('.round(100 - $depois * 100 / $antes).'% menores)';
        }
        if ($faltando = (int) ($progresso['imagens']['faltando'] ?? 0)) {
            $partes[] = $n($faltando).' imagens citadas não estavam nas pastas da Intranet (ou não eram imagem)';
        }
        if ($datas = $soma('datas_invalidas')) {
            $partes[] = $n($datas).' datas inválidas no histórico ficaram vazias';
        }
        if ($soma('sem_de_para')) {
            $partes[] = 'ATENÇÃO: '.$n($soma('sem_de_para')).' registros com pessoa sem De-Para ficaram sem a pessoa — inclua os códigos no De-Para e importe de novo';
        }
        if ($semGrupo = (int) ($progresso['publicos']['sem_de_para'] ?? 0)) {
            $partes[] = 'ATENÇÃO: '.$n($semGrupo).' postagens têm grupo da Intranet sem De-Para (sem nenhum grupo ligado, a postagem fica só para os moderadores até o grupo ser ligado e a importação rodar de novo)';
        }

        return 'Importação concluída: '.implode('; ', $partes).'.';
    }

    private function dataUtc(mixed $valor, ?array &$p = null): ?string
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }
        try {
            $data = Carbon::parse((string) $valor, config('integra.fuso_origem', 'America/Sao_Paulo'));
        } catch (Throwable) {
            // Data que não é data no histórico: fica vazia (contada), a importação não para.
            if ($p !== null) {
                $p['datas_invalidas'] = ($p['datas_invalidas'] ?? 0) + 1;
            }

            return null;
        }
        if ($data->year > 1900) {
            $data = $data->utc();
        }

        return $data->format(DB::getQueryGrammar()->getDateFormat());
    }

    private function mensagemCurta(Throwable $e): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 400, '…');
    }
}
