<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Calendario;
use App\Models\CentroCusto;
use App\Models\DispositivoIot;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Support\JornadaSemanal;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administração > Máquinas. Só administradores. Máquinas são desativadas, nunca excluídas.
 * Tabela mista com o Protheus (SHB): nas máquinas que vieram de lá, código, nome e centro de custo não se editam
 * aqui; o usuário completa o resto e ativa. Para ativar é preciso ter linha.
 */
class MaquinaController extends Controller
{
    public function index(Request $request): View
    {
        $busca = trim((string) $request->query('busca'));
        $situacao = (string) $request->query('situacao');
        // Filtro por área: só as áreas que o usuário enxerga (o escopo global já esconde as outras).
        $visiveis = $request->user()->unidadesVisiveis();
        $unidadesFiltro = $visiveis === null ? Unidades::areas() : array_values(array_intersect(Unidades::areas(), $visiveis));
        $unidade = in_array($request->query('unidade'), $unidadesFiltro, true) ? (string) $request->query('unidade') : '';
        $aguardando = fn ($q) => $q->whereNotNull('r_e_c_n_o_')->where('ativo', false)->where('d_e_l_e_t_', '<>', '*');

        return view('admin.maquinas.index', [
            'busca' => $busca,
            'situacao' => $situacao,
            'unidade' => $unidade,
            'unidadesFiltro' => $unidadesFiltro,
            'maquinas' => Maquina::with(['linha.planta', 'centroCusto', 'iot1Dispositivo', 'iot2Dispositivo', 'iot3Dispositivo', 'ordemProducao'])
                ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('nome', 'like', "%{$busca}%")->orWhere('codigo', 'like', "%{$busca}%")))
                // A área escolhida e as máquinas de "Todas" (ambos), que também são dela.
                ->when($unidade !== '', fn ($q) => $q->whereIn('unidade', [$unidade, 'ambos']))
                ->when($situacao === 'aguardando', $aguardando)
                ->when($situacao === 'ativas', fn ($q) => $q->where('ativo', true))
                ->when($situacao === 'excluidas', fn ($q) => $q->where('d_e_l_e_t_', '*'))
                ->orderByDesc('ativo')->orderBy('nome')->paginate(25)->withQueryString(),
            'qtdAguardando' => Maquina::where($aguardando)->count(),
            'temLinhas' => Linha::where('ativo', true)->exists(),
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new Maquina(['ativo' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $maquina = new Maquina;
        $aviso = $this->salvar($request, $maquina);

        return redirect()->route('admin.maquinas.index')->with('ok', trim("Máquina {$maquina->nome} cadastrada. ".$aviso));
    }

    public function edit(Maquina $maquina): View
    {
        return $this->formulario($maquina);
    }

    public function update(Request $request, Maquina $maquina): RedirectResponse
    {
        $aviso = $this->salvar($request, $maquina);

        return redirect()->route('admin.maquinas.index')->with('ok', trim("Máquina {$maquina->nome} atualizada. ".$aviso));
    }

    private function formulario(Maquina $maquina): View
    {
        return view('admin.maquinas.form', [
            'maquina' => $maquina,
            'linhas' => Linha::with(['planta' => fn ($q) => $q->withoutGlobalScopes()])
                ->where(fn ($q) => $q->where('ativo', true)->orWhere('id', $maquina->linha_id))
                ->get()->sortBy(fn ($l) => $l->planta?->nome.' '.$l->nome)->groupBy(fn ($l) => $l->planta?->nome ?? 'Sem planta'),
            // Mesmo código pode existir em mais de uma filial: a lista mostra um por código.
            'centros' => CentroCusto::selecionaveis()->orderBy('ctt_custo')->get()
                ->unique(fn ($c) => $c->codigo())->values(),
            // Combo dos canais IoT: dispositivos ativos + os que a máquina já usa (mesmo se desativados depois).
            // Calendários que o usuário enxerga (ativos) + o que a máquina já usa.
            'calendarios' => Calendario::where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $maquina->calendario_id))
                ->orderByDesc('ano')->orderBy('nome')->get(),
            'dispositivos' => DispositivoIot::where(fn ($q) => $q->where('ativo', true)
                ->orWhereIn('id', array_filter(array_map(fn ($n) => $maquina->{"iot{$n}_dispositivo_id"}, Maquina::CANAIS_IOT))))
                ->orderBy('nome')->get(),
        ]);
    }

