<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Calendario;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtributoFerramenta;
use App\Models\Manutencao\Ferramenta;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SugestaoDescricao;
use App\Models\Usuario;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\PainelManutencao;
use App\Support\AcessoOs;
use App\Support\JornadaSemanal;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Cadastros só da manutenção (Administrador de Produção ou de Tecnologia, cada um na sua unidade): áreas executantes,
 * mantenedores (com a jornada, base de hora normal × extra e das horas disponíveis) e o banco de sugestões de descrição.
 * Os demais cadastros (máquinas, usuários, centros de custo) são os comuns do portal. Desativados, nunca excluídos.
 */
class CadastroManutencaoController extends Controller
{
    // ---------- Áreas executantes ----------
    /**
     * Áreas executantes (layout novo de 21/12/2026, prévia aprovada): resumo mensal por área (?mes=AAAA-MM, últimos 12
     * meses; a MESMA conta do Painel, PainelManutencao::linhasDeTempo), filtros (unidade no servidor; "apenas ativas" e
     * busca no navegador), tabela e o painel lateral de edição (as mesmas rotas de gravação).
     */
    public function areas(Request $request, PainelManutencao $painel): View
    {
        [$unidades, $unidade] = $this->filtroUnidade($request);
        $u = $request->user();
        $fuso = HorasManutencao::fuso();
        $atual = CarbonImmutable::now($fuso)->startOfMonth();
        $meses = collect(range(0, 11))->mapWithKeys(fn ($i) => [$atual->subMonths($i)->format('Y-m') => $atual->subMonths($i)])->all();
        $mes = array_key_exists((string) $request->query('mes'), $meses) ? (string) $request->query('mes') : $atual->format('Y-m');
        $areas = AreaExecutante::when($unidade !== '', fn ($q) => $q->whereIn('unidade', [$unidade, 'ambos']))
            ->orderByDesc('ativo')->orderBy('nome')->get();

        // Opções de unidade do painel lateral: as do usuário + as das áreas listadas (o servidor confere ao gravar).
        $opcoesUnidade = Unidades::opcoes($u);
        foreach ($areas as $a) {
            $opcoesUnidade += array_intersect_key(config('oee.unidades'), [(string) $a->unidade => true]);
        }

        return view('manutencao.cadastros.areas', [
            'areas' => $areas,
            'unidades' => $unidades,
            'unidade' => $unidade,
            'meses' => $meses,
            'mes' => $mes,
            'resumo' => $this->resumoMensalAreas($painel, $u, $unidade, $meses[$mes], $areas),
            'opcoesUnidade' => $opcoesUnidade,
            'unidadePadrao' => $unidade !== '' && isset($opcoesUnidade[$unidade]) ? $unidade : Unidades::padrao($u),
            'podeTocar' => fn (AreaExecutante $a) => self::podeAlterarArea($u, $a),
        ]);
    }

    /**
     * Resumo do mês por área: OS concluídas no mês com apontamento, tempo médio de atendimento (abertura → 1º
     * apontamento) e de reparo (1º apontamento → conclusão) — as linhas e médias do Painel (PainelManutencao).
     *
     * @return list<array{area: AreaExecutante, os: int, atendimento: ?float, reparo: ?float}>
     */
    private function resumoMensalAreas(PainelManutencao $painel, Usuario $u, string $unidade, CarbonImmutable $inicioLocal, $areas): array
    {
        $consulta = AcessoOs::filtrar(OrdemServico::query(), $u)
            ->when($unidade !== '', fn ($q) => $q->where('ordens_servico.unidade', $unidade))
            ->whereIn('status', ['concluida', 'encerrada'])
            ->where('concluida_em', '>=', $inicioLocal->utc())->where('concluida_em', '<', $inicioLocal->addMonth()->utc());
        [$linhas] = $painel->linhasDeTempo($consulta);
        $porArea = $linhas->groupBy('area_id');
        $saida = [];
        foreach ($areas as $a) {
            $dela = $porArea[(int) $a->id] ?? collect();
            if (! $a->ativo && $dela->isEmpty()) {
                continue;
            }
            $ind = PainelManutencao::indicadores($dela);
            $saida[] = ['area' => $a, 'os' => $ind['os'], 'atendimento' => $ind['atendimento'], 'reparo' => $ind['reparo']];
        }

        return $saida;
    }

