<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Aplicativo\HorarioAcessoApp;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use App\Services\Aplicativo\VersoesAplicativo;
use App\Services\Manutencao\SolicitantesUnidade;
use App\Support\AcessoOs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** API do aplicativo Android: login (troca do código), dados do usuário e logout. */
class ApiAplicativoController extends Controller
{
    public function token(Request $request, LoginAplicativo $login): JsonResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:100'],
            'verificador' => ['required', 'string', 'min:43', 'max:128'],
            'dispositivo' => ['nullable', 'string', 'max:200'],
            'versao' => ['nullable', 'string', 'max:40'],
        ]);
        $resultado = $login->trocarCodigo($dados['codigo'], $dados['verificador'], $dados['dispositivo'] ?? null, $dados['versao'] ?? null);
        if (! $resultado) {
            return response()->json(['erro' => 'codigo_invalido', 'mensagem' => 'O login expirou. Toque em Entrar de novo.'], 422);
        }
        if (isset($resultado['erro'])) {
            return response()->json(['erro' => $resultado['erro'], 'mensagem' => $resultado['mensagem']], 403);
        }

        return response()->json(['token' => $resultado['token'], ...$this->dadosUsuario($resultado['usuario'])]);
    }

    public function eu(Request $request): JsonResponse
    {
        return response()->json($this->dadosUsuario($request->user()));
    }

    public function sair(Request $request): JsonResponse
    {
        $request->attributes->get('token_aplicativo')->forceFill(['revogado_em' => now()])->save();

        return response()->json(['ok' => true]);
    }

    /** Versão mais nova do app no portal (?instalado=build do celular): se há nova e se é obrigatória. */
    public function versao(Request $request, VersoesAplicativo $versoes): JsonResponse
    {
        $instalado = $request->filled('instalado') ? max(0, (int) $request->query('instalado')) : null;

        return response()->json($versoes->paraOApp($instalado));
    }

    /** O APK da versão mais nova (o app confere o SHA-256 e pede a instalação). */
    public function apk(VersoesAplicativo $versoes): StreamedResponse
    {
        $atual = $versoes->atual();
        abort_unless($atual !== null, 404, 'Nenhuma versão publicada.');

        return Storage::disk('local')->download($atual->arquivo, $atual->nomeArquivo(), [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Versao-Codigo' => (string) $atual->codigo,
            'X-Sha256' => $atual->sha256,
        ]);
    }

    /** O que o app precisa saber do usuário: quem é, perfis, áreas e quais menus mostra (mesmas permissões do portal). */
    private function dadosUsuario(Usuario $usuario): array
    {
        $perfis = Usuario::perfisDisponiveis();
        $permissoes = array_values(array_filter(array_keys(config('oee.permissoes')), fn ($p) => $usuario->pode($p)));

        return [
            'servidor_agora' => now()->toIso8601String(), // UTC: o app compara com o relógio do celular
            'horas_offline' => (int) config('oee.app.horas_offline', 48),
            // Horário de acesso de hoje (operador/mantenedor; HorarioAcessoApp): o app mostra "liberado até HH:MM".
            'horario_acesso' => app(HorarioAcessoApp::class)->paraApi($usuario),
            'usuario' => [
                'id' => $usuario->id,
                'nome' => $usuario->nome,
                'primeiro_nome' => $usuario->primeiroNome(),
                'email' => $usuario->email,
                'setor' => $usuario->setor,
                'cargo' => $usuario->cargo,
                'departamento' => $usuario->departamento,
                'celular' => $usuario->celular,
                'email_contato' => $usuario->email_contato,
                'matricula' => $usuario->matricula,
                'tem_foto' => $usuario->temFoto(),
                // muda quando a foto muda (o app guarda a foto em cache por este valor)
                'foto_versao' => $usuario->temFoto() ? substr(sha1((string) $usuario->foto.'|'.optional($usuario->atualizado_em)->timestamp), 0, 12) : null,
                'perfis' => array_map(fn ($p) => ['chave' => $p, 'rotulo' => $perfis[$p]['rotulo'] ?? $p], $usuario->perfisAcesso()),
                'unidades' => $usuario->unidades(),
                'permissoes' => $permissoes,
                // Máquinas: só o perfil Operador; Ordens de serviço: só os perfis de Mantenedor (a API confere igual).
                'funcoes' => [
                    'operador' => $usuario->temPerfil('operador') && $usuario->pode('apontamentos'),
                    'timeline' => $usuario->pode('timeline'),
                    'mantenedor' => $usuario->temPerfil(...array_values(config('oee.mantenedores_area'))),
                    // app 0.30.0+: Ordens de serviço também para quem é só Solicitante (as SS/OS dele e do centro de
                    // custo, e abrir SS); o alerta de SS só toca com cadastro de mantenedor ATIVO (da unidade da SS).
                    'ordens_servico' => $usuario->temPerfil(...OrdensServicoAplicativo::perfisComOs()),
                    'alerta_ss' => SolicitantesUnidade::unidadesMantenedorAtivo($usuario) !== [] && AcessoOs::podeAprovar($usuario),
                    'so_solicitante' => OrdensServicoAplicativo::soSolicitante($usuario),
                    // app 0.31.0+: alerta de escalonamento (Gestor de Manutenção e Diretor Industrial).
                    'alerta_escalonamento' => AcessoOs::ehGestaoManutencao($usuario),
                    'aprovar_os' => $usuario->pode('os_aprovar'),
                    'solicitar_os' => $usuario->pode('os_solicitar'),
                ],
            ],
        ];
    }
}
