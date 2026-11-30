<?php

namespace App\Services\Portaria;

use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Portaria\ImportacaoPortaria;
use App\Models\Usuario;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Importa o histórico da Portaria do banco da Intranet antiga (PORT001–PORT007, só LEITURA) para as tabelas de mesmo
 * nome no portal (config/portaria.php). Regras pedidas pelo usuário em 30/11/2026:
 *
 * - Nunca duplica: o registro mantém o ID da Intranet e quem já está no portal (mesmo ID) é pulado; a empresa
 *   (PORT002) também pelo NOME (chave da tabela) e o gestor (PORT006) pela entrada (ID_FUNC + DT_IN).
 * - As pessoas (CD_FUNC da Intranet) viram o id de `usuarios` pelo De-Para (`portaria_de_para_usuarios`); sem De-Para
 *   ficam vazias (0 nos campos obrigatórios) e a tela avisa os códigos. Ao importar de novo, os já importados ganham
 *   as pessoas que o De-Para passou a ter (só quem estava vazio; nada mais muda).
 * - O resto vem como está no histórico (erros de cadastro são da portaria), com as datas convertidas para UTC.
 * - Visita antiga sem saída (STATUS 0 com entrada antes de hoje) entra com a saída = entrada e STATUS 1; as de hoje
 *   continuam "na empresa" até alguém dar a saída.
 *
 * Roda em ETAPAS curtas (botão da tela; nunca a importação inteira numa requisição), retomando do último ID lido.
 */
class ImportadorPortaria
{
    private const TRAVA = 'portaria-importar';

    /** Códigos sem De-Para guardados por campo no progresso (os mais frequentes; o resto só conta). */
    private const MAX_CODIGOS = 300;

    /** @var array<int, int>|null CD_FUNC => usuarios.id */
    private ?array $dePara = null;

    /** @return array<string, array> */
    public function tabelas(): array
    {
        return config('portaria.tabelas', []);
    }

    public function origem(): Connection
    {
        return DB::connection(config('portaria.conexao_origem', 'intranet'));
    }

    /** @return array{0: bool, 1: string} a Intranet responde e tem as tabelas da Portaria? */
    public function testarOrigem(): array
    {
        try {
            $faltando = [];
            foreach (array_keys($this->tabelas()) as $tabela) {
                if (! $this->origem()->getSchemaBuilder()->hasTable($tabela)) {
                    $faltando[] = $tabela;
                }
            }

            return $faltando
                ? [false, 'Conectou na Intranet, mas não encontrou as tabelas '.implode(', ', $faltando).'.']
                : [true, 'Conexão com a Intranet OK: as 7 tabelas da Portaria foram encontradas.'];
        } catch (Throwable $e) {
            return [false, 'Não foi possível ler a Intranet: '.$this->mensagemCurta($e)];
        }
    }

    /**
     * Antes de importar: quantos registros há na Intranet e no portal e quais códigos de pessoa ainda não têm De-Para
     * (por campo, com a quantidade de registros).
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
                    ->selectRaw("{$this->coluna($campo)} as codigo, count(*) as total")
                    ->whereNotNull($campo)->where($campo, '<>', 0)
                    ->groupBy($campo)->get();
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
     * Carrega o De-Para da planilha entregue ao usuário (database/dados/portaria_de_para_usuarios.csv). Não troca o
     * que já existe (o que foi ajustado à mão vale mais).
     *
     * @return array{novos: int, existentes: int, sem_usuario: int}
     */
    public function carregarPlanilha(?Usuario $por = null): array
    {
        $arquivo = config('portaria.de_para_planilha');
        if (! is_file($arquivo)) {
            throw new RuntimeException('A planilha do De-Para não foi encontrada no servidor.');
        }
        $linhas = array_map(fn ($l) => str_getcsv($l, ';'), array_filter(file($arquivo, FILE_IGNORE_NEW_LINES)));
        $cabecalho = array_map('trim', array_shift($linhas));
        $usuarios = DB::table('usuarios')->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $existentes = DeParaUsuarioPortaria::pluck('cd_func')->map(fn ($c) => (int) $c)->flip();
        $r = ['novos' => 0, 'existentes' => 0, 'sem_usuario' => 0];
        foreach ($linhas as $linha) {
            $dados = array_combine($cabecalho, array_pad($linha, count($cabecalho), ''));
            $cdFunc = (int) $dados['cd_func'];
            $usuarioId = (int) $dados['usuario_id'];
            if ($cdFunc <= 0 || $usuarioId <= 0) {
                continue;
            }
            if (isset($existentes[$cdFunc])) {
                $r['existentes']++;
            } elseif (! isset($usuarios[$usuarioId])) {
                $r['sem_usuario']++;
            } else {
                DeParaUsuarioPortaria::create(['cd_func' => $cdFunc, 'usuario_id' => $usuarioId, 'origem' => 'planilha', 'criado_por_id' => $por?->id]);
                $existentes[$cdFunc] = true;
                $r['novos']++;
            }
        }
        $this->dePara = null;

        return $r;
    }

