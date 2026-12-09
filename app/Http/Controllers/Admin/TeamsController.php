<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Teams\ContaRemetenteTeams;
use App\Services\Teams\MensageiroTeams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Segurança › Parâmetros do Teams (pedido do usuário em 09/12/2026; só o Administrador de Tecnologia): conecta a conta
 * remetente, envia uma mensagem de teste para um usuário ou grupo do Teams e mostra o histórico. É a base para os
 * avisos, relatórios e mensagens agendadas (próxima etapa).
 */
class TeamsController extends Controller
{
    public function __construct(private readonly ContaRemetenteTeams $conta, private readonly MensageiroTeams $mensageiro) {}

    public function index(): View
    {
        return view('admin.teams', [
            'conta' => $this->conta->conta(),
            'conectada' => $this->conta->conectada(),
            'retorno' => $this->conta->retorno(),
            'escopos' => ContaRemetenteTeams::ESCOPOS,
            'usuarios' => MensageiroTeams::usuariosDestino(),
            'historico' => MensagemTeams::with(['usuario:id,nome', 'enviadoPor:id,nome'])->orderByDesc('id')->paginate(30),
        ]);
    }

    public function conectar(Request $request): RedirectResponse
    {
        try {
            $state = Str::random(40);
            $request->session()->put('teams_state', $state);

            return redirect()->away($this->conta->urlConectar($state));
        } catch (RuntimeException $e) {
            return redirect()->route('admin.teams')->with('erro', $e->getMessage());
        }
    }

    /** Retorno do login da Microsoft (endereço cadastrado no registro do app). */
    public function retorno(Request $request): RedirectResponse
    {
        $state = (string) $request->session()->pull('teams_state', '');
        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('admin.teams')->with('erro', 'A conexão expirou ou veio de outro lugar. Tente conectar de novo.');
        }
        if ($request->filled('error')) {
            return redirect()->route('admin.teams')->with('erro', 'A Microsoft não autorizou: '.Str::limit((string) ($request->query('error_description') ?: $request->query('error')), 300));
        }
        try {
            $c = $this->conta->concluir((string) $request->query('code'), $request->user());
        } catch (RuntimeException $e) {
            return redirect()->route('admin.teams')->with('erro', $e->getMessage());
        }

        return redirect()->route('admin.teams')->with('ok', "Conta remetente conectada: {$c->conta_nome} ({$c->conta_email}).");
    }

    public function desconectar(): RedirectResponse
    {
        $this->conta->desconectar();

        return redirect()->route('admin.teams')->with('ok', 'Conta remetente desconectada. Nenhuma mensagem sai até conectar de novo.');
    }

    /** Equipes/canais e chats em grupo da conta remetente (JSON; a tela carrega ao escolher "Grupo do Teams"). */
    public function grupos(Request $request): JsonResponse
    {
        try {
            return response()->json(['grupos' => $this->mensageiro->gruposDoTeams($request->boolean('atualizar'))]);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    public function enviar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'destino' => ['required', Rule::in(['usuario', 'grupo'])],
            'usuario_id' => ['required_if:destino,usuario', 'nullable', 'integer'],
            'grupo' => ['required_if:destino,grupo', 'nullable', 'string', 'max:400'],
            'grupo_nome' => ['nullable', 'string', 'max:300'],
            'texto' => ['required', 'string', 'max:'.MensageiroTeams::TEXTO_MAX],
        ], [], ['usuario_id' => 'usuário', 'grupo' => 'grupo do Teams', 'texto' => 'mensagem']);

        if ($dados['destino'] === 'usuario') {
            $destino = MensageiroTeams::usuariosDestino()->firstWhere('id', (int) $dados['usuario_id']);
            if (! $destino) {
                return back()->withInput()->withErrors(['usuario_id' => 'Escolha um usuário ativo que já entrou pelo Office 365.']);
            }
            $msg = $this->mensageiro->paraUsuario(Usuario::find($destino->id), $dados['texto'], $request->user());
        } else {
            $msg = $this->mensageiro->paraGrupo($dados['grupo'], (string) ($dados['grupo_nome'] ?: 'Grupo do Teams'), $dados['texto'], $request->user());
        }

        return $msg->status === 'enviada'
            ? redirect()->route('admin.teams')->with('ok', "Mensagem enviada para {$msg->destino_nome}.")
            : back()->withInput()->with('erro', "Não enviada para {$msg->destino_nome}: {$msg->erro}");
    }
}