    /**
     * A linha (pela unidade da planta dela) tem de ser da mesma unidade da máquina: máquina da Tecnologia só em planta
     * da Tecnologia. Planta "Todas" serve a qualquer unidade, e máquina "Todas" aceita qualquer planta.
     */
    private function conferirLinhaDaUnidade(array $dados, Maquina $maquina): void
    {
        $linhaId = $dados['linha_id'] ?? null;
        $unidade = $dados['unidade'] ?? $maquina->unidade ?? 'manutencao';
        if (! $linhaId || $unidade === 'ambos') {
            return;
        }
        $linha = Linha::withoutGlobalScopes()->with(['planta' => fn ($q) => $q->withoutGlobalScopes()])->find($linhaId);
        $daLinha = self::unidadeDaLinha($linha);
        if (! in_array($daLinha, [$unidade, 'ambos'], true)) {
            $rotulos = config('oee.unidades');
            throw ValidationException::withMessages(['linha_id' => 'A linha escolhida é de uma planta da unidade '
                .($rotulos[$daLinha] ?? $daLinha).'. Para uma máquina da unidade '.($rotulos[$unidade] ?? $unidade)
                .', escolha uma linha de planta dessa unidade.']);
        }
    }

    /** Unidade que vale para a linha: a da planta dela (ou a da própria linha, se não tiver planta). */
    public static function unidadeDaLinha(?Linha $linha): string
    {
        return (string) ($linha?->planta?->unidade ?? $linha?->unidade ?? 'manutencao');
    }

    /**
     * Micro/macro parada do formulário (segundos com até 3 casas) → colunas em milissegundos + as antigas em segundos
     * inteiros, que as versões antigas do Integrador MQTT ainda leem (mínimo 1 e macro > micro, como a CHECK do banco).
     * Campo ausente do formulário: nada muda.
     */
    public static function temposDeParada(array $dados): array
    {
        $colunas = [];
        $micro = array_key_exists('micro_parada_s', $dados) ? $dados['micro_parada_s'] : false;
        $macro = array_key_exists('macro_parada_s', $dados) ? $dados['macro_parada_s'] : false;
        $ms = fn ($v) => $v === null || $v === '' ? null : (int) round((float) $v * 1000);
        if ($micro !== false) {
            $colunas['micro_parada_ms'] = $ms($micro);
            $colunas['micro_parada_s'] = $colunas['micro_parada_ms'] === null ? null : max(1, (int) round($colunas['micro_parada_ms'] / 1000));
        }
        if ($macro !== false) {
            $colunas['macro_parada_ms'] = $ms($macro);
            $colunas['macro_parada_s'] = $colunas['macro_parada_ms'] === null ? null
                : max(((int) ($colunas['micro_parada_s'] ?? 0)) + 1, (int) round($colunas['macro_parada_ms'] / 1000));
        }

        return $colunas;
    }