    /**
     * Quem pode alterar a área (e ver o check do celular): administrador da unidade dela; área "Todas" = quem administra
     * mais de uma unidade ou a Manutenção (é lá que o escalonamento acontece).
     */
    public static function podeAlterarArea(Usuario $u, AreaExecutante $a): bool
    {
        return in_array((string) $a->unidade, $u->unidadesParaCadastro(), true)
            || ($a->unidade === 'ambos' && in_array('manutencao', $u->areasAdministradas(), true));
    }

    /**
     * Check "Tocar no celular dos gestores somente máquina parada" (21/12/2026): salva sozinho ao clicar (JSON). Quem
     * e quando = Auditavel (atualizado_por/em); antes → depois no log do portal.
     */
    public function tocarSoMaquinaParada(Request $request, int $area): JsonResponse
    {
        $registro = AreaExecutante::findOrFail($area);
        abort_unless(self::podeAlterarArea($request->user(), $registro), 403, 'Só o administrador da unidade da área altera este check.');
        $dados = $request->validate(['tocar' => ['required', 'boolean']]);
        $antes = (bool) $registro->tocar_so_maquina_parada;
        $depois = (bool) $dados['tocar'];
        if ($antes !== $depois) {
            $registro->update(['tocar_so_maquina_parada' => $depois]);
            Log::info('Área executante: "Tocar no celular dos gestores somente máquina parada" alterado', [
                'area_id' => (int) $registro->id, 'area' => $registro->codigo, 'usuario_id' => (int) $request->user()->id,
                'usuario' => $request->user()->nome, 'antes' => $antes, 'depois' => $depois, 'em' => now()->toIso8601String()]);
        }

        return response()->json(['ok' => true, 'tocar' => $depois,
            'mensagem' => $depois ? 'Salvo: toca no celular só com máquina parada.' : 'Salvo: toca no celular em todos os chamados.']);
    }

    /** @return array{0: list<string>, 1: string} */
    private function filtroUnidade(Request $request): array
    {
        return AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
    }

