<?php

namespace App\Services\Biblioteca;

use App\Models\Biblioteca\Autor;
use App\Models\Biblioteca\Categoria;
use App\Models\Biblioteca\Doador;
use App\Models\Biblioteca\Editora;
use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use App\Models\Biblioteca\Localizacao;
use App\Models\Portaria\DeParaUsuarioPortaria;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Importa a biblioteca da Intranet antiga (INTRANET.dbo.INF_BIBLI_*, só LEITURA) para as tabelas novas
 * `biblioteca_*` (pedido do usuário em 14/12/2026). Regras, no molde da importação da Portaria:
 * - nunca duplica: cadastros de apoio pelo código antigo (`intranet_id`), livros pelo número (`codigo` = CD_LIVRO),
 *   empréstimos pelo CD_MOVIMENTO; importar de novo só traz o que falta;
 * - pessoas (CD_FUNC da Intranet) viram `usuarios.id` pelo MESMO De-Para da Portaria e do Integra
 *   (`portaria_de_para_usuarios`); sem De-Para o empréstimo guarda o código antigo e mostra "Intranet nº …";
 * - datas locais da Intranet → UTC; NR_ATRASO da Intranet = dias abonados ("desconto de dias"); CD_STS A/P = em
 *   aberto (P = prorrogado), I = devolvido; dois empréstimos em aberto do MESMO livro = o mais antigo é encerrado na
 *   data do mais novo (o livro só pode estar com uma pessoa);
 * - capas: `{CD_LIVRO}.jpg` (ou png/gif) da pasta antiga `biblioteca.pasta_capas_origem`, compactadas; livro sem capa
 *   pode ter a capa buscada na web (etapa opcional, "web").
 * Roda em ETAPAS curtas (botão da tela ou o comando `biblioteca:importar`), retomando do último código lido.
 */
class ImportadorBiblioteca
{
    public const TRAVA = 'biblioteca-importar';

    private const ESTADO = 'biblioteca.importacao.estado';

    /** Tabela antiga => [classe nova, coluna do código]. */
    public const APOIO = [
        'INF_BIBLI_AUTOR' => [Autor::class, 'CD_AUTOR'],
        'INF_BIBLI_EDITORA' => [Editora::class, 'CD_EDITORA'],
        'INF_BIBLI_CATEGORIA' => [Categoria::class, 'CD_CATEGORIA'],
        'INF_BIBLI_CAMINHO' => [Localizacao::class, 'CD_CAMINHO'],
        'INF_BIBLI_DOADOR' => [Doador::class, 'CD_DOADOR'],
    ];

    public const ETAPAS = ['apoio' => 'Autores, editoras, categorias, localizações e doadores', 'livros' => 'Livros',
        'emprestimos' => 'Empréstimos', 'capas' => 'Capas da Intranet', 'web' => 'Capas buscadas na web', 'fim' => 'Concluído'];

    private const LOTE = 200;

    /** @var array<int, int>|null */
    private ?array $dePara = null;

    public function __construct(private readonly GestaoBiblioteca $gestao, private readonly BuscaAcervo $busca) {}

    public function origem(): Connection
    {
        return DB::connection(config('biblioteca.conexao_origem', 'intranet'));
    }

    /** @return array{0: bool, 1: string} */
    public function testarOrigem(): array
    {
        try {
            $faltando = [];
            foreach ([...array_keys(self::APOIO), 'INF_BIBLI_LIVRO', 'INF_BIBLI_MOVIMENTO'] as $t) {
                if (! $this->origem()->getSchemaBuilder()->hasTable($t)) {
                    $faltando[] = $t;
                }
            }

            return $faltando ? [false, 'Conectou na Intranet, mas não encontrou: '.implode(', ', $faltando).'.']
                : [true, 'Conexão com a Intranet OK: as 7 tabelas da biblioteca foram encontradas.'];
        } catch (Throwable $e) {
            return [false, 'Não foi possível ler a Intranet: '.Str::limit($e->getMessage(), 200)];
        }
    }

