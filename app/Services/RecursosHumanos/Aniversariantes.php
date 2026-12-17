<?php

namespace App\Services\RecursosHumanos;

use App\Models\Integra\EventoIntegra;
use App\Models\Integra\Postagem;
use App\Models\RecursosHumanos\Aniversariante;
use App\Models\RecursosHumanos\ListaAniversariantes;
use App\Models\RecursosHumanos\PostagemAniversario;
use App\Models\Teams\ContaTeams;
use App\Models\Usuario;
use App\Services\Integra\PublicacaoIntegra;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Recursos humanos › Aniversariantes (pedido do usuário em 16/12/2026) — regra ÚNICA do módulo:
 * - todos veem os aniversariantes do mês (permissão `aniversariantes`, de todo usuário ativo), por dia, com o setor;
 * - a Gestão de RH (`aniversariantes_gerenciar`, só com o perfil Controle dos Aniversariantes `rh_aniversariantes`) envia a planilha Excel do mês: cada envio
 *   é uma lista nova e a mais recente do mês vale (nada é apagado). A planilha é lida em todas as abas que tenham o
 *   cabeçalho DATA + COLABORADOR + SETOR (REG opcional) e as pessoas repetidas entre abas viram uma só;
 * - cada pessoa é ligada ao login do portal pelo REG (= `usuarios.matricula`) ou pelo nome (primeiro e último nome
 *   iguais e o resto compatível, abreviações aceitas; o setor desempata); o RH corrige à mão;
 * - no dia, a postagem automática "Aniversariantes do dia" sai no Integra (público Todos), UMA por dia.
 */
class Aniversariantes
{
    public const ASSUNTO = 'Aniversariantes';

    public const TITULO_POSTAGEM = 'Feliz aniversário!';

    /** A postagem do dia sai a partir deste horário (local). */
    public const POSTAR_A_PARTIR_DE = '07:00';

    public const TAMANHO_MAX_KB = 5120;

    /** Depois de uma tentativa que falhou, espera estes minutos antes de tentar de novo sozinho (abrir o Integra etc.). */
    public const ESPERA_APOS_ERRO_MIN = 10;

    /** Cache com a última falha da postagem do dia (para a Gestão de RH ver o motivo na página). */
    private const CHAVE_ERRO = 'aniversariantes.postagem.erro';