    public function salvarArea(Request $request, ?int $area = null): RedirectResponse
    {
        $registro = $area ? AreaExecutante::findOrFail($area) : new AreaExecutante;
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $registro->exists ? $registro->unidade : null),
            'codigo' => ['required', 'string', 'max:20', Rule::unique('os_areas_executantes', 'codigo')->ignore($registro->id)],
            'nome' => ['required', 'string', 'max:80'],
            'ativo' => ['required', 'boolean'],
            'meta_atendimento' => ['nullable', 'string', 'max:8'],
            'meta_reparo' => ['nullable', 'string', 'max:8'],
            'escalar_diretor_atendimento' => ['nullable', 'string', 'max:8'],
            'escalar_diretor_reparo' => ['nullable', 'string', 'max:8'],
        ], ['codigo.unique' => 'Já existe uma área com esse código.', 'codigo.required' => 'Informe o código.', 'nome.required' => 'Informe o nome.']);
        // Metas em horas:minutos (ex.: 01:30) gravadas em minutos; vazio = sem meta.
        // Escalar diretor (18/12/2026): minutos depois do aviso ao Gestor de Manutenção; só nas áreas da Manutenção (ou "Todas").
        foreach (['meta_atendimento' => 'Meta de atendimento', 'meta_reparo' => 'Meta de reparo',
            'escalar_diretor_atendimento' => 'Escalar diretor — atendimento', 'escalar_diretor_reparo' => 'Escalar diretor — reparo'] as $campo => $nome) {
            $min = AreaExecutante::minutosDe($dados[$campo] ?? null);
            if (str_starts_with($campo, 'escalar') && ! in_array($dados['unidade'], ['manutencao', 'ambos'], true)) {
                $min = null;
            }
            if ($min === false) {
                throw ValidationException::withMessages([$campo => "{$nome}: use horas:minutos, ex.: 01:30."]);
            }
            $dados[$campo.'_min'] = $min;
            unset($dados[$campo]);
        }
        $novo = ! $registro->exists;
        $registro->fill($dados);
        $mudou = $registro->getDirty();
        $antes = array_intersect_key($registro->getOriginal(), $mudou);
        $registro->save();
        if ($mudou !== []) {
            // Quem e quando = Auditavel; o que mudou (antes → depois) no log do portal (21/12/2026).
            Log::info($novo ? 'Área executante incluída' : 'Área executante alterada', ['area_id' => (int) $registro->id,
                'usuario_id' => (int) $request->user()->id, 'usuario' => $request->user()->nome, 'antes' => $antes, 'depois' => $mudou]);
        }

        // Volta para a lista com o mesmo filtro de unidade (e o mês do resumo).
        return redirect()->route('os.cadastros.areas', array_filter(['unidade' => (string) $request->query('unidade', ''), 'mes' => (string) $request->query('mes', '')]))
            ->with('ok', "Área {$registro->nome} salva.");
    }

    // ---------- Mantenedores ----------
    // O mantenedor é um USUÁRIO do portal (Segurança › Usuários): nome, foto, e-mail e departamento vêm do login
    // (Entra ID). Aqui ficam só os dados da manutenção: áreas executantes, matrícula, centro de custo e jornada.
    public function mantenedores(Request $request): View
    {
        [$unidades, $unidade] = $this->filtroUnidade($request);

        return view('manutencao.cadastros.mantenedores', [
            'mantenedores' => Mantenedor::with(['usuario', 'areas', 'ferramentas' => fn ($q) => $q->where('ativo', true)->orderBy('codigo')])
                ->when($unidade !== '', fn ($q) => $q->whereIn('unidade', [$unidade, 'ambos']))
                ->orderByDesc('ativo')->orderBy('nome')->get(),
            'unidades' => $unidades,
            'unidade' => $unidade,
        ]);
    }

    public function mantenedor(?int $mantenedor = null): View
    {
        $m = $mantenedor ? Mantenedor::with(['usuario', 'areas'])->findOrFail($mantenedor)
            : new Mantenedor(['ativo' => true, 'jornada_inicio' => '07:00', 'jornada_fim' => '17:00', 'intervalo_min' => 60, 'dias_semana' => '12345']);
        // Usuários ativos que ainda não são mantenedores (e o próprio, ao editar).
        $ocupados = Mantenedor::withoutGlobalScopes()->whereNotNull('usuario_id')->when($m->exists, fn ($q) => $q->where('id', '<>', $m->id))->pluck('usuario_id');

        return view('manutencao.cadastros.mantenedor', [
            'm' => $m,
            'usuarios' => Usuario::where('ativo', true)->whereNotIn('id', $ocupados)->orderBy('nome')->get(),
            'areas' => AreaExecutante::where('ativo', true)->orWhereIn('id', $m->exists ? $m->areas->pluck('id') : [])->orderBy('nome')->get(),
            'centros' => AcessoOs::centrosCusto(),
            // Calendários que o usuário enxerga (ativos) + o que o mantenedor já usa.
            'calendarios' => Calendario::where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $m->calendario_id))
                ->orderByDesc('ano')->orderBy('nome')->get(),
            // Ferramentas que podem ser amarradas: as avulsas e as que já estão com ele.
            'ferramentas' => Ferramenta::where('ativo', true)
                ->where(fn ($q) => $q->whereNull('mantenedor_id')->when($m->exists, fn ($q) => $q->orWhere('mantenedor_id', $m->id)))
                ->orderBy('codigo')->get(),
        ]);
    }

    public function salvarMantenedor(Request $request, ?int $mantenedor = null): RedirectResponse
    {
        $m = $mantenedor ? Mantenedor::findOrFail($mantenedor) : new Mantenedor;
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $m->exists ? $m->unidade : null),
            // Cadastro antigo sem login continua editável; os novos precisam do usuário.
            'usuario_id' => [$m->exists && $m->usuario_id === null ? 'nullable' : 'required', 'integer', Rule::exists('usuarios', 'id'),
                Rule::unique('os_mantenedores', 'usuario_id')->ignore($m->id)],
            'matricula' => ['nullable', 'string', 'max:20'],
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => ['integer', Rule::exists('os_areas_executantes', 'id')],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'jornada_inicio' => ['nullable', 'date_format:H:i'],
            'jornada_fim' => ['nullable', 'date_format:H:i'],
            'intervalo_min' => ['required', 'integer', 'between:0,600'],
            ...JornadaSemanal::regras(),
            // Até 3 turnos por dia (turno[dia][n][inicio|fim]), como as máquinas; o turno 1 é obrigatório no dia marcado.
            'turno' => ['nullable', 'array'],
            'turno.*.*.inicio' => ['nullable', 'date_format:H:i'],
            'turno.*.*.fim' => ['nullable', 'date_format:H:i'],
            'dias' => ['required', 'array', 'min:1'],
            'ferramentas' => ['nullable', 'array'], 'ferramentas.*' => ['integer', Rule::exists('os_ferramentas', 'id')],
            'ativo' => ['required', 'boolean'],
            'calendario_id' => ['nullable', 'integer'],
            // Hora homem × hora máquina (formulário antigo sem o campo mantém o gravado).
            'tipo_hora' => ['nullable', Rule::in(array_keys(Mantenedor::TIPOS_HORA))],
        ], [
            'usuario_id.required' => 'Escolha o usuário (login) do mantenedor.',
            'usuario_id.unique' => 'Esse usuário já é mantenedor.',
            'areas.required' => 'Marque pelo menos uma área executante.',
            'dias.required' => 'Marque os dias de trabalho.',
        ]);
        // Calendário: obrigatório para ativar; só os que o usuário enxerga (ativos) ou o que ele já usa.
        // Campo ausente (o formulário sempre envia) mantém o calendário gravado.
        $calendarioId = $request->has('calendario_id') ? ($dados['calendario_id'] ?? null) : $m->calendario_id;
        if ($calendarioId && ! Calendario::whereKey($calendarioId)->where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $m->calendario_id))->exists()) {
            throw ValidationException::withMessages(['calendario_id' => 'Calendário não encontrado ou inativo.']);
        }
        if ($dados['ativo'] && ! $calendarioId) {
            throw ValidationException::withMessages(['calendario_id' => 'Para ativar o mantenedor, escolha o calendário.']);
        }
        // Cada dia marcado com até 3 turnos (a tela); o formulário antigo (horario[dia] / jornada_*) = só o turno 1.
        $jornada = $request->has('turno')
            ? JornadaSemanal::colunasDosTurnos(JornadaSemanal::turnosDoFormulario($dados))
            : JornadaSemanal::colunas(JornadaSemanal::doFormulario($dados)) + ['turnos_semana' => null];
        $usuario = ! empty($dados['usuario_id']) ? Usuario::find($dados['usuario_id']) : null;

        DB::transaction(function () use ($m, $dados, $jornada, $usuario, $calendarioId) {
            $m->fill([
                'unidade' => $dados['unidade'],
                'usuario_id' => $usuario?->id,
                // Cópia do nome do login, para relatórios e para quem não tem usuário.
                'nome' => $usuario?->nome ?: ($m->nome ?: 'Sem nome'),
                'matricula' => $dados['matricula'] ?? null,
                'centro_custo' => $dados['centro_custo'] ?? null,
                ...$jornada,
                'intervalo_min' => $dados['intervalo_min'],
                'ativo' => (bool) $dados['ativo'],
                'calendario_id' => $calendarioId,
                'tipo_hora' => $dados['tipo_hora'] ?? ($m->tipo_hora ?: 'homem'),
            ])->save();
            $m->definirAreas($dados['areas']);
            $this->amarrarFerramentas($m, $dados['ferramentas'] ?? []);
        });

        return redirect()->route('os.cadastros.mantenedores')->with('ok', "Mantenedor {$m->nome} salvo. Jornada: ".HorasManutencao::hhmm(HorasManutencao::de($m)->minutosPorDia()).' por dia.');
    }

    /** Deixa com o mantenedor exatamente estas ferramentas: as desmarcadas voltam a ficar avulsas. */
    private function amarrarFerramentas(Mantenedor $m, array $ids): void
    {
        $ids = array_map('intval', $ids);
        foreach (Ferramenta::withoutGlobalScopes()->where('mantenedor_id', $m->id)->whereNotIn('id', $ids ?: [0])->get() as $f) {
            $f->entregarPara(null);
            $f->save();
        }
        // Só ferramentas avulsas (ou já dele) podem ser amarradas aqui: as de outro mantenedor se trocam pelo cadastro da ferramenta.
        foreach (Ferramenta::withoutGlobalScopes()->whereIn('id', $ids ?: [0])->where(fn ($q) => $q->whereNull('mantenedor_id')->orWhere('mantenedor_id', $m->id))->get() as $f) {
            $f->entregarPara($m->id);
            $f->save();
        }
    }

    // ---------- Equipamentos (tabela os_ferramentas) ----------
    public function ferramentas(Request $request): View
    {
        $situacao = (string) $request->input('situacao', '');
        $busca = trim((string) $request->input('busca', ''));
        [$unidades, $unidade] = $this->filtroUnidade($request);
        // Unidade escolhida: os equipamentos dela e os de "Todas" (vale também para os totais).
        $daUnidade = fn ($q) => $q->when($unidade !== '', fn ($w) => $w->whereIn('unidade', [$unidade, 'ambos']));
        $consulta = Ferramenta::with(['mantenedor.usuario', 'atributos'])->tap($daUnidade)
            ->when($situacao === 'avulsas', fn ($q) => $q->whereNull('mantenedor_id')->where('ativo', true))
            ->when($situacao === 'com_mantenedor', fn ($q) => $q->whereNotNull('mantenedor_id')->where('ativo', true))
            ->when($situacao === 'inativas', fn ($q) => $q->where('ativo', false))
            ->when($request->integer('mantenedor'), fn ($q, $id) => $q->where('mantenedor_id', $id))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "%{$busca}%")->orWhere('descricao', 'like', "%{$busca}%")
                ->orWhere('marca_modelo', 'like', "%{$busca}%")->orWhere('numero_serie', 'like', "%{$busca}%")
                // Busca também nos atributos (ex.: digitar o IP).
                ->orWhereHas('atributos', fn ($a) => $a->where('valor', 'like', "%{$busca}%")->orWhere('nome', 'like', "%{$busca}%"))));
        $totais = [
            'todas' => Ferramenta::tap($daUnidade)->where('ativo', true)->count(),
            'avulsas' => Ferramenta::tap($daUnidade)->where('ativo', true)->whereNull('mantenedor_id')->count(),
            'com_mantenedor' => Ferramenta::tap($daUnidade)->where('ativo', true)->whereNotNull('mantenedor_id')->count(),
        ];

        return view('manutencao.cadastros.ferramentas', [
            'ferramentas' => $consulta->orderByDesc('ativo')->orderBy('codigo')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca, 'totais' => $totais,
            'mantenedores' => AcessoOs::mantenedores(), 'mantenedorFiltro' => $request->integer('mantenedor') ?: null,
            'unidades' => $unidades, 'unidade' => $unidade,
        ]);
    }

    public function ferramenta(?int $ferramenta = null): View
    {
        return view('manutencao.cadastros.ferramenta', [
            'f' => $ferramenta ? Ferramenta::with(['mantenedor.usuario', 'atributos'])->findOrFail($ferramenta) : new Ferramenta(['ativo' => true]),
            'mantenedores' => AcessoOs::mantenedores(),
            // Nomes já usados (sugestões ao digitar, para todos escreverem "IP" do mesmo jeito).
            'nomesAtributos' => AtributoFerramenta::query()->select('nome')->distinct()->orderBy('nome')->limit(200)->pluck('nome'),
        ]);
    }

    public function salvarFerramenta(Request $request, ?int $ferramenta = null): RedirectResponse
    {
        $f = $ferramenta ? Ferramenta::findOrFail($ferramenta) : new Ferramenta;
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $f->exists ? $f->unidade : null),
            'codigo' => ['required', 'string', 'max:30', Rule::unique('os_ferramentas', 'codigo')->ignore($f->id)],
            'descricao' => ['required', 'string', 'max:150'],
            'marca_modelo' => ['nullable', 'string', 'max:100'],
            'numero_serie' => ['nullable', 'string', 'max:60'],
            'mantenedor_id' => ['nullable', 'integer', Rule::exists('os_mantenedores', 'id')],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
            'atributos' => ['nullable', 'array', 'max:100'],
            'atributos.*.nome' => ['nullable', 'string', 'max:60', 'required_with:atributos.*.valor'],
            'atributos.*.valor' => ['nullable', 'string', 'max:255'],
        ], ['codigo.required' => 'Informe o código ou patrimônio.', 'codigo.unique' => 'Já existe um equipamento com esse código.',
            'descricao.required' => 'Informe a descrição.', 'atributos.*.nome.required_with' => 'Informe o nome do atributo (ex.: IP).',
            'atributos.*.nome.max' => 'Nome do atributo: até 60 letras.', 'atributos.*.valor.max' => 'Valor do atributo: até 255 letras.']);
        DB::transaction(function () use ($f, $dados) {
            $f->fill(collect($dados)->except(['mantenedor_id', 'atributos'])->all());
            $f->entregarPara($dados['mantenedor_id'] ?? null);
            $f->save();
            $f->gravarAtributos($dados['atributos'] ?? []);
        });

        return redirect()->route('os.cadastros.ferramentas')->with('ok', "Equipamento {$f->codigo} salvo".($f->mantenedor_id ? ' com '.$f->mantenedor?->nomeExibicao() : ' (avulso)').'.');
    }

    // ---------- Sugestões de descrição ----------
    public function sugestoes(Request $request): View
    {
        // Unidade (18/12/2026): o bloco de cada unidade no menu abre só as sugestões dela (e as de "Todas").
        [, $unidadeMenu] = $this->filtroUnidade($request);

        return view('manutencao.cadastros.sugestoes', [
            'unidadeMenu' => $unidadeMenu,
            'sugestoes' => SugestaoDescricao::with(['maquina', 'local'])->when($unidadeMenu !== '', fn ($q) => $q->whereIn('unidade', [$unidadeMenu, 'ambos']))
                ->orderByDesc('ativo')->orderBy('texto')->get(),
            'nova' => new SugestaoDescricao(['ativo' => true]),
            // Máquina e local opcionais (10/12/2026): a tela mostra só os da unidade escolhida em cada linha.
            'maquinas' => AcessoOs::maquinasParaChamado(),
            'locais' => AcessoOs::locais(),
        ]);
    }

    public function salvarSugestao(Request $request, ?int $sugestao = null): RedirectResponse
    {
        $registro = $sugestao ? SugestaoDescricao::findOrFail($sugestao) : new SugestaoDescricao;
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $registro->exists ? $registro->unidade : null),
            'texto' => ['required', 'string', 'max:200'],
            'maquina_id' => ['nullable', 'integer'],
            'local_id' => ['nullable', 'integer'],
            'ativo' => ['required', 'boolean'],
        ], ['texto.required' => 'Escreva a sugestão.']);
        // Máquina e local: opcionais, só os que o usuário enxerga e da mesma unidade da sugestão (ou "Todas").
        $daUnidade = fn ($un) => $dados['unidade'] === 'ambos' || in_array($un, [$dados['unidade'], 'ambos'], true);
        foreach (['maquina_id' => AcessoOs::maquinasParaChamado(), 'local_id' => AcessoOs::locais()] as $campo => $lista) {
            $id = (int) ($dados[$campo] ?? 0);
            $dados[$campo] = $id ?: null;
            if ($id && ! $lista->contains(fn ($x) => (int) $x->id === $id && $daUnidade($x->unidade))) {
                throw ValidationException::withMessages([$campo => ($campo === 'maquina_id' ? 'Escolha uma máquina' : 'Escolha um local').' da unidade da sugestão.']);
            }
        }
        $registro->fill($dados)->save();

        return redirect()->route('os.cadastros.sugestoes')->with('ok', 'Sugestão salva.');
    }
}