    /** Quantos registros há na Intranet e no portal (antes de importar). @return array<string, array{origem: int|string, portal: int}> */
    public function conferencia(): array
    {
        $contar = function (string $tabela) {
            try {
                return (int) $this->origem()->table($tabela)->count();
            } catch (Throwable) {
                return '—';
            }
        };
        $r = [];
        foreach (self::APOIO as $tabela => [$classe]) {
            $r[$tabela] = ['origem' => $contar($tabela), 'portal' => (int) $classe::query()->whereNotNull('intranet_id')->count()];
        }
        $r['INF_BIBLI_LIVRO'] = ['origem' => $contar('INF_BIBLI_LIVRO'), 'portal' => (int) Livro::query()->where('origem', 'intranet')->count()];
        $r['INF_BIBLI_MOVIMENTO'] = ['origem' => $contar('INF_BIBLI_MOVIMENTO'), 'portal' => (int) Emprestimo::query()->whereNotNull('intranet_id')->count()];
        $r['Capas (pasta)'] = ['origem' => count($this->arquivosDeCapa()), 'portal' => (int) Livro::query()->where('capa_origem', 'intranet')->count()];

        return $r;
    }

    /** Começa (ou retoma) a importação. @return array<string, mixed> estado */
    public function iniciar(bool $buscarNaWeb = true): array
    {
        $estado = $this->estado();
        if ($estado && $estado['etapa'] !== 'fim') {
            return $estado;
        }
        $estado = ['etapa' => 'apoio', 'cursor' => 0, 'tabela' => 0, 'web' => $buscarNaWeb, 'iniciado_em' => now()->toIso8601String(),
            'contagem' => ['apoio' => 0, 'livros' => 0, 'livros_existentes' => 0, 'emprestimos' => 0, 'emprestimos_existentes' => 0,
                'sem_de_para' => 0, 'sem_livro' => 0, 'abertos_encerrados' => 0, 'capas' => 0, 'capas_faltando' => 0, 'web' => 0, 'web_sem' => 0],
            'codigos_sem_de_para' => [], 'erros' => []];
        $this->guardar($estado);

        return $estado;
    }

    /** @return array<string, mixed>|null */
    public function estado(): ?array
    {
        return Cache::get(self::ESTADO);
    }

    public function limpar(): void
    {
        Cache::forget(self::ESTADO);
    }

    /** Uma etapa de até `segundos`. @return array<string, mixed> estado */
    public function continuar(int $segundos): array
    {
        $trava = Cache::lock(self::TRAVA, $segundos + 30);
        if (! $trava->get()) {
            throw new RuntimeException('A importação já está rodando em outra janela. Aguarde.');
        }
        try {
            $estado = $this->estado() ?? $this->iniciar();
            $fim = microtime(true) + $segundos;
            while ($estado['etapa'] !== 'fim' && microtime(true) < $fim) {
                $estado = match ($estado['etapa']) {
                    'apoio' => $this->etapaApoio($estado),
                    'livros' => $this->etapaLivros($estado),
                    'emprestimos' => $this->etapaEmprestimos($estado),
                    'capas' => $this->etapaCapas($estado),
                    'web' => $this->etapaWeb($estado, $fim),
                };
                $this->guardar($estado);
            }
            $this->busca->esquecer();

            return $estado;
        } finally {
            $trava->release();
        }
    }

    // ---------------------------------------------------------------------------------------------------- etapas

    private function etapaApoio(array $e): array
    {
        $tabelas = array_keys(self::APOIO);
        $tabela = $tabelas[$e['tabela']] ?? null;
        if ($tabela === null) {
            return $this->proxima($e, 'livros');
        }
        [$classe, $chave] = self::APOIO[$tabela];
        $linhas = $this->origem()->table($tabela)->where($chave, '>', (int) $e['cursor'])->orderBy($chave)->limit(self::LOTE)->get();
        if ($linhas->isEmpty()) {
            $e['tabela']++;
            $e['cursor'] = 0;

            return $e;
        }
        $existentes = $classe::query()->whereIntegerInRaw('intranet_id', $linhas->map(fn ($l) => (int) $this->campo($l, $chave))->all())
            ->pluck('intranet_id')->map(fn ($v) => (int) $v)->flip();
        foreach ($linhas as $l) {
            $codigo = (int) $this->campo($l, $chave);
            $e['cursor'] = $codigo;
            if (isset($existentes[$codigo])) {
                continue;
            }
            $nome = trim((string) $this->campo($l, 'DN_NOME'));
            $classe::create(['nome' => Str::limit($nome !== '' ? $nome : 'Sem nome ('.$codigo.')', 200, ''), 'intranet_id' => $codigo, 'ativo' => true]);
            $e['contagem']['apoio']++;
        }

        return $e;
    }

