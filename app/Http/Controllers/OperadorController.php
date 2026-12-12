<?php

namespace App\Http\Controllers;

use App\Models\Calendario;
use App\Models\Operador;
use App\Models\Usuario;
use App\Support\AcessoOs;
use App\Support\JornadaSemanal;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Produção › Operadores (pedido do usuário em 12/12/2026): o operador é um USUÁRIO do portal, como o mantenedor, com
 * unidade, matrícula, centro de custo, calendário e até 3 turnos por dia. Só os ativos daqui aparecem como operador
 * responsável no apontamento de produção (App\Services\OperadorResponsavel), até o fim do turno dele; no aplicativo,
 * fora do turno (com tolerância) o acesso é encerrado (App\Services\Aplicativo\HorarioAcessoApp).
 * Consulta para quem tem a permissão; incluir e editar só os administradores. Desativado, nunca excluído.
 */
class OperadorController extends Controller
{
    public function index(Request $request): View
    {
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
        $busca = trim((string) $request->query('q', ''));

        return view('operadores.index', [
            'operadores' => Operador::with(['usuario', 'calendario'])
                ->when($unidade !== '', fn ($q) => $q->whereIn('unidade', [$unidade, 'ambos']))
                ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'like', '%'.$busca.'%')->orWhere('matricula', 'like', '%'.$busca.'%')))
                ->orderByDesc('ativo')->orderBy('nome')->get(),
            'unidades' => $unidades,
            'unidade' => $unidade,
            'busca' => $busca,
            'podeEditar' => $request->user()->ehAdmin(),
        ]);
    }

    public function form(?int $operador = null): View
    {
        $o = $operador ? Operador::with(['usuario'])->findOrFail($operador)
            : new Operador(['ativo' => true, 'intervalo_min' => 60, 'dias_semana' => '12345']);
        $ocupados = Operador::withoutGlobalScopes()->when($o->exists, fn ($q) => $q->where('id', '<>', $o->id))->pluck('usuario_id');

        return view('operadores.form', [
            'o' => $o,
            'usuarios' => Usuario::where('ativo', true)->whereNotIn('id', $ocupados)->orderBy('nome')->get(),
            'centros' => AcessoOs::centrosCusto(),
            'calendarios' => Calendario::where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $o->calendario_id))
                ->orderByDesc('ano')->orderBy('nome')->get(),
        ]);
    }

    public function salvar(Request $request, ?int $operador = null): RedirectResponse
    {
        $o = $operador ? Operador::findOrFail($operador) : new Operador;
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $o->exists ? $o->unidade : null),
            'usuario_id' => ['required', 'integer', Rule::exists('usuarios', 'id'), Rule::unique('operadores', 'usuario_id')->ignore($o->id)],
            'matricula' => ['nullable', 'string', 'max:20'],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'intervalo_min' => ['required', 'integer', 'between:0,600'],
            ...JornadaSemanal::regras(),
            'turno' => ['nullable', 'array'],
            'turno.*.*.inicio' => ['nullable', 'date_format:H:i'],
            'turno.*.*.fim' => ['nullable', 'date_format:H:i'],
            'dias' => ['required', 'array', 'min:1'],
            'ativo' => ['required', 'boolean'],
            'calendario_id' => ['nullable', 'integer'],
        ], [
            'usuario_id.required' => 'Escolha o usuário (login) do operador.',
            'usuario_id.unique' => 'Esse usuário já está cadastrado como operador.',
            'dias.required' => 'Marque os dias de trabalho.',
        ]);
        $calendarioId = $dados['calendario_id'] ?? null;
        if ($calendarioId && ! Calendario::whereKey($calendarioId)->where(fn ($q) => $q->where('ativo', true)->orWhere('id', (int) $o->calendario_id))->exists()) {
            throw ValidationException::withMessages(['calendario_id' => 'Calendário não encontrado ou inativo.']);
        }
        if ($dados['ativo'] && ! $calendarioId) {
            throw ValidationException::withMessages(['calendario_id' => 'Para ativar o operador, escolha o calendário.']);
        }
        $usuario = Usuario::findOrFail((int) $dados['usuario_id']);
        if ($dados['ativo'] && ! $usuario->ativo) {
            throw ValidationException::withMessages(['usuario_id' => "{$usuario->nome} está bloqueado em Segurança › Usuários: desbloqueie antes de ativar o operador."]);
        }
        $jornada = JornadaSemanal::colunasDosTurnos(JornadaSemanal::turnosDoFormulario($dados));

        $o->fill([
            'unidade' => $dados['unidade'],
            'usuario_id' => $usuario->id,
            'nome' => $usuario->nome,
            'matricula' => $dados['matricula'] ?? null,
            'centro_custo' => $dados['centro_custo'] ?? null,
            ...$jornada,
            'intervalo_min' => $dados['intervalo_min'],
            'ativo' => (bool) $dados['ativo'],
            'calendario_id' => $calendarioId,
        ])->save();

        $aviso = $usuario->temPerfil('operador') ? '' : ' Atenção: para usar a função Máquinas do aplicativo, dê também o perfil Operador em Segurança › Usuários.';

        return redirect()->route('operadores.index')->with('ok', "Operador {$o->nome} salvo.".$aviso);
    }
}