    /** Liga (ou troca) um código da Intranet a um usuário do portal. */
    public function definirDePara(int $cdFunc, int $usuarioId, ?Usuario $por = null): DeParaUsuarioPortaria
    {
        $item = DeParaUsuarioPortaria::firstOrNew(['cd_func' => $cdFunc]);
        $item->fill(['usuario_id' => $usuarioId, 'origem' => 'manual']);
        $item->criado_por_id ??= $por?->id;
        $item->save();
        $this->dePara = null;

        return $item;
    }

    /** @return array<int, int> CD_FUNC => usuarios.id */
    public function dePara(): array
    {
        return $this->dePara ??= DeParaUsuarioPortaria::query()->pluck('usuario_id', 'cd_func')
            ->mapWithKeys(fn ($u, $c) => [(int) $c => (int) $u])->all();
    }

    /** Importação em andamento (a tela retoma dela em vez de começar outra). */
    public function emAndamento(): ?ImportacaoPortaria
    {
        return ImportacaoPortaria::where('situacao', 'executando')->latest('iniciado_em')->latest('id')->first();
    }

    /** Abre uma importação (ou devolve a que está em andamento). */
    public function iniciar(?Usuario $por = null): ImportacaoPortaria
    {
        if ($andamento = $this->emAndamento()) {
            return $andamento;
        }
        if ($this->dePara() === []) {
            throw new RuntimeException('O De-Para está vazio: carregue a planilha do De-Para antes de importar (sem ele nenhuma pessoa seria identificada).');
        }
        [$ok, $mensagem] = $this->testarOrigem();
        if (! $ok) {
            throw new RuntimeException($mensagem);
        }
        $progresso = [];
        foreach ($this->tabelas() as $tabela => $cfg) {
            $progresso[$tabela] = ['ultimo_id' => 0, 'lidos' => 0, 'novos' => 0, 'ja_existiam' => 0, 'completados' => 0,
                'duplicados' => 0, 'sem_de_para' => 0, 'visitas_encerradas' => 0, 'saidas_preenchidas' => 0, 'codigos' => [], 'terminou' => false];
        }

        return ImportacaoPortaria::create([
            'situacao' => 'executando',
            'tabela_atual' => array_key_first($progresso),
            'progresso' => $progresso,
            'usuario_id' => $por?->id,
            'iniciado_em' => now(),
            'sinal_em' => now(),
        ]);
    }