    private function etapaLivros(array $e): array
    {
        $linhas = $this->origem()->table('INF_BIBLI_LIVRO')->where('CD_LIVRO', '>', (int) $e['cursor'])->orderBy('CD_LIVRO')->limit(self::LOTE)->get();
        if ($linhas->isEmpty()) {
            return $this->proxima($e, 'emprestimos');
        }
        $mapas = [];
        foreach (self::APOIO as [$classe]) {
            $mapas[$classe] = $classe::query()->whereNotNull('intranet_id')->pluck('id', 'intranet_id')->mapWithKeys(fn ($id, $c) => [(int) $c => (int) $id])->all();
        }
        $codigos = $linhas->map(fn ($l) => (int) $this->campo($l, 'CD_LIVRO'))->all();
        $existentes = Livro::query()->whereIntegerInRaw('codigo', $codigos)->pluck('codigo')->map(fn ($v) => (int) $v)->flip();
        $dePara = $this->dePara();

        foreach ($linhas as $l) {
            $codigo = (int) $this->campo($l, 'CD_LIVRO');
            $e['cursor'] = $codigo;
            if ($codigo <= 0) {
                continue;
            }
            if (isset($existentes[$codigo])) {
                $e['contagem']['livros_existentes']++;

                continue;
            }
            $status = trim((string) $this->campo($l, 'DN_STATUS'));
            $statusNormal = Str::upper(Str::ascii($status));
            $noAcervo = $statusNormal === '' || in_array($statusNormal, ['DISPONIVEL', 'ATIVO'], true) || str_contains($statusNormal, 'EMPREST')
                || str_contains($statusNormal, 'RESERV');
            $cdFunc = (int) $this->campo($l, 'CD_FUNC');
            $livro = new Livro([
                'codigo' => $codigo,
                'titulo' => Str::limit(trim((string) $this->campo($l, 'DN_TITULO')) ?: 'Sem título ('.$codigo.')', 300, ''),
                'autor_id' => $mapas[Autor::class][(int) $this->campo($l, 'CD_AUTOR')] ?? null,
                'editora_id' => $mapas[Editora::class][(int) $this->campo($l, 'CD_EDITORA')] ?? null,
                'categoria_id' => $mapas[Categoria::class][(int) $this->campo($l, 'CD_CATEGORIA')] ?? null,
                'localizacao_id' => $mapas[Localizacao::class][(int) $this->campo($l, 'CD_CAMINHO')] ?? null,
                'doador_id' => $mapas[Doador::class][(int) $this->campo($l, 'CD_DOADOR')] ?? null,
                'sinopse' => ($s = trim((string) $this->campo($l, 'DN_BRIEFING'))) !== '' ? Str::limit($s, 8000, '') : null,
                'ativo' => $noAcervo,
                'motivo_indisponivel' => $noAcervo ? null : Str::limit($status, 200, ''),
                'situacao_intranet' => $status !== '' ? Str::limit($status, 50, '') : null,
                'origem' => 'intranet',
                'cadastrado_em' => $this->dataUtc($this->campo($l, 'DT_IMPL')),
            ]);
            $livro->criado_por_id = $dePara[$cdFunc] ?? null;
            $livro->save();
            $e['contagem']['livros']++;
        }

        return $e;
    }

