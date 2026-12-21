<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Models\Aplicativo\TokenAplicativo;
use App\Models\Grupo;
use App\Models\Usuario;
use App\Models\UsuarioDocumentos;
use App\Services\Entra\SincronizacaoEntra;
use App\Services\ImportadorUsuariosEntra;
use App\Services\InventarioTi\TermosResponsabilidade;
use App\Services\Seguranca\LogoffAutomatico;
use App\Support\AcessoOs;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Segurança > Usuários. Os usuários são criados pelo primeiro login no Entra ID; aqui o Administrador de Tecnologia
 * define os perfis (vários por usuário), a situação e os grupos.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): View
    {
        $busca = trim((string) $request->query('busca'));
        $perfil = $request->query('perfil');

        $usuarios = Usuario::with('grupos')
            ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('nome', 'like', "%{$busca}%")
                ->orWhere('email', 'like', "%{$busca}%")
                ->orWhere('local_escritorio', 'like', "%{$busca}%")
                ->orWhere('centro_custo_manual', 'like', "%{$busca}%")
                ->orWhere('departamento', 'like', "%{$busca}%")
                ->orWhere('usuario_protheus', 'like', "%{$busca}%")
                ->orWhere('id_protheus', 'like', "%{$busca}%")))
            ->when(in_array($request->query('situacao'), ['ativo', 'bloqueado'], true), fn ($q) => $q->where('ativo', $request->query('situacao') === 'ativo'))
            ->when(in_array($request->query('app'), ['sim', 'nao'], true), fn ($q) => $q->where('permite_app', $request->query('app') === 'sim'))
            ->when($perfil === 'sem_acesso', fn ($q) => $q->semPerfil()) // nem próprio nem por grupo (18/12/2026)
            ->when(array_key_exists((string) $perfil, Usuario::perfisDisponiveis()), fn ($q) => $q->where(fn ($w) => $w
                ->whereExists(fn ($e) => $e->from('usuario_perfis')->whereColumn('usuario_perfis.usuario_id', 'usuarios.id')->where('perfil', $perfil))
                // ainda sem perfis gravados: segue o perfil antigo (admin = todos; operador = operador)
                ->orWhere(fn ($legado) => $legado->whereNotExists(fn ($e) => $e->from('usuario_perfis')->whereColumn('usuario_perfis.usuario_id', 'usuarios.id'))
                    ->whereIn('perfil', $perfil === 'operador' ? ['admin', 'operador'] : ['admin']))))
            ->orderByRaw("CASE WHEN perfil = 'sem_acesso' THEN 0 ELSE 1 END") // pendentes primeiro
            ->orderBy('nome')
            ->paginate(25)
            ->withQueryString();
        $sincronizacao = app(SincronizacaoEntra::class);

        return view('cadastros.usuarios.index', [
            'usuarios' => $usuarios,
            'perfis' => ['sem_acesso' => 'Sem perfil (só páginas públicas)'] + array_map(fn ($p) => $p['rotulo'], Usuario::perfisDisponiveis()),
            'semPerfil' => Usuario::semPerfil()->where('ativo', true)->count(),
            'ultimaEntra' => $sincronizacao->ultima(),
            'proximaEntra' => $sincronizacao->proxima(),
        ]);
    }

    /** Botão "Importar do Entra ID": cadastra as contas novas já bloqueadas (ImportadorUsuariosEntra). */
    public function importarEntra(ImportadorUsuariosEntra $importador): RedirectResponse
    {
        try {
            $r = $importador->importar();
        } catch (Throwable $e) {
            Log::warning('Importação de usuários do Entra ID falhou', ['erro' => $e->getMessage(), 'tipo' => $e::class]);
            // Só as mensagens próprias (configuração, permissão) vão para a tela; o resto fica no log.
            $motivo = $e instanceof \RuntimeException && ! $e instanceof QueryException
                ? $e->getMessage() : 'erro ao falar com o Microsoft Graph ou com o banco (detalhes no log do portal).';

            return back()->with('erro', 'Não foi possível importar do Entra ID: '.$motivo);
        }

        return back()->with('ok', "Entra ID: {$r['criados']} conta(s) nova(s) cadastrada(s) bloqueada(s); {$r['existentes']} já existiam; {$r['ignorados']} ignorada(s) (convidados, desabilitadas ou sem e-mail).");
    }

    /** Desconecta um celular do usuário (o app pede login de novo). */
    public function revogarCelular(Usuario $usuario, int $token): RedirectResponse
    {
        TokenAplicativo::where('usuario_id', $usuario->id)->whereKey($token)->whereNull('revogado_em')->firstOrFail()
            ->forceFill(['revogado_em' => now()])->save();

        return back()->with('ok', 'Celular desconectado: o aplicativo vai pedir login de novo.');
    }

    public function edit(Usuario $usuario): View
    {
        return view('cadastros.usuarios.edit', [
            'usuario' => $usuario->load('grupos'),
            'perfis' => Usuario::perfisDisponiveis(),
            'grupos' => Grupo::orderBy('nome')->get(),
            'catalogo' => config('oee.permissoes'),
            'restritas' => config('oee.permissoes_restritas', []),
            'permissoesDiretas' => $usuario->permissoesDiretas(),
            'documentos' => UsuarioDocumentos::where('usuario_id', $usuario->id)->first(),
            'acessos' => $usuario->registrosLogin()->latest('data_hora')->limit(10)->get(),
            // Celulares com o aplicativo conectado (token válido): o administrador pode desconectar (celular perdido).
            'celulares' => TokenAplicativo::where('usuario_id', $usuario->id)->whereNull('revogado_em')
                ->where('criado_em', '>=', now()->subDays((int) config('oee.app.dias_validade_token', 30)))
                ->orderByDesc('ultimo_uso_em')->get(),
        ]);
    }

    public function update(Request $request, Usuario $usuario): RedirectResponse
    {
        $dados = $request->validate([
            'perfis' => ['array'],
            'perfis.*' => [Rule::in(array_keys(Usuario::perfisDisponiveis()))],
            'ativo' => ['required', 'boolean'],
            // "Permite mobile": só quem tem a marca entra e usa o aplicativo Android.
            'permite_app' => ['nullable', 'boolean'],
            // Logoff automático (21/12/2026): "HH:MM" local; vazio = sem.
            'logoff_automatico' => ['nullable', 'date_format:H:i'],
            'grupos' => ['array'],
            'grupos.*' => ['integer', Rule::exists('grupos', 'id')],
            // Páginas liberadas direto para o usuário (além dos perfis e dos grupos).
            'permissoes' => ['array'],
            'permissoes.*' => [Rule::in(array_keys(config('oee.permissoes')))],
            // Opcionais: ligação com o usuário do Protheus (cada um em um só usuário do portal).
            'usuario_protheus' => ['nullable', 'string', 'max:25', Rule::unique('usuarios', 'usuario_protheus')->ignore($usuario->id)],
            'id_protheus' => ['nullable', 'string', 'max:20', Rule::unique('usuarios', 'id_protheus')->ignore($usuario->id)],
            // Dados para documentos (termo de comodato): opcionais; CPF com os dígitos conferidos.
            'doc_nacionalidade' => ['nullable', 'string', 'max:40'],
            'doc_rg' => ['nullable', 'string', 'max:30'],
            'doc_cpf' => ['nullable', 'string', 'max:14', function ($atributo, $valor, $falha) {
                if (filled($valor) && ! TermosResponsabilidade::cpfValido((string) $valor)) {
                    $falha('CPF inválido: confira os números.');
                }
            }],
            'doc_endereco' => ['nullable', 'string', 'max:255'],
            // Centro de custo manual (21/12/2026): vale no lugar do Entra ID; vazio = o do Entra ID.
            'cc_manual' => ['nullable', 'string', 'max:20', function ($atributo, $valor, $falha) {
                if (filled($valor) && ! AcessoOs::centroCustoExiste((string) $valor)) {
                    $falha('Escolha um centro de custo cadastrado.');
                }
            }],
        ], [
            'perfis.*' => 'Escolha perfis válidos.',
            'grupos.*.*' => 'Escolha grupos válidos.',
            'permissoes.*' => 'Escolha páginas válidas.',
            'usuario_protheus.unique' => 'Este usuário do Protheus já está ligado a outro usuário do portal.',
            'id_protheus.unique' => 'Este ID do Protheus já está ligado a outro usuário do portal.',
        ], [
            'usuario_protheus' => 'usuário Protheus',
            'id_protheus' => 'ID Protheus',
            'doc_nacionalidade' => 'nacionalidade', 'doc_rg' => 'RG', 'doc_cpf' => 'CPF', 'doc_endereco' => 'endereço',
        ]);
        $perfis = array_values(array_unique($dados['perfis'] ?? []));

        // O Administrador de Tecnologia não tira o próprio acesso (evita o portal ficar sem quem cuida da Segurança).
        if ($usuario->is($request->user()) && (! in_array('admin_tecnologia', $perfis, true) || ! $dados['ativo'])) {
            return back()->withInput()->with('erro', 'Você não pode tirar o seu próprio perfil de Administrador de Tecnologia nem se desativar.');
        }

        $eraAtivo = (bool) $usuario->ativo;
        DB::transaction(function () use ($usuario, $dados, $perfis, $request) {
            $usuario->update([
                'ativo' => $dados['ativo'],
                'permite_app' => (bool) ($dados['permite_app'] ?? false),
                'logoff_automatico' => LogoffAutomatico::normalizar($dados['logoff_automatico'] ?? null),
                // Login do Protheus em maiúsculas, como ele grava; vazio = sem ligação.
                'usuario_protheus' => ($v = strtoupper(trim((string) ($dados['usuario_protheus'] ?? '')))) !== '' ? $v : null,
                'id_protheus' => ($v = trim((string) ($dados['id_protheus'] ?? ''))) !== '' ? $v : null,
            ]);
            $this->gravarCentroCustoManual($usuario, trim((string) ($dados['cc_manual'] ?? '')) ?: null, $request->user());
            $usuario->definirPerfis($perfis, $request->user());
            // Grupos do Entra ID: os membros são mantidos no Entra (a importação copia); aqui só os criados no portal.
            $doEntra = $usuario->grupos()->whereNotNull('entra_id')->pluck('grupos.id')->all();
            $manuais = Grupo::whereNull('entra_id')->whereIn('id', $dados['grupos'] ?? [])->pluck('id')->all();
            $usuario->grupos()->sync(array_merge($doEntra, $manuais));
            $usuario->definirPermissoesDiretas($dados['permissoes'] ?? [], $request->user());
            $this->gravarDocumentos($usuario, $dados);
            // Tirou o "Permite mobile": os celulares conectados saem na hora.
            if (! $usuario->permite_app) {
                TokenAplicativo::where('usuario_id', $usuario->id)->whereNull('revogado_em')->update(['revogado_em' => now()]);
            }
        });

        // Mudou a situação: reflete no Entra ID se a Sincronização Entra ID mandar (senão marca o bloqueio só no portal).
        $aviso = $eraAtivo !== (bool) $dados['ativo']
            ? app(SincronizacaoEntra::class)->refletirSituacao($usuario, (bool) $dados['ativo'], $request->user()) : null;
        if ($aviso !== null) {
            session()->flash('erro', $aviso);
        }

        // Veio da Auditoria de acessos: volta para ela com a pessoa aberta (se quem salvou pode vê-la).
        if ($request->input('voltar') === 'auditoria' && $request->user()->pode('seguranca_auditoria')) {
            return redirect()->route('cadastros.auditoria', ['abrir' => $usuario->id])->with('ok', "Cadastro de {$usuario->nome} atualizado.");
        }

        return redirect()->route('cadastros.usuarios.index')->with('ok', "Cadastro de {$usuario->nome} atualizado.");
    }

    /** Centro de custo manual: grava quem e quando mudou (e o antes → depois no log), só quando muda. */
    private function gravarCentroCustoManual(Usuario $usuario, ?string $novo, Usuario $quem): void
    {
        $antes = trim((string) $usuario->centro_custo_manual) ?: null;
        if ($antes === $novo) {
            return;
        }
        $usuario->forceFill(['centro_custo_manual' => $novo, 'centro_custo_manual_em' => now(), 'centro_custo_manual_por_id' => $quem->id])->save();
        Log::info('Centro de custo manual do usuário alterado', ['usuario_id' => $usuario->id, 'antes' => $antes, 'depois' => $novo,
            'por_id' => $quem->id]);
    }

    /** Dados para documentos: só grava quando há algo preenchido ou o registro já existe (vazio = apaga o valor). */
    private function gravarDocumentos(Usuario $usuario, array $dados): void
    {
        $valores = [
            'nacionalidade' => trim((string) ($dados['doc_nacionalidade'] ?? '')) ?: null,
            'rg' => trim((string) ($dados['doc_rg'] ?? '')) ?: null,
            'cpf' => filled($dados['doc_cpf'] ?? null) ? TermosResponsabilidade::formatarCpf((string) $dados['doc_cpf']) : null,
            'endereco' => trim((string) ($dados['doc_endereco'] ?? '')) ?: null,
        ];
        $doc = UsuarioDocumentos::where('usuario_id', $usuario->id)->first();
        if (! $doc && ! array_filter($valores)) {
            return;
        }
        ($doc ?? new UsuarioDocumentos(['usuario_id' => $usuario->id]))->fill($valores)->save();
    }
}