    /** Continua de onde parou por no máximo $segundos (a tela chama de novo até terminar). */
    public function continuar(ImportacaoPortaria $registro, int $segundos): ImportacaoPortaria
    {
        if ($registro->situacao !== 'executando') {
            return $registro;
        }
        $trava = Cache::lock(self::TRAVA, $segundos + 120);
        if (! $trava->get()) {
            return $registro->fresh(); // outra etapa ainda está rodando no servidor: a tela espera e chama de novo
        }
        try {
            $limite = microtime(true) + $segundos;
            $progresso = $registro->progresso;
            do {
                $tabela = $registro->tabela_atual;
                if ($tabela === null) {
                    break;
                }
                $terminou = $this->processarLote($tabela, $progresso[$tabela]);
                if ($terminou) {
                    $progresso[$tabela]['terminou'] = true;
                    $registro->tabela_atual = $this->proximaTabela($tabela);
                }
                $registro->progresso = $progresso;
                $registro->sinal_em = now();
                $registro->save(); // grava a cada lote: se a etapa cair, a próxima continua do último ID
            } while (microtime(true) < $limite);

            if ($registro->tabela_atual === null) {
                // Cadastro de motoristas (com os veículos de cada um) montado das notas fiscais importadas.
                $m = app(CadastroMotoristas::class)->doHistorico();
                $mensagem = $this->resumo($progresso).' Cadastro de motoristas a partir das notas: '
                    .number_format($m['motoristas'], 0, ',', '.').' motoristas e '.number_format($m['veiculos'], 0, ',', '.').' veículos novos'
                    .($m['sem_rg'] ? ' ('.number_format($m['sem_rg'], 0, ',', '.').' notas sem RG do motorista ficaram de fora)' : '').'.';
                $registro->fill(['situacao' => 'sucesso', 'concluido_em' => now(), 'mensagem' => $mensagem])->save();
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

    private function proximaTabela(string $atual): ?string
    {
        $chaves = array_keys($this->tabelas());
        $i = array_search($atual, $chaves, true);

        return $chaves[$i + 1] ?? null;
    }

    /**
     * Lê um lote da Intranet a partir do último ID e grava no portal o que ainda não existe.
     *
     * @return bool true = a tabela acabou
     */
    private function processarLote(string $tabela, array &$p): bool
    {
        $cfg = $this->tabelas()[$tabela];
        $lidas = $this->origem()->table($tabela)->select($cfg['colunas'])
            ->where('ID', '>', (int) $p['ultimo_id'])->orderBy('ID')->limit($cfg['lote'])->get();
        if ($lidas->isEmpty()) {
            return true;
        }

        $linhas = [];
        foreach ($lidas as $lida) {
            $linhas[] = $this->converter($tabela, (array) $lida, $p);
        }
        $ids = array_map(fn ($l) => (int) $l['ID'], $linhas);
        $existentes = DB::table($tabela)->whereIntegerInRaw('ID', $ids)->get(['ID', ...$cfg['pessoas']])
            ->keyBy(fn ($r) => (int) $r->ID);

        $novas = [];
        foreach ($linhas as $linha) {
            if ($atual = $existentes->get((int) $linha['ID'])) {
                $p['ja_existiam']++;
                $this->completarPessoas($tabela, $atual, $linha, $p);
            } else {
                $novas[] = $linha;
            }
        }
        $novas = $this->semDuplicados($tabela, $novas, $p);
        $gravadas = $this->inserir($tabela, $novas, $p);

        $p['lidos'] += count($linhas);
        $p['novos'] += $gravadas;
        $p['ultimo_id'] = max($ids);

        return $lidas->count() < $cfg['lote'];
    }

    /** Uma linha da Intranet no formato do portal: pessoas pelo De-Para, datas em UTC e a regra das visitas sem saída. */
    private function converter(string $tabela, array $linha, array &$p): array
    {
        $cfg = $this->tabelas()[$tabela];
        $dePara = $this->dePara();
        $semPessoa = false;
        foreach ($cfg['pessoas'] as $campo) {
            $codigo = $linha[$campo];
            $obrigatoria = in_array($campo, $cfg['obrigatorias'] ?? [], true);
            if ($codigo === null || $codigo === '' || (int) $codigo === 0) {
                $linha[$campo] = $obrigatoria ? 0 : ($codigo === null || $codigo === '' ? null : 0);

                continue;
            }
            $codigo = (int) $codigo;
            if (isset($dePara[$codigo])) {
                $linha[$campo] = $dePara[$codigo];
            } else {
                $linha[$campo] = $obrigatoria ? 0 : null;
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

        // Visita antiga que nunca teve saída: saída = entrada (só no histórico; as de hoje continuam na empresa).
        if ($tabela === 'PORT003' && $linha['STATUS'] !== null && (int) $linha['STATUS'] === 0 && ! $this->dataVazia($linha['DT_IN'])) {
            $entrada = Carbon::parse($linha['DT_IN'], $this->fuso());
            if ($entrada->lt(now($this->fuso())->startOfDay())) {
                $linha['DT_OUT'] = $linha['DT_IN'];
                $linha['STATUS'] = 1;
                $p['visitas_encerradas']++;
            }
        }

        // Registro encerrado com a saída "vazia" da Intranet (1900-01-01 ou em branco): saída = entrada (pedido do
        // usuário em 30/11/2026). O que ainda está em andamento (STATUS 0) fica como está, visível até dar a saída.
        foreach ($cfg['fim'] ?? [] as $fim => $inicio) {
            $emAndamento = $linha['STATUS'] !== null && (int) $linha['STATUS'] === 0;
            if (! $emAndamento && $this->saidaVazia($linha[$fim]) && ! $this->saidaVazia($linha[$inicio])) {
                $linha[$fim] = $linha[$inicio];
                $p['saidas_preenchidas'] = ($p['saidas_preenchidas'] ?? 0) + 1;
            }
        }

        foreach ($cfg['datas'] as $campo) {
            $linha[$campo] = $this->dataUtc($linha[$campo]);
        }
        if (array_key_exists('FOTO', $linha) && is_resource($linha['FOTO'])) {
            $linha['FOTO'] = stream_get_contents($linha['FOTO']);
        }

        return $linha;
    }

    /** Já importado: ganha só as pessoas que estavam vazias e que o De-Para passou a ter. */
    private function completarPessoas(string $tabela, object $atual, array $linha, array &$p): void
    {
        $mudar = [];
        foreach ($this->tabelas()[$tabela]['pessoas'] as $campo) {
            if ((int) ($atual->{$campo} ?? 0) === 0 && (int) ($linha[$campo] ?? 0) > 0) {
                $mudar[$campo] = (int) $linha[$campo];
            }
        }
        if (! $mudar) {
            return;
        }
        try {
            DB::table($tabela)->where('ID', (int) $atual->ID)->update($mudar);
            $p['completados']++;
        } catch (QueryException $e) {
            if (! $this->chaveRepetida($e)) {
                throw $e;
            }
            $p['duplicados']++; // o gestor já tem outra entrada no mesmo instante: fica como estava
        }
    }

    /**
     * Tira o que repetiria uma chave do portal: empresa com o mesmo NOME (chave da PORT002, sem diferença de
     * maiúsculas e espaços no fim, como no SQL Server) e gestor com a mesma entrada (ID_FUNC + DT_IN, PORT006).
     */
    private function semDuplicados(string $tabela, array $novas, array &$p): array
    {
        if ($novas === [] || ! in_array($tabela, ['PORT002', 'PORT006'], true)) {
            return $novas;
        }
        if ($tabela === 'PORT002') {
            $chave = fn ($l) => mb_strtoupper(rtrim((string) $l['NOME']));
            // PORT002 é pequena (alguns milhares): compara sem diferença de maiúsculas em qualquer banco.
            $nome = DB::getQueryGrammar()->wrap('NOME');
            $usadas = DB::table('PORT002')->whereIn(DB::raw("UPPER(RTRIM({$nome}))"), array_map($chave, $novas))
                ->pluck('NOME')->mapWithKeys(fn ($n) => [mb_strtoupper(rtrim((string) $n)) => true])->all();
        } else {
            $chave = fn (array $l) => ((int) $l['ID_FUNC']).'|'.$this->instante($l['DT_IN']);
            // Entradas já gravadas dos mesmos gestores no período do lote — e as SEM entrada (DT_IN vazio): no SQL
            // Server a chave única trata o vazio como valor, então só cabe um por gestor (vários gestores sem De-Para
            // viram 0 e caíam aqui).
            $datas = array_filter(array_map(fn ($l) => $l['DT_IN'], $novas));
            $funcs = array_values(array_unique(array_map(fn ($l) => (int) $l['ID_FUNC'], $novas)));
            $usadas = DB::table('PORT006')->whereIntegerInRaw('ID_FUNC', $funcs)
                ->where(fn ($q) => $datas === []
                    ? $q->whereNull('DT_IN')
                    : $q->whereBetween('DT_IN', [min($datas), max($datas)])->orWhereNull('DT_IN'))
                ->get(['ID_FUNC', 'DT_IN'])->mapWithKeys(fn ($r) => [((int) $r->ID_FUNC).'|'.$this->instante($r->DT_IN) => true])->all();
        }
        $saida = [];
        foreach ($novas as $linha) {
            $k = $chave($linha);
            if (isset($usadas[$k])) {
                $p['duplicados']++;

                continue;
            }
            $usadas[$k] = true;
            $saida[] = $linha;
        }

        return $saida;
    }

    /** Grava mantendo o ID da Intranet (IDENTITY_INSERT no SQL Server), em blocos dentro do limite de parâmetros. */
    /**
     * Se um bloco esbarrar numa chave única (registro que a conferência não pegou), grava esse bloco um a um e só pula
     * o repetido (conta em "duplicados") — a importação nunca para por isso.
     *
     * @return int quantos foram gravados
     */
    private function inserir(string $tabela, array $linhas, array &$p): int
    {
        if ($linhas === []) {
            return 0;
        }
        $colunas = count($linhas[0]);
        $porBloco = in_array('FOTO', array_keys($linhas[0]), true) ? 20 : max(1, intdiv(2000, $colunas));
        $sqlsrv = DB::getDriverName() === 'sqlsrv';
        $gravadas = 0;
        // IDENTITY_INSERT vale para a sessão (a mesma conexão); sem transação em volta, para um registro recusado não
        // desfazer os outros.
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

    /**
     * Erro de chave única/primária repetida. No SQL Server a CONSTRAINT UNIQUE (ex.: GESTOR_ENTRADA_DUP) responde
     * "Violation of UNIQUE KEY constraint" (2627), que o Laravel não reconhece como UniqueConstraintViolationException.
     */
    private function chaveRepetida(QueryException $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }
        $codigo = (int) ($e->errorInfo[1] ?? 0);

        return in_array($codigo, [2627, 2601], true)
            || str_contains($e->getMessage(), 'Violation of UNIQUE KEY constraint')
            || str_contains($e->getMessage(), 'Violation of PRIMARY KEY constraint')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }

    /** Texto final com os avisos (aparece na tela e no histórico de importações). */
    private function resumo(array $progresso): string
    {
        $soma = fn (string $c) => array_sum(array_map(fn ($t) => (int) ($t[$c] ?? 0), $progresso));
        $partes = [number_format($soma('novos'), 0, ',', '.').' registros importados',
            number_format($soma('ja_existiam'), 0, ',', '.').' já estavam no portal (não duplicados)'];
        if ($soma('completados')) {
            $partes[] = number_format($soma('completados'), 0, ',', '.').' já importados ganharam a pessoa pelo De-Para';
        }
        if ($soma('duplicados')) {
            $partes[] = number_format($soma('duplicados'), 0, ',', '.').' ignorados por repetir uma chave (empresa com o mesmo nome ou gestor com a mesma entrada)';
        }
        if ($soma('visitas_encerradas')) {
            $partes[] = number_format($soma('visitas_encerradas'), 0, ',', '.').' visitas antigas sem saída receberam saída = entrada';
        }
        if ($soma('saidas_preenchidas')) {
            $partes[] = number_format($soma('saidas_preenchidas'), 0, ',', '.').' registros encerrados com a saída vazia na Intranet (1900-01-01) receberam saída = entrada';
        }
        if ($soma('sem_de_para')) {
            $partes[] = 'ATENÇÃO: '.number_format($soma('sem_de_para'), 0, ',', '.').' registros com pessoa sem De-Para ficaram sem a pessoa — inclua os códigos no De-Para e importe de novo para completar';
        }

        return 'Importação concluída: '.implode('; ', $partes).'.';
    }

    private function fuso(): string
    {
        return config('portaria.fuso_origem', 'America/Sao_Paulo');
    }

    /** Data vazia ou a "data zero" da Intranet (1900-01-01, gravada quando o campo ia em branco). */
    private function saidaVazia(mixed $valor): bool
    {
        return $this->dataVazia($valor) || str_starts_with(trim((string) $valor), '1900-01-01');
    }

    private function dataVazia(mixed $valor): bool
    {
        return $valor === null || trim((string) $valor) === '';
    }

    /** Data da Intranet (horário local) em UTC no formato do banco do portal; 1900-01-01 (data "vazia") fica igual. */
    private function dataUtc(mixed $valor): ?string
    {
        if ($this->dataVazia($valor)) {
            return null;
        }
        $data = Carbon::parse((string) $valor, $this->fuso());
        if ($data->year > 1900) {
            $data = $data->utc();
        }

        return $data->format(DB::getQueryGrammar()->getDateFormat());
    }

    /** Instante comparável (sem diferença de formato entre o texto do banco e o gravado). */
    private function instante(mixed $valor): string
    {
        return $this->dataVazia($valor) ? '' : Carbon::parse((string) $valor)->format('Y-m-d H:i:s.v');
    }

    private function coluna(string $campo): string
    {
        return $this->origem()->getQueryGrammar()->wrap($campo);
    }

    private function mensagemCurta(Throwable $e): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 400, '…');
    }
}