    private function etapaEmprestimos(array $e): array
    {
        $linhas = $this->origem()->table('INF_BIBLI_MOVIMENTO')->where('CD_MOVIMENTO', '>', (int) $e['cursor'])->orderBy('CD_MOVIMENTO')->limit(self::LOTE)->get();
        if ($linhas->isEmpty()) {
            $e['contagem']['abertos_encerrados'] += $this->encerrarAbertosRepetidos();

            return $this->proxima($e, 'capas');
        }
        $ids = $linhas->map(fn ($l) => (int) $this->campo($l, 'CD_MOVIMENTO'))->all();
        $existentes = Emprestimo::query()->whereIntegerInRaw('intranet_id', $ids)->pluck('intranet_id')->map(fn ($v) => (int) $v)->flip();
        $livros = Livro::query()->whereIntegerInRaw('codigo', $linhas->map(fn ($l) => (int) $this->campo($l, 'CD_LIVRO'))->unique()->all())
            ->pluck('id', 'codigo')->mapWithKeys(fn ($id, $c) => [(int) $c => (int) $id])->all();
        $dePara = $this->dePara();

        foreach ($linhas as $l) {
            $id = (int) $this->campo($l, 'CD_MOVIMENTO');
            $e['cursor'] = $id;
            if (isset($existentes[$id])) {
                $e['contagem']['emprestimos_existentes']++;

                continue;
            }
            $livroId = $livros[(int) $this->campo($l, 'CD_LIVRO')] ?? null;
            $saida = $this->dataUtc($this->campo($l, 'DT_SAIDA')) ?? $this->dataUtc($this->campo($l, 'DT_IMPL'));
            if ($livroId === null || $saida === null) {
                $e['contagem']['sem_livro']++;

                continue;
            }
            $cdFunc = (int) $this->campo($l, 'CD_FUNC');
            $usuarioId = $dePara[$cdFunc] ?? null;
            if ($usuarioId === null && $cdFunc > 0) {
                $e['contagem']['sem_de_para']++;
                $e['codigos_sem_de_para'][$cdFunc] = ($e['codigos_sem_de_para'][$cdFunc] ?? 0) + 1;
            }
            $sts = Str::upper(trim((string) $this->campo($l, 'CD_STS')));
            $devolucao = $this->dataUtc($this->campo($l, 'DT_DEVOLUCAO'));
            $aberto = in_array($sts, ['A', 'P'], true) && $devolucao === null;
            if (! $aberto && $devolucao === null) {
                $devolucao = $this->dataUtc($this->campo($l, 'DT_IMPL')) ?? $saida; // devolvido sem a data: a última alteração
            }
            $prevista = $this->dataLocal($this->campo($l, 'DT_DEVOLUCAO_PREVISTA'))
                ?? Carbon::parse($saida, 'UTC')->setTimezone($this->fuso())->addDays(RegrasBiblioteca::PRAZO_DIAS)->format('Y-m-d');
            $abonados = max(0, (int) $this->campo($l, 'NR_ATRASO'));
            $multa = $this->valor($this->campo($l, 'VL_MULTA'));
            $atraso = 0;
            if (! $aberto && $devolucao) {
                $dev = Carbon::parse($devolucao, 'UTC')->setTimezone($this->fuso())->startOfDay();
                $atraso = max(0, (int) Carbon::parse($prevista, $this->fuso())->diffInDays($dev, false));
            }
            Emprestimo::create([
                'livro_id' => $livroId, 'usuario_id' => $usuarioId, 'intranet_cd_func' => $cdFunc ?: null, 'intranet_id' => $id,
                'saida_em' => $saida, 'devolucao_prevista' => $prevista, 'prorrogacoes' => $sts === 'P' ? 1 : 0,
                'devolvido_em' => $aberto ? null : $devolucao, 'dias_atraso' => $atraso, 'dias_abonados' => $abonados,
                'multa' => max(0, round($multa, 2)), 'observacao' => ($o = trim((string) $this->campo($l, 'DN_OBSERVACAO'))) !== '' ? Str::limit($o, 500, '') : null,
                'bibliotecaria' => ($b = trim((string) $this->campo($l, 'BIBLIOTECARIA'))) !== '' ? Str::limit($b, 120, '') : null,
            ]);
            $e['contagem']['emprestimos']++;
        }
        arsort($e['codigos_sem_de_para']);
        $e['codigos_sem_de_para'] = array_slice($e['codigos_sem_de_para'], 0, 100, true);

        return $e;
    }

    /** O livro só pode estar com uma pessoa: dos empréstimos em aberto do mesmo livro fica o mais novo. */
    private function encerrarAbertosRepetidos(): int
    {
        $total = 0;
        $repetidos = Emprestimo::query()->abertos()->select('livro_id')->groupBy('livro_id')->havingRaw('COUNT(*) > 1')->pluck('livro_id');
        foreach ($repetidos as $livroId) {
            $abertos = Emprestimo::query()->abertos()->where('livro_id', $livroId)->orderByDesc('saida_em')->orderByDesc('id')->get();
            $maisNovo = $abertos->shift();
            foreach ($abertos as $a) {
                $a->update(['devolvido_em' => $maisNovo->saida_em, 'observacao_devolucao' => 'Encerrado na importação: o livro saiu de novo em '
                    .$maisNovo->saida_em->setTimezone($this->fuso())->format('d/m/Y').' sem a devolução registrada na Intranet.']);
                $total++;
            }
        }

        return $total;
    }