    /** @return string|null aviso (ex.: máquina inativada por ficar sem canal IoT) */
    private function salvar(Request $request, Maquina $maquina): ?string
    {
        $regras = [
            'unidade' => Unidades::regras($request->user(), $maquina->exists ? $maquina->unidade : null),
            'linha_id' => ['nullable', 'required_if:ativo,1', 'integer', Rule::exists('linhas', 'id')],
            'codigo' => ['required', 'string', 'max:30', Rule::unique('maquinas', 'codigo')->ignore($maquina->id)],
            'nome' => ['required', 'string', 'max:120'],
            'fabricante' => ['nullable', 'string', 'max:120'],
            'modelo' => ['nullable', 'string', 'max:120'],
            'ciclo_ideal_s' => ['nullable', 'numeric', 'gt:0', 'max:86400'],
            'centro_custo' => ['nullable', 'string', 'max:20', Rule::exists('centros_custo', 'ctt_custo')],
            // segundos com até 3 casas (0,5 = 500 ms; máquinas com mais de uma peça por segundo)
            'micro_parada_s' => ['nullable', 'numeric', 'decimal:0,3', 'min:0.001', 'max:86400'],
            'macro_parada_s' => ['nullable', 'numeric', 'decimal:0,3', 'min:0.001', 'max:86400'],
            'ativo' => ['required', 'boolean'],
            'liberado_ss' => ['nullable', 'boolean'],
            'situacao' => ['nullable', Rule::in(array_keys(Maquina::SITUACOES))],
            // Calendário e jornada: obrigatórios para ativar (conferido abaixo).
            'calendario_id' => ['nullable', 'integer'],
            ...JornadaSemanal::regras(),
            // Até 3 turnos por dia (turno[dia][n][inicio|fim]); a tela de máquinas usa só estes.
            'turno' => ['nullable', 'array'],
            'turno.*.*.inicio' => ['nullable', 'date_format:H:i'],
            'turno.*.*.fim' => ['nullable', 'date_format:H:i'],
            'jornada_inicio' => ['nullable', 'date_format:H:i'],
            'jornada_fim' => ['nullable', 'date_format:H:i'],
            'ordem_producao' => ['nullable', 'string', 'max:20'],
        ];
        foreach (Maquina::CANAIS_IOT as $n) {
            // Dispositivo ativo do cadastro (ou o que a máquina já usa, mesmo que tenha sido desativado depois).
            $regras["iot{$n}_dispositivo_id"] = ['nullable', 'integer', "required_with:iot{$n}_canal,iot{$n}_tipo",
                Rule::exists('dispositivos_iot', 'id')->where(fn ($q) => $q->where('ativo', true)
                    ->orWhere('id', (int) $maquina->{"iot{$n}_dispositivo_id"}))];
            // Canal: um dos 6 canais do dispositivo (oee.iot_canais); o texto antigo que a máquina já tinha continua aceito.
            $regras["iot{$n}_canal"] = ['nullable', 'string', 'max:100', "required_with:iot{$n}_dispositivo_id,iot{$n}_tipo",
                Rule::in(array_values(array_filter([...config('oee.iot_canais', []), $maquina->{"iot{$n}_canal"}])))];
            $regras["iot{$n}_tipo"] = ['nullable', Rule::in(array_keys(Maquina::TIPOS_CANAL)), "required_with:iot{$n}_dispositivo_id,iot{$n}_canal"];
        }

        $mensagens = [
            'linha_id.required_if' => 'Para ativar a máquina, escolha a linha.',
            'linha_id.exists' => 'Linha não encontrada.',
            'codigo.required' => 'Informe o código da máquina.',
            'codigo.unique' => 'Já existe uma máquina com esse código.',
            'nome.required' => 'Informe o nome da máquina.',
            'ciclo_ideal_s.gt' => 'O ciclo ideal deve ser maior que zero.',
            'ciclo_ideal_s.numeric' => 'O ciclo ideal deve ser um número (segundos por peça).',
            'centro_custo.exists' => 'Centro de custo não cadastrado.',
            'micro_parada_s.numeric' => 'A micro parada deve ser um número de segundos (ex.: 0.5 = 500 milissegundos).',
            'macro_parada_s.numeric' => 'A macro parada deve ser um número de segundos (ex.: 0.5 = 500 milissegundos).',
            'micro_parada_s.decimal' => 'A micro parada aceita no máximo 3 casas decimais (milissegundos).',
            'macro_parada_s.decimal' => 'A macro parada aceita no máximo 3 casas decimais (milissegundos).',
            '*.min' => 'Os tempos de parada devem ser maiores que zero.',
            '*.max' => 'Texto ou número muito grande.',
        ];
        foreach (Maquina::CANAIS_IOT as $n) {
            $mensagens["iot{$n}_dispositivo_id.required_with"] = "IoT {$n}: escolha o dispositivo IoT.";
            $mensagens["iot{$n}_dispositivo_id.exists"] = "IoT {$n}: dispositivo IoT não encontrado ou inativo.";
            $mensagens["iot{$n}_canal.required_with"] = "IoT {$n}: informe o canal IoT.";
            $mensagens["iot{$n}_tipo.required_with"] = "IoT {$n}: escolha o tipo do canal.";
            $mensagens["iot{$n}_tipo.in"] = "IoT {$n}: tipo de canal inválido.";
            $mensagens["iot{$n}_canal.in"] = "IoT {$n}: escolha um dos canais do dispositivo (chd1_value a chd6_value).";
        }

        // Máquina do Protheus: código, nome e centro de custo vêm da SHB e não são alterados aqui.
        if ($maquina->doProtheus()) {
            unset($regras['codigo'], $regras['nome'], $regras['centro_custo']);
        }

        $dados = $request->validate($regras, $mensagens);
        // "Liberado para SS" é só das máquinas do Protheus (nas do portal fica como está).
        if ($maquina->doProtheus()) {
            $dados['liberado_ss'] = (bool) ($dados['liberado_ss'] ?? true);
        } else {
            unset($dados['liberado_ss']);
        }
        if ($maquina->excluidaNoProtheus() && $dados['ativo']) {
            throw ValidationException::withMessages(['ativo' => 'Esta máquina foi excluída no Protheus e não pode ser ativada.']);
        }
        if (isset($dados['micro_parada_s'], $dados['macro_parada_s']) && (float) $dados['macro_parada_s'] <= (float) $dados['micro_parada_s']) {
            throw ValidationException::withMessages(['macro_parada_s' => 'A macro parada deve ser maior que a micro parada.']);
        }
        $dados = array_merge($dados, self::temposDeParada($dados));
        foreach (Maquina::CANAIS_IOT as $n) {
            // Só o que veio do formulário (campo ausente não apaga o canal gravado).
            if (array_key_exists("iot{$n}_canal", $dados)) {
                $dados["iot{$n}_canal"] = isset($dados["iot{$n}_canal"]) ? trim($dados["iot{$n}_canal"]) : null;
            }
        }
        $this->conferirCanaisRepetidos($dados, $maquina);
        $this->conferirLinhaDaUnidade($dados, $maquina);

        // Calendário (dos que o usuário enxerga e ativos, ou o que a máquina já usa), dias da semana e horário.
        $calendarioId = $dados['calendario_id'] ?? null;
        if ($calendarioId && ! Calendario::whereKey($calendarioId)->where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $maquina->calendario_id))->exists()) {
            throw ValidationException::withMessages(['calendario_id' => 'Calendário não encontrado ou inativo.']);
        }
        // Dias da semana com até 3 turnos cada (turno[dia][n]); o formulário antigo (horario[dia] / jornada_*) = 1 turno.
        if ($request->has('turno')) {
            $dados = array_merge($dados, JornadaSemanal::colunasDosTurnos(JornadaSemanal::turnosDoFormulario($dados)));
        } elseif (array_key_exists('dias', $dados) || $request->has('jornada_inicio') || $request->has('horario')) {
            $dados = array_merge($dados, JornadaSemanal::colunas(JornadaSemanal::doFormulario($dados)), ['turnos_semana' => null]);
        }
        unset($dados['dias'], $dados['horario'], $dados['turno']);
        // Calendário, jornada e canal IoT só são exigidos das máquinas da Manutenção (Maquina::exigeIotECalendario).
        $exige = $maquina->exigeIotECalendario($dados['unidade'] ?? null);
        if ($dados['ativo'] && $exige) {
            $faltam = array_filter([
                'calendario_id' => ($calendarioId ?? $maquina->calendario_id) ? null : 'Para ativar a máquina, escolha o calendário.',
                'dias' => (array_key_exists('dias_semana', $dados) ? $dados['dias_semana'] : $maquina->dias_semana)
                    ? null : 'Para ativar a máquina, marque os dias da semana em que ela trabalha e o horário de cada um.',
            ]);
            if ($faltam) {
                throw ValidationException::withMessages($faltam);
            }
        }

        // Ativa só com pelo menos um canal IoT (dispositivo ATIVO + canal). Se a máquina estava ativa e ficou sem
        // canal (o canal foi apagado), ela passa a INATIVA.
        $aviso = null;
        if ($dados['ativo'] && $exige && ! $maquina->temCanalIotAtivo($dados)) {
            if (! $maquina->exists || ! $maquina->ativo) {
                throw ValidationException::withMessages(['ativo' => 'Para ativar a máquina, informe pelo menos um canal IoT (dispositivo IoT ativo + canal).']);
            }
            $dados['ativo'] = false;
            $aviso = 'A máquina ficou sem canal IoT ativo e foi INATIVADA.';
        }

        // OP atual, pelo número (C2_NUM + C2_ITEM + C2_SEQUEN). Vazio = máquina sem OP.
        $numeroOp = trim((string) ($dados['ordem_producao'] ?? ''));
        unset($dados['ordem_producao']);
        $op = null;
        if ($numeroOp !== '') {
            $op = OrdemProducao::where('numero', $numeroOp)->where('d_e_l_e_t_', '<>', '*')->orderBy('status')->first();
            if (! $op) {
                throw ValidationException::withMessages(['ordem_producao' => "Ordem de produção {$numeroOp} não encontrada."]);
            }
            if ($op->status === 'fechada' && (int) $op->id !== (int) $maquina->ordem_producao_id) {
                throw ValidationException::withMessages(['ordem_producao' => "A ordem de produção {$numeroOp} está fechada no Protheus."]);
            }
        }
        $dados['ordem_producao_id'] = $op?->id;
        // Situação mudada no cadastro: vale a partir de agora e deixa de seguir a legenda do último apontamento.
        $dados['situacao'] = ($dados['situacao'] ?? null) ?: null;
        if ($dados['situacao'] !== $maquina->situacao) {
            $dados['situacao_desde'] = $dados['situacao'] ? now() : null;
            $dados['situacao_legenda_id'] = null;
        }

        $maquina->fill($dados)->save();

        return $aviso;
    }

    /**
     * O mesmo canal (ID IoT + canal) não pode ser usado duas vezes: a produção seria contada em dobro.
     */
    private function conferirCanaisRepetidos(array $dados, Maquina $maquina): void
    {
        $usados = [];
        foreach (Maquina::CANAIS_IOT as $n) {
            if (empty($dados["iot{$n}_dispositivo_id"])) {
                continue;
            }
            $chave = $dados["iot{$n}_dispositivo_id"].'|'.mb_strtolower($dados["iot{$n}_canal"]);
            if (isset($usados[$chave])) {
                throw ValidationException::withMessages(["iot{$n}_canal" => "IoT {$n} repete o canal do IoT {$usados[$chave]}."]);
            }
            $usados[$chave] = $n;

            foreach (Maquina::CANAIS_IOT as $m) {
                $outra = Maquina::withoutGlobalScopes()->where("iot{$m}_dispositivo_id", $dados["iot{$n}_dispositivo_id"])->where("iot{$m}_canal", $dados["iot{$n}_canal"])
                    ->when($maquina->exists, fn ($q) => $q->whereKeyNot($maquina->id))->first(['id', 'nome']);
                if ($outra) {
                    $nomeDispositivo = DispositivoIot::withoutGlobalScopes()->whereKey($dados["iot{$n}_dispositivo_id"])->value('nome');
                    throw ValidationException::withMessages(["iot{$n}_canal" => "IoT {$n}: o canal {$nomeDispositivo} / {$dados["iot{$n}_canal"]} já está na máquina {$outra->nome}."]);
                }
            }
        }
    }
}