    public const MESES = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro',
        'Outubro', 'Novembro', 'Dezembro'];

    public const DIAS_SEMANA = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];

    private const PARTICULAS = ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E'];

    /** @var array<int, string>|null id_post => dia (postagens de aniversário; carregado uma vez por requisição) */
    private ?array $postagens = null;

    /** @var array<int, list<int>> postagens em que cada usuário é aniversariante (memória da requisição) */
    private array $homenageado = [];

    public function __construct(private readonly PublicacaoIntegra $publicacao) {}

    public function podeGerenciar(?Usuario $u): bool
    {
        return $u !== null && $u->pode('aniversariantes_gerenciar');
    }

    public function agora(): Carbon
    {
        return now()->setTimezone(config('oee.fuso_exibicao'));
    }

    public function nomeMes(int $mes, int $ano): string
    {
        return (self::MESES[$mes] ?? '').' de '.$ano;
    }

    // ---------------------------------------------------------------- consulta

    /** Lista que vale para o mês (a mais recente enviada). */
    public function listaDoMes(int $ano, int $mes): ?ListaAniversariantes
    {
        return ListaAniversariantes::query()->where('ano', $ano)->where('mes', $mes)->orderByDesc('id')->first();
    }

    /** @return Collection<int, Aniversariante> */
    public function pessoasDoMes(int $ano, int $mes): Collection
    {
        $lista = $this->listaDoMes($ano, $mes);

        return $lista ? Aniversariante::query()->with('usuario')->where('lista_id', $lista->id)
            ->orderBy('dia')->orderBy('nome')->get() : collect();
    }

    /** Pessoas do mês agrupadas por dia: [dia => Collection]. */
    public function porDia(Collection $pessoas): Collection
    {
        return $pessoas->groupBy('dia')->sortKeys();
    }

    /** @return Collection<int, Aniversariante> aniversariantes de um dia (local) */
    public function doDia(Carbon $dia): Collection
    {
        return $this->pessoasDoMes((int) $dia->year, (int) $dia->month)->where('dia', (int) $dia->day)->values();
    }

    /** Dia da semana do dia do mês ("Segunda-feira"; curto = "Segunda"). */
    public function diaDaSemana(int $ano, int $mes, int $dia, bool $curto = false): string
    {
        if (! checkdate($mes, $dia, $ano)) {
            return '';
        }
        $nome = self::DIAS_SEMANA[Carbon::create($ano, $mes, $dia)->dayOfWeek];

        return $curto ? explode('-', $nome)[0] : $nome;
    }

    // ---------------------------------------------------------------- planilha

    /**
     * Grava a planilha como a lista do mês (a anterior fica no histórico) e liga as pessoas aos logins.
     */
    public function importar(Usuario $u, UploadedFile $arquivo, int $ano, int $mes): ListaAniversariantes
    {
        $this->exigir($this->podeGerenciar($u));
        if ($mes < 1 || $mes > 12 || $ano < 2000 || $ano > 2100) {
            throw ValidationException::withMessages(['mes' => 'Escolha o mês da lista.']);
        }
        $extensao = strtolower((string) $arquivo->getClientOriginalExtension());
        if ($extensao !== 'xlsx') {
            throw ValidationException::withMessages(['planilha' => 'Envie a planilha no formato Excel (.xlsx). Planilhas .xls antigas: abra no Excel e salve como .xlsx.']);
        }
        if ($arquivo->getSize() > self::TAMANHO_MAX_KB * 1024) {
            throw ValidationException::withMessages(['planilha' => 'A planilha passa de '.(self::TAMANHO_MAX_KB / 1024).' MB.']);
        }
        $lido = $this->lerPlanilha((string) $arquivo->getRealPath());
        if ($lido['pessoas'] === []) {
            throw ValidationException::withMessages(['planilha' => 'Não encontrei aniversariantes na planilha. Ela precisa de uma linha de títulos com DATA, COLABORADOR e SETOR (como o modelo).']);
        }
        if ($lido['mes'] !== null && ($lido['mes'] !== $mes || ($lido['ano'] !== null && $lido['ano'] !== $ano))) {
            throw ValidationException::withMessages(['planilha' => 'A planilha é de '.$this->nomeMes($lido['mes'], $lido['ano'] ?? $ano)
                .', mas o mês escolhido é '.$this->nomeMes($mes, $ano).'. Confira o mês e envie de novo.']);
        }
        $ultimo = (int) Carbon::create($ano, $mes, 1)->daysInMonth;
        $invalidos = array_values(array_filter($lido['pessoas'], fn ($p) => $p['dia'] < 1 || $p['dia'] > $ultimo));
        if ($invalidos !== []) {
            throw ValidationException::withMessages(['planilha' => 'Dia inválido para '.$this->nomeMes($mes, $ano).': '
                .collect($invalidos)->map(fn ($p) => $p['nome'].' (dia '.$p['dia'].')')->take(5)->join(', ').'.']);
        }

        $indice = $this->indiceUsuarios();

        return DB::transaction(function () use ($lido, $arquivo, $ano, $mes, $indice) {
            $lista = ListaAniversariantes::create(['ano' => $ano, 'mes' => $mes, 'total' => count($lido['pessoas']),
                'arquivo_nome' => Str::limit($arquivo->getClientOriginalName(), 190, '')]);
            $anterior = ListaAniversariantes::query()->where('ano', $ano)->where('mes', $mes)->where('id', '<', $lista->id)
                ->orderByDesc('id')->first();
            // Vínculos feitos à mão na lista anterior continuam (mesmo nome e dia).
            $manuais = $anterior ? Aniversariante::query()->where('lista_id', $anterior->id)->where('vinculo', 'manual')->get()
                ->keyBy(fn ($a) => $a->dia.'|'.self::normalizar($a->nome)) : collect();
            foreach ($lido['pessoas'] as $p) {
                $manual = $manuais->get($p['dia'].'|'.self::normalizar($p['nome']));
                $usuarioId = $manual ? $manual->usuario_id : $this->encontrarUsuario($p['nome'], $p['setor'], $p['registro'], $indice);
                Aniversariante::create([
                    'lista_id' => $lista->id, 'dia' => $p['dia'],
                    'nome' => Str::limit($p['nome'], 150, ''), 'setor' => $p['setor'] !== null ? Str::limit($p['setor'], 100, '') : null,
                    'registro' => $p['registro'] !== null ? Str::limit($p['registro'], 30, '') : null,
                    'usuario_id' => $usuarioId, 'vinculo' => $manual ? 'manual' : ($usuarioId ? 'auto' : null),
                ]);
            }

            return $lista;
        });
    }

    /**
     * Lê o .xlsx (ZipArchive + XML, sem pacote): todas as abas com o cabeçalho DATA + COLABORADOR + SETOR.
     *
     * @return array{mes: ?int, ano: ?int, pessoas: list<array{dia: int, nome: string, setor: ?string, registro: ?string}>}
     */
    public function lerPlanilha(string $caminho): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($caminho) !== true) {
            throw ValidationException::withMessages(['planilha' => 'Não consegui abrir a planilha. Confira se é um arquivo .xlsx do Excel.']);
        }
        try {
            $textos = $this->textosCompartilhados($zip);
            $mes = null;
            $ano = null;
            $pessoas = [];
            foreach ($this->abas($zip) as $aba) {
                $linhas = $this->linhasDaAba($zip, $aba, $textos);
                [$mesAba, $anoAba] = $this->mesDaAba($linhas);
                $mes ??= $mesAba;
                $ano ??= $anoAba;
                foreach ($this->pessoasDaAba($linhas) as $p) {
                    $chave = $p['dia'].'|'.self::normalizar($p['nome']);
                    if (! isset($pessoas[$chave])) {
                        $pessoas[$chave] = $p;

                        continue;
                    }
                    // A mesma pessoa em outra aba: completa o registro e prefere a grafia com acentos.
                    $ja = &$pessoas[$chave];
                    $ja['registro'] ??= $p['registro'];
                    if ($p['setor'] !== null && ($ja['setor'] === null || $this->temAcento($p['setor']) && ! $this->temAcento($ja['setor']))) {
                        $ja['setor'] = $p['setor'];
                    }
                    if ($this->temAcento($p['nome']) && ! $this->temAcento($ja['nome'])) {
                        $ja['nome'] = $p['nome'];
                    }
                    unset($ja);
                }
            }
        } finally {
            $zip->close();
        }
        $pessoas = array_values($pessoas);
        usort($pessoas, fn ($a, $b) => [$a['dia'], $a['nome']] <=> [$b['dia'], $b['nome']]);

        return ['mes' => $mes, 'ano' => $ano, 'pessoas' => $pessoas];
    }

    /** @return list<string> */
    private function textosCompartilhados(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $doc = $this->xml($xml);
        $textos = [];
        foreach ($doc->si as $si) {
            $textos[] = $this->textoDoNo($si);
        }

        return $textos;
    }

    /** Caminhos das abas na ordem da pasta de trabalho. @return list<string> */
    private function abas(\ZipArchive $zip): array
    {
        $caminhos = [];
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $livro = $zip->getFromName('xl/workbook.xml');
        if ($rels !== false && $livro !== false) {
            $alvos = [];
            foreach ($this->xml($rels)->Relationship as $r) {
                $alvos[(string) $r['Id']] = (string) $r['Target'];
            }
            $doc = $this->xml($livro);
            foreach ($doc->sheets->sheet ?? [] as $s) {
                $id = (string) ($s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
                $alvo = $alvos[$id] ?? null;
                if ($alvo) {
                    $alvo = ltrim($alvo, '/');
                    $caminhos[] = str_starts_with($alvo, 'xl/') ? $alvo : 'xl/'.$alvo;
                }
            }
        }
        if ($caminhos === []) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nome = (string) $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $nome)) {
                    $caminhos[] = $nome;
                }
            }
            natsort($caminhos);
        }

        return array_values($caminhos);
    }

    /** @return array<int, array<string, string>> linha => [coluna => texto] */
    private function linhasDaAba(\ZipArchive $zip, string $caminho, array $textos): array
    {
        $xml = $zip->getFromName($caminho);
        if ($xml === false) {
            return [];
        }
        $doc = $this->xml($xml);
        $linhas = [];
        foreach ($doc->sheetData->row ?? [] as $row) {
            $n = (int) $row['r'];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $coluna = preg_replace('/\d+/', '', $ref);
                $n = $n ?: (int) preg_replace('/\D+/', '', $ref);
                $tipo = (string) $c['t'];
                $valor = match ($tipo) {
                    's' => $textos[(int) $c->v] ?? '',
                    'inlineStr' => $this->textoDoNo($c->is),
                    default => (string) $c->v,
                };
                $valor = trim(preg_replace('/\s+/u', ' ', $valor) ?? '');
                if ($valor !== '') {
                    $linhas[$n][$coluna] = $valor;
                }
            }
        }
        ksort($linhas);

        return $linhas;
    }

    /** Mês e ano escritos na aba ("DEZEMBRO / 2026"). @return array{0: ?int, 1: ?int} */
    private function mesDaAba(array $linhas): array
    {
        $nomes = array_map(fn ($m) => self::normalizar($m), self::MESES);
        foreach ($linhas as $celulas) {
            foreach ($celulas as $valor) {
                $v = self::normalizar($valor);
                foreach ($nomes as $numero => $nome) {
                    // "DEZEMBRO / 2026", "DEZEMBRO DE 2026" ou a célula só com o mês (nomes como MARCO não contam).
                    if (preg_match('/\b'.$nome.'\b\s*(?:\/|-|DE)?\s*(20\d{2})\b/', $v, $m)) {
                        return [$numero, (int) $m[1]];
                    }
                    if ($v === $nome) {
                        return [$numero, null];
                    }
                }
            }
        }

        return [null, null];
    }

    /** @return list<array{dia: int, nome: string, setor: ?string, registro: ?string}> */
    private function pessoasDaAba(array $linhas): array
    {
        $colunas = null;
        $pessoas = [];
        foreach ($linhas as $celulas) {
            if ($colunas === null) {
                $mapa = [];
                foreach ($celulas as $coluna => $valor) {
                    $v = self::normalizar($valor);
                    $campo = match (true) {
                        in_array($v, ['DATA', 'DIA', 'DATA NASC', 'NASCIMENTO', 'DATA DE NASCIMENTO'], true) => 'dia',
                        in_array($v, ['COLABORADOR', 'NOME', 'FUNCIONARIO', 'COLABORADORA'], true) => 'nome',
                        in_array($v, ['SETOR', 'DEPARTAMENTO', 'AREA'], true) => 'setor',
                        in_array($v, ['REG', 'REGISTRO', 'MATRICULA', 'CHAPA', 'RE'], true) => 'registro',
                        default => null,
                    };
                    if ($campo && ! isset($mapa[$campo])) {
                        $mapa[$campo] = $coluna;
                    }
                }
                if (isset($mapa['dia'], $mapa['nome'], $mapa['setor'])) {
                    $colunas = $mapa;
                }

                continue;
            }
            $nome = $celulas[$colunas['nome']] ?? '';
            $dia = $this->dia($celulas[$colunas['dia']] ?? '');
            if ($nome === '' || $dia === null || ! preg_match('/\pL/u', $nome)) {
                continue;
            }
            $setor = $celulas[$colunas['setor']] ?? null;
            $registro = isset($colunas['registro']) ? ($celulas[$colunas['registro']] ?? null) : null;
            $pessoas[] = ['dia' => $dia, 'nome' => $nome, 'setor' => $setor ?: null,
                'registro' => $registro !== null ? (preg_replace('/\.0+$/', '', $registro) ?: null) : null];
        }

        return $pessoas;
    }

    /** Dia do mês: número (3), data do Excel (número de série) ou texto "03/12". */
    private function dia(string $valor): ?int
    {
        if ($valor === '') {
            return null;
        }
        if (is_numeric($valor)) {
            $n = (int) floor((float) $valor);
            if ($n >= 1 && $n <= 31) {
                return $n;
            }
            if ($n > 31 && $n < 2958466) { // série do Excel (dias desde 30/12/1899)
                return (int) Carbon::create(1899, 12, 30)->addDays($n)->day;
            }

            return null;
        }
        if (preg_match('/^(\d{1,2})\s*[\/\-.]/', $valor, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 31) {
            return (int) $m[1];
        }

        return null;
    }

    private function textoDoNo(?\SimpleXMLElement $no): string
    {
        if ($no === null) {
            return '';
        }
        $no->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $partes = $no->xpath('.//m:t') ?: [];

        return implode('', array_map(fn ($t) => (string) $t, $partes));
    }

    private function xml(string $conteudo): \SimpleXMLElement
    {
        $doc = simplexml_load_string($conteudo, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($doc === false) {
            throw ValidationException::withMessages(['planilha' => 'A planilha está danificada. Salve de novo no Excel e envie.']);
        }

        return $doc;
    }

    private function temAcento(string $texto): bool
    {
        return (bool) preg_match('/[^\x00-\x7F]/', $texto);
    }

    /** MAIÚSCULAS sem acento e com espaços simples (comparação de nomes e setores). */
    public static function normalizar(string $texto): string
    {
        $t = Str::upper(Str::ascii($texto));

        return trim(preg_replace('/\s+/', ' ', $t) ?? '');
    }

    // ---------------------------------------------------------------- vínculo com o login

    /** @return Collection<int, array{id: int, ativo: bool, matricula: string, tokens: list<string>, setor: string}> */
    private function indiceUsuarios(): Collection
    {
        return Usuario::query()->whereNotNull('nome')->get(['id', 'nome', 'matricula', 'setor', 'departamento', 'ativo'])
            ->map(fn (Usuario $u) => [
                'id' => (int) $u->id, 'ativo' => (bool) $u->ativo,
                'matricula' => ltrim(preg_replace('/\D+/', '', (string) $u->matricula) ?? '', '0'),
                'tokens' => self::tokens((string) $u->nome),
                'setor' => self::normalizar(trim($u->setor.' '.$u->departamento)),
            ])->filter(fn ($u) => $u['tokens'] !== [])->values();
    }

    /** Palavras do nome sem partículas (DE, DA…); abreviação "M." vira "M". @return list<string> */
    public static function tokens(string $nome): array
    {
        $partes = preg_split('/[\s.]+/', preg_replace('/[^A-Z\s.]/', '', self::normalizar($nome)) ?? '') ?: [];

        return array_values(array_filter($partes, fn ($p) => $p !== '' && ! in_array($p, self::PARTICULAS, true)));
    }

    /** Usuário do portal da pessoa da planilha (ou null quando não há um só candidato). */
    public function encontrarUsuario(string $nome, ?string $setor, ?string $registro, ?Collection $indice = null): ?int
    {
        $indice ??= $this->indiceUsuarios();
        $reg = ltrim(preg_replace('/\D+/', '', (string) $registro) ?? '', '0');
        if ($reg !== '') {
            $porMatricula = $indice->where('matricula', $reg);
            if ($porMatricula->count() === 1) {
                return $porMatricula->first()['id'];
            }
        }
        $tokens = self::tokens($nome);
        if (count($tokens) < 2) {
            return null;
        }
        $candidatos = $indice->filter(fn ($u) => self::nomesCombinam($tokens, $u['tokens']));
        if ($candidatos->count() > 1) { // prefere os ativos
            $ativos = $candidatos->where('ativo', true);
            $candidatos = $ativos->isNotEmpty() ? $ativos : $candidatos;
        }
        if ($candidatos->count() > 1 && $setor) { // desempata pelo setor
            $s = self::normalizar($setor);
            $mesmoSetor = $candidatos->filter(fn ($u) => $u['setor'] !== '' && self::setoresCombinam($s, $u['setor']));
            $candidatos = $mesmoSetor->isNotEmpty() ? $mesmoSetor : $candidatos;
        }

        return $candidatos->count() === 1 ? $candidatos->first()['id'] : null;
    }

    /**
     * Primeiro e último nome iguais e o resto de um contido no outro (na ordem; a letra sozinha "M" vale por qualquer
     * palavra com essa inicial): "JESSICA APARECIDA M. DE BRITO" = "Jessica Aparecida Moreira de Brito" = "Jessica Brito".
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function nomesCombinam(array $a, array $b): bool
    {
        if (count($a) < 2 || count($b) < 2) {
            return false;
        }
        if (! self::palavraCombina($a[0], $b[0]) || ! self::palavraCombina(end($a), end($b))) {
            return false;
        }

        return self::contido($a, $b) || self::contido($b, $a);
    }

    private static function palavraCombina(string $x, string $y): bool
    {
        if (strlen($x) === 1 || strlen($y) === 1) {
            return $x[0] === $y[0];
        }

        return $x === $y;
    }

    /** Todas as palavras de $menor aparecem em $maior, na mesma ordem. */
    private static function contido(array $menor, array $maior): bool
    {
        $j = 0;
        foreach ($menor as $palavra) {
            while ($j < count($maior) && ! self::palavraCombina($palavra, $maior[$j])) {
                $j++;
            }
            if ($j >= count($maior)) {
                return false;
            }
            $j++;
        }

        return true;
    }

    private static function setoresCombinam(string $a, string $b): bool
    {
        if (str_contains($b, $a) || str_contains($a, $b)) {
            return true;
        }
        $pa = array_filter(preg_split('/[\s.\/-]+/', $a) ?: [], fn ($p) => strlen($p) >= 4);
        $pb = array_filter(preg_split('/[\s.\/-]+/', $b) ?: [], fn ($p) => strlen($p) >= 4);

        return (bool) array_intersect($pa, $pb);
    }

    /** Liga (ou desliga, com null) a pessoa a um usuário do portal, à mão. */
    public function vincular(Usuario $u, Aniversariante $a, ?int $usuarioId): Aniversariante
    {
        $this->exigir($this->podeGerenciar($u));
        if ($usuarioId !== null && ! Usuario::query()->whereKey($usuarioId)->exists()) {
            throw ValidationException::withMessages(['usuario_id' => 'Usuário não encontrado.']);
        }
        $a->forceFill(['usuario_id' => $usuarioId, 'vinculo' => 'manual'])->save();

        return $a->fresh('usuario');
    }

    /** Refaz o vínculo automático das pessoas da lista que não foram ligadas à mão. Devolve quantas ficaram ligadas. */
    public function revincular(Usuario $u, ListaAniversariantes $lista): int
    {
        $this->exigir($this->podeGerenciar($u));
        $indice = $this->indiceUsuarios();
        $ligados = 0;
        foreach (Aniversariante::query()->where('lista_id', $lista->id)->get() as $a) {
            if ($a->vinculo !== 'manual') {
                $id = $this->encontrarUsuario($a->nome, $a->setor, $a->registro, $indice);
                if ((int) $a->usuario_id !== (int) $id) {
                    $a->forceFill(['usuario_id' => $id, 'vinculo' => $id ? 'auto' : null])->save();
                }
            }
            $ligados += $a->usuario_id ? 1 : 0;
        }

        return $ligados;
    }

    // ---------------------------------------------------------------- Integra

    /** Dia (AAAA-MM-DD) da postagem de aniversários com este ID_POST, ou null. */
    public function diaDaPostagem(int $idPost): ?string
    {
        $this->postagens ??= PostagemAniversario::query()->whereNotNull('id_post')->pluck('dia', 'id_post')
            ->mapWithKeys(fn ($dia, $id) => [(int) $id => (string) $dia])->all();

        return $this->postagens[$idPost] ?? null;
    }

    /**
     * Publica no Integra os aniversariantes de hoje (uma postagem por dia, a partir de POSTAR_A_PARTIR_DE). Devolve a
     * postagem criada ou null (sem aniversariante, já publicada, cedo demais ou sem quem assine a postagem).
     */
    public function postarDoDia(?Carbon $quando = null): ?PostagemAniversario
    {
        $agora = ($quando ?? $this->agora())->copy()->setTimezone(config('oee.fuso_exibicao'));
        if ($agora->format('H:i') < self::POSTAR_A_PARTIR_DE) {
            return null;
        }
        $dia = $agora->toDateString();
        if (PostagemAniversario::query()->where('dia', $dia)->exists()) {
            return null;
        }
        $pessoas = $this->doDia($agora);
        if ($pessoas->isEmpty()) {
            return null;
        }
        $lista = $pessoas->first()->lista;
        $autor = $this->autorDaPostagem($lista);
        if (! $autor) {
            Log::warning('Aniversariantes: sem usuário ativo da Gestão de RH para assinar a postagem do dia '.$dia.'.');

            return null;
        }

        return DB::transaction(function () use ($dia, $pessoas, $autor) {
            $registro = PostagemAniversario::create(['dia' => $dia, 'total' => $pessoas->count()]); // trava: dia único
            $post = $this->publicacao->publicarAutomatica($autor, self::TITULO_POSTAGEM, $this->textoDaPostagem($pessoas),
                null, self::ASSUNTO, 'aniversariantes', null, autorizado: true);
            $registro->forceFill(['id_post' => (int) $post->ID_POST])->save();
            $this->postagens = null;

            return $registro;
        });
    }

    /**
     * Garante a postagem de hoje sem nunca quebrar quem chama (agendador, abrir o Integra ou a página, enviar a planilha):
     * tenta publicar e, se falhar, guarda o motivo (situacaoDeHoje) e só tenta de novo sozinho depois de
     * ESPERA_APOS_ERRO_MIN minutos. $forcar (botão "Publicar agora") ignora a espera e devolve o erro.
     */
    public function garantirPostagemDeHoje(bool $forcar = false): ?PostagemAniversario
    {
        $agora = $this->agora();
        $dia = $agora->toDateString();
        if ($agora->format('H:i') < self::POSTAR_A_PARTIR_DE || PostagemAniversario::query()->where('dia', $dia)->exists()) {
            return null;
        }
        $espera = 'aniversariantes.postagem.espera.'.$dia;
        if (! $forcar && Cache::has($espera)) {
            return null;
        }
        try {
            $registro = $this->postarDoDia($agora);
            if ($registro) {
                Cache::forget(self::CHAVE_ERRO);
            }

            return $registro;
        } catch (Throwable $e) {
            Log::error('Aniversariantes: a postagem do dia '.$dia.' no Integra falhou: '.$e->getMessage(), ['exception' => $e]);
            Cache::put(self::CHAVE_ERRO, ['dia' => $dia, 'quando' => now()->toIso8601String(),
                'mensagem' => Str::limit($e->getMessage(), 500)], now()->addDays(2));
            Cache::put($espera, true, now()->addMinutes(self::ESPERA_APOS_ERRO_MIN));
            if ($forcar) {
                throw $e;
            }

            return null;
        }
    }

    /**
     * Situação da postagem de hoje, para a Gestão de RH: publicada | antes | sem_lista | sem_aniversariante |
     * sem_autor | erro | pendente, com o texto explicando.
     *
     * @return array{situacao: string, texto: string, id_post?: int, registro_id?: int, trocar_autor?: bool, conta?: ?string}
     */
    public function situacaoDeHoje(): array
    {
        $agora = $this->agora();
        $dia = $agora->toDateString();
        $registro = PostagemAniversario::query()->where('dia', $dia)->first();
        if ($registro) {
            $autor = Postagem::query()->with('autor')->find((int) $registro->id_post)?->autor;
            $conta = $this->contaIntranet();
            $outro = $conta && $autor && (int) $autor->id !== (int) $conta->id;

            return ['situacao' => 'publicada', 'id_post' => (int) $registro->id_post, 'registro_id' => (int) $registro->id,
                'trocar_autor' => $outro, 'conta' => $conta?->nome,
                'texto' => 'A postagem de hoje já saiu no Integra ('.$registro->total.' aniversariante(s))'
                    .($autor ? ', assinada por '.$autor->nome : '').'.'
                    .($outro ? ' Ela deveria sair pela conta da intranet ('.$conta->nome.').' : '')];
        }
        $lista = $this->listaDoMes((int) $agora->year, (int) $agora->month);
        if (! $lista) {
            return ['situacao' => 'sem_lista', 'texto' => 'Ainda não há lista de '.$this->nomeMes((int) $agora->month, (int) $agora->year)
                .': sem ela não sai a postagem de hoje. Envie a planilha do mês abaixo.'];
        }
        if ($this->doDia($agora)->isEmpty()) {
            return ['situacao' => 'sem_aniversariante', 'texto' => 'Hoje ('.$agora->format('d/m').') não há aniversariante na lista do mês: não sai postagem.'];
        }
        if ($agora->format('H:i') < self::POSTAR_A_PARTIR_DE) {
            return ['situacao' => 'antes', 'texto' => 'A postagem de hoje sai a partir das '.self::POSTAR_A_PARTIR_DE.'.'];
        }
        if (! $this->autorDaPostagem($lista)) {
            return ['situacao' => 'sem_autor', 'texto' => 'Não há quem assine a postagem: conecte a conta remetente em Segurança › Parâmetros do Teams.'];
        }
        $erro = Cache::get(self::CHAVE_ERRO);
        if (is_array($erro) && ($erro['dia'] ?? '') === $dia) {
            return ['situacao' => 'erro', 'texto' => 'A última tentativa falhou: '.($erro['mensagem'] ?? 'erro desconhecido')];
        }

        return ['situacao' => 'pendente', 'texto' => 'A postagem de hoje ainda não saiu: ela sai na próxima conferência (a cada hora) ou agora pelo botão.'];
    }

    /** Texto da postagem (o cartão animado do Integra mostra as fotos; o texto fica para a busca e a lista). */
    public function textoDaPostagem(Collection $pessoas): string
    {
        $um = $pessoas->count() === 1;
        $html = '<p>🎉 Hoje é dia de festa na Alumbra! '.($um ? 'Parabéns ao nosso aniversariante:' : 'Parabéns aos nossos aniversariantes:').'</p><ul>';
        foreach ($pessoas as $p) {
            $html .= '<li><strong>'.e($p->nomeExibicao()).'</strong>'.($p->setor ? ' — '.e($p->setorExibicao()) : '').'</li>';
        }

        return $html.'</ul><p>Muita saúde, alegria e conquistas! 🎂🎈 Deixe aqui o seu recado de parabéns.</p>';
    }

    /**
     * Quem assina a postagem (pedido do usuário em 16/12/2026: "não pode estar vinculado ao meu login"): a conta
     * institucional da intranet, a MESMA conta remetente do Teams (Segurança › Parâmetros do Teams). O usuário do portal
     * dela é achado pelo Entra ID (entra_oid, depois o e-mail) e, se ainda não existe, é cadastrado como as contas
     * importadas do Entra ID (bloqueado e sem perfil: só assina). Sem conta do Teams conectada: a Gestão de RH, como antes.
     */
    public function contaIntranet(): ?Usuario
    {
        $conta = ContaTeams::query()->orderBy('id')->first();
        $oid = trim((string) ($conta->conta_oid ?? ''));
        $email = mb_strtolower(trim((string) ($conta->conta_email ?? '')));
        if ($oid === '' && $email === '') {
            return null;
        }
        $u = ($oid !== '' ? Usuario::query()->where('entra_oid', $oid)->first() : null)
            ?? ($email !== '' ? Usuario::query()->whereRaw('lower(email) = ?', [$email])->first() : null);
        if ($u || $oid === '' || $email === '') {
            return $u;
        }

        return Usuario::query()->create([
            'entra_oid' => $oid, 'entra_tenant_id' => config('services.azure.tenant'),
            'nome' => mb_substr(trim((string) $conta->conta_nome) ?: $email, 0, 255), 'email' => mb_substr($email, 0, 255),
            'perfil' => 'sem_acesso', 'ativo' => false,
        ]);
    }

    /**
     * Troca quem assina uma postagem de aniversário já publicada para a conta da intranet (botão da Gestão de RH).
     * Só a coluna AUTOR da postagem muda; fica o evento no Integra com quem era antes.
     */
    public function assinarComContaIntranet(Usuario $quem, ?PostagemAniversario $registro = null): Usuario
    {
        $this->exigir($this->podeGerenciar($quem));
        $registro ??= PostagemAniversario::query()->where('dia', $this->agora()->toDateString())->whereNotNull('id_post')->first();
        if (! $registro) {
            throw new HttpException(404, 'Não há postagem dos aniversariantes hoje.');
        }
        $conta = $this->contaIntranet();
        if (! $conta) {
            throw ValidationException::withMessages(['conta' => 'Conecte a conta remetente em Segurança › Parâmetros do Teams: é ela que assina os aniversariantes.']);
        }
        $post = Postagem::query()->findOrFail((int) $registro->id_post);
        $antes = (int) $post->AUTOR;
        if ($antes !== (int) $conta->id) {
            DB::transaction(function () use ($post, $antes, $conta, $quem) {
                $post->forceFill(['AUTOR' => $conta->id])->save();
                EventoIntegra::create(['id_post' => $post->ID_POST, 'acao' => 'trocar_autor', 'detalhes' => ['de' => $antes, 'para' => (int) $conta->id,
                    'motivo' => 'Aniversariantes assinados pela conta da intranet'], 'usuario_id' => $quem->id, 'em' => now()]);
            });
        }

        return $conta;
    }

    /**
     * Postagens de aniversário em que o usuário é um dos aniversariantes (ligado ao login, na lista que vale do mês):
     * ele recebe no sino as curtidas e os comentários delas, como o autor.
     *
     * @return list<int>
     */
    public function postagensDe(Usuario $u): array
    {
        if (isset($this->homenageado[(int) $u->id])) {
            return $this->homenageado[(int) $u->id];
        }
        $dias = [];
        foreach (Aniversariante::query()->where('usuario_id', $u->id)->with('lista')->get() as $a) {
            $lista = $a->lista;
            $vale = $lista ? $this->listaDoMes((int) $lista->ano, (int) $lista->mes) : null;
            if ($vale && (int) $vale->id === (int) $lista->id) {
                $dias[] = sprintf('%04d-%02d-%02d', $lista->ano, $lista->mes, $a->dia);
            }
        }

        return $this->homenageado[(int) $u->id] = $dias === [] ? [] : PostagemAniversario::query()->whereIn('dia', $dias)
            ->whereNotNull('id_post')->pluck('id_post')->map(fn ($i) => (int) $i)->values()->all();
    }

    /** Quem assina: a conta da intranet (Teams); sem ela, quem enviou a lista (da Gestão de RH e ativo) ou outro ativo da Gestão de RH. */
    private function autorDaPostagem(?ListaAniversariantes $lista): ?Usuario
    {
        if ($conta = $this->contaIntranet()) {
            return $conta;
        }
        $enviou = $lista?->criado_por_id ? Usuario::query()->find($lista->criado_por_id) : null;
        if ($enviou && $enviou->ativo && $this->podeGerenciar($enviou)) {
            return $enviou;
        }
        $ids = DB::table('usuario_perfis')->where('perfil', 'rh_aniversariantes')->orderBy('usuario_id')->pluck('usuario_id');

        return Usuario::query()->whereIntegerInRaw('id', $ids->map(fn ($i) => (int) $i)->all())->where('ativo', true)
            ->orderBy('id')->get()->first(fn (Usuario $u) => $this->podeGerenciar($u)) ?? ($enviou?->ativo ? $enviou : null);
    }

    private function exigir(bool $pode): void
    {
        if (! $pode) {
            throw new HttpException(403, 'Só quem tem o perfil Controle dos Aniversariantes (Gestão de RH) cuida da lista de aniversariantes.');
        }
    }
}
