<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Teams\BotTeams;
use App\Services\Teams\ContaRemetenteTeams;
use App\Services\Teams\GatilhosTeams;
use App\Services\Teams\MensageiroTeams;
use App\Services\Teams\PacoteBotTeams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Segurança › Parâmetros do Teams (pedido do usuário em 09/12/2026; só o Administrador de Tecnologia): conecta a conta
 * remetente, envia uma mensagem de teste para um usuário ou grupo do Teams e mostra o histórico. É a base para os
 * avisos, relatórios e mensagens agendadas (próxima etapa).
 */
class TeamsController extends Controller
{
    public function __construct(private readonly ContaRemetenteTeams $conta, private readonly MensageiroTeams $mensageiro,
        private readonly GatilhosTeams $gatilhos) {}

    /** Linhas por página nas listas "Últimos avisos dos gatilhos" e "Mensagens enviadas" (pedido do usuário em 16/12/2026). */
    public const POR_PAGINA = 10;

    public function index(): View
    {
        return view('admin.teams', [
            'conta' => $this->conta->conta(),
            'conectada' => $this->conta->conectada(),
            'retorno' => $this->conta->retorno(),
            'escopos' => ContaRemetenteTeams::ESCOPOS,
            'usuarios' => MensageiroTeams::usuariosDestino(),
            'historico' => MensagemTeams::with(['usuario:id,nome', 'enviadoPor:id,nome', 'gatilho:id,chave'])->orderByDesc('id')
                ->paginate(self::POR_PAGINA, ['*'], 'mensagens')->withQueryString()->fragment('mensagens-enviadas'),
            'gatilhos' => $gatilhos = $this->gatilhos->todos(),
            'catalogo' => GatilhosTeams::CATALOGO,
            // Grupos do Teams para os destinos dos gatilhos (lista da conta remetente; guardada 10 min). Sem conta ou
            // com erro, a tela mostra só os grupos já escolhidos.
            'gruposTeams' => $this->conta->conectada() ? rescue(fn () => $this->mensageiro->gruposDoTeams(), [], false) : [],
            'ultimosAvisos' => AvisoGatilhoTeams::with('usuario:id,nome')->whereIn('gatilho_id', $gatilhos->pluck('id'))->orderByDesc('id')
                ->paginate(self::POR_PAGINA, ['*'], 'avisos')->withQueryString()->fragment('ultimos-avisos'),
            'bot' => [
                'configurado' => BotTeams::configurado(),
                'app_id' => BotTeams::appId(),
                'catalogo' => filled(config('services.teams_bot.catalogo_id')),
                'endpoint' => rescue(fn () => route('api.teams.bot'), '', false),
                'nome' => BotTeams::NOME,
                'versao' => PacoteBotTeams::VERSAO,
                // Serviços do Bot Intranet Alumbra (18/12/2026): o que cada um faz, gatilhos e números dos últimos 30 dias.
                'servicos' => BotTeams::panorama($gatilhos),
                'gatilhos' => collect(BotTeams::servicos())->flatMap(fn ($s) => array_fill_keys($s->gatilhos(), $s->nome()))->all(),
            ],
        ]);
    }

    /** Pacote do app do Teams do bot (manifest + ícones) para carregar no Centro de administração do Teams. */
    public function pacoteBot(PacoteBotTeams $pacote): BinaryFileResponse|RedirectResponse
    {
        try {
            $arquivo = $pacote->zip();
        } catch (RuntimeException $e) {
            return redirect()->route('admin.teams')->with('erro', $e->getMessage());
        }

        return response()->download($arquivo, 'oee-alumbra-bot-teams.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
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

    /** Liga/desliga um gatilho e escolhe quem recebe (usuários do portal e grupos do Teams). */
    public function salvarGatilho(Request $request, GatilhoTeams $gatilho): RedirectResponse
    {
        abort_unless(isset(GatilhosTeams::CATALOGO[$gatilho->chave]), 404);
        $dados = $request->validate([
            'ativo' => ['nullable', 'boolean'],
            'usuarios' => ['nullable', 'array'], 'usuarios.*' => ['integer'],
            'grupos' => ['nullable', 'array'], 'grupos.*' => ['string', 'max:400'],
            'grupos_nomes' => ['nullable', 'array'], 'grupos_nomes.*' => ['nullable', 'string', 'max:300'],
        ]);
        $nomes = (array) ($dados['grupos_nomes'] ?? []);
        $grupos = [];
        foreach ((array) ($dados['grupos'] ?? []) as $ref) {
            $grupos[$ref] = $nomes[$ref] ?? 'Grupo do Teams';
        }
        if ($request->boolean('ativo') && empty($dados['usuarios']) && ! $grupos && ! GatilhosTeams::paraSolicitante($gatilho->chave)) {
            return back()->with('erro', 'Escolha pelo menos um usuário ou grupo do Teams para ligar o gatilho.');
        }
        $this->gatilhos->salvar($gatilho, $request->boolean('ativo'), (array) ($dados['usuarios'] ?? []), $grupos, $request->user());
        $nome = GatilhosTeams::CATALOGO[$gatilho->chave]['nome'];

        return redirect()->to(route('admin.teams').'#gatilho-'.$gatilho->id)
            ->with('ok', "Gatilho \"{$nome}\" ".($request->boolean('ativo') ? 'ligado' : 'desligado').'.');
    }
}