    private function etapaCapas(array $e): array
    {
        $arquivos = $this->arquivosDeCapa();
        $livros = Livro::query()->where('origem', 'intranet')->whereNull('capa')->where('codigo', '>', (int) $e['cursor'])
            ->orderBy('codigo')->limit(50)->get();
        if ($livros->isEmpty()) {
            return $this->proxima($e, $e['web'] ? 'web' : 'fim');
        }
        foreach ($livros as $livro) {
            $e['cursor'] = (int) $livro->codigo;
            $arquivo = $arquivos[(string) $livro->codigo] ?? null;
            if ($arquivo === null) {
                $e['contagem']['capas_faltando']++;

                continue;
            }
            try {
                $this->gestao->gravarCapa($livro, (string) file_get_contents($arquivo), 'intranet');
                $e['contagem']['capas']++;
            } catch (Throwable $ex) {
                $e['contagem']['capas_faltando']++;
                $e['erros'][] = 'Capa do livro '.$livro->codigo.': '.Str::limit($ex->getMessage(), 120);
                $e['erros'] = array_slice($e['erros'], -30);
            }
        }

        return $e;
    }

    private function etapaWeb(array $e, float $fim): array
    {
        $livros = Livro::query()->with('autor')->whereNull('capa')->whereNull('capa_buscada_em')->where('id', '>', (int) $e['cursor'])
            ->orderBy('id')->limit(10)->get();
        if ($livros->isEmpty()) {
            return $this->proxima($e, 'fim');
        }
        foreach ($livros as $livro) {
            if (microtime(true) >= $fim) {
                break;
            }
            $e['cursor'] = (int) $livro->id;
            $this->gestao->buscarCapaAutomatica($livro) ? $e['contagem']['web']++ : $e['contagem']['web_sem']++;
        }

        return $e;
    }

    // ------------------------------------------------------------------------------------------------------ apoio

    /** @return array<string, string> CD_LIVRO => caminho do arquivo da capa */
    public function arquivosDeCapa(): array
    {
        $pasta = rtrim((string) config('biblioteca.pasta_capas_origem'), '\\/');
        if ($pasta === '' || ! is_dir($pasta)) {
            return [];
        }
        $saida = [];
        foreach ((array) scandir($pasta) as $nome) {
            if (preg_match('/^0*(\d+)\.(jpe?g|png|gif|webp|bmp)$/i', (string) $nome, $m)) {
                $saida[$m[1]] ??= $pasta.DIRECTORY_SEPARATOR.$nome;
            }
        }

        return $saida;
    }

    /** @return array<int, int> CD_FUNC => usuarios.id */
    private function dePara(): array
    {
        return $this->dePara ??= DeParaUsuarioPortaria::query()->pluck('usuario_id', 'cd_func')
            ->mapWithKeys(fn ($u, $c) => [(int) $c => (int) $u])->all();
    }

    private function proxima(array $e, string $etapa): array
    {
        $e['etapa'] = $etapa;
        $e['cursor'] = 0;
        if ($etapa === 'fim') {
            $e['terminado_em'] = now()->toIso8601String();
        }

        return $e;
    }

    private function guardar(array $estado): void
    {
        Cache::forever(self::ESTADO, $estado);
    }

    /** Campo da linha da Intranet sem depender de maiúsculas/minúsculas. */
    private function campo(object $linha, string $campo): mixed
    {
        $dados = array_change_key_case((array) $linha, CASE_UPPER);

        return $dados[$campo] ?? null;
    }

    /** Valor em reais da Intranet ("1,20", "1.20" ou número). */
    private function valor(mixed $v): float
    {
        $t = trim((string) $v);
        if ($t === '') {
            return 0.0;
        }
        if (str_contains($t, ',')) {
            $t = str_replace(['.', ','], ['', '.'], $t);
        }

        return (float) preg_replace('/[^0-9.\-]/', '', $t);
    }

    private function fuso(): string
    {
        return (string) config('oee.fuso_exibicao', 'America/Sao_Paulo');
    }

    private function dataUtc(mixed $valor): ?string
    {
        $t = trim((string) $valor);
        if ($t === '' || str_starts_with($t, '1900-01-01')) {
            return null;
        }
        try {
            return Carbon::parse($t, $this->fuso())->utc()->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    private function dataLocal(mixed $valor): ?string
    {
        $t = trim((string) $valor);
        if ($t === '' || str_starts_with($t, '1900-01-01')) {
            return null;
        }
        try {
            return Carbon::parse($t, $this->fuso())->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
