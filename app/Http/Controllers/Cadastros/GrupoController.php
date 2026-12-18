<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\Entra\SincronizacaoEntra;
use App\Services\ImportadorGruposEntra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Segurança › Grupos. Só o Administrador de Tecnologia. O grupo define as telas e, se marcado, os perfis dos membros.
 * Grupos do Entra ID (só de segurança): os membros vêm do Entra ("Importar grupos do Entra ID" e todo dia); aqui o
 * administrador só escolhe as páginas, os perfis e se o grupo vale (ativo).
 */
class GrupoController extends Controller
{
    /** Filtros da lista: valor da tela => rótulo. */
    public const FILTROS = [
        'origem' => ['entra' => 'Entra ID', 'portal' => 'Portal'],
        'situacao' => ['ativo' => 'Ativos', 'inativo' => 'Inativos'],
        'perfis' => ['com' => 'Com perfis', 'sem' => 'Sem perfis'],
        'permissoes' => ['com' => 'Com permissões', 'sem' => 'Sem permissões'],
        'usuarios' => ['com' => 'Com usuários', 'sem' => 'Sem usuários'],
    ];

    public function index(Request $request, ImportadorGruposEntra $importador): View
    {
        $busca = trim((string) $request->query('busca'));
        $filtro = fn (string $campo) => array_key_exists((string) $request->query($campo), self::FILTROS[$campo]) ? (string) $request->query($campo) : null;
        $comPermissao = fn ($q) => $q->from('grupo_permissoes')->whereColumn('grupo_permissoes.grupo_id', 'grupos.id');

        $grupos = Grupo::withCount('usuarios')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'like', "%{$busca}%")->orWhere('descricao', 'like', "%{$busca}%")))
            ->when($filtro('origem'), fn ($q, $v) => $v === 'entra' ? $q->whereNotNull('entra_id')->where('entra_id', '<>', '') : $q->where(fn ($w) => $w->whereNull('entra_id')->orWhere('entra_id', '')))
            ->when($filtro('situacao'), fn ($q, $v) => $q->where('ativo', $v === 'ativo'))
            ->when($filtro('perfis'), fn ($q, $v) => $v === 'com'
                ? $q->whereNotNull('perfis')->where('perfis', '<>', '[]')
                : $q->where(fn ($w) => $w->whereNull('perfis')->orWhere('perfis', '[]')))
            ->when($filtro('permissoes'), fn ($q, $v) => $v === 'com' ? $q->whereExists($comPermissao) : $q->whereNotExists($comPermissao))
            ->when($filtro('usuarios'), fn ($q, $v) => $v === 'com' ? $q->has('usuarios') : $q->doesntHave('usuarios'))
            ->orderBy('nome')
            ->paginate(50)
            ->withQueryString();

        // Permissões da página de uma vez (sem uma consulta por grupo).
        $permissoes = DB::table('grupo_permissoes')->whereIntegerInRaw('grupo_id', $grupos->getCollection()->map(fn ($g) => (int) $g->id)->all())
            ->orderBy('permissao')->get()->groupBy(fn ($p) => (int) $p->grupo_id)->map(fn ($l) => $l->pluck('permissao')->all());

        return view('cadastros.grupos.index', [
            'grupos' => $grupos,
            'permissoesDosGrupos' => $permissoes,
            'catalogo' => config('oee.permissoes'),
            'perfis' => Usuario::perfisDisponiveis(),
            'filtros' => self::FILTROS,
            'filtrando' => $busca !== '' || collect(array_keys(self::FILTROS))->contains(fn ($c) => $filtro($c) !== null),
            'emAndamento' => $importador->emAndamento(),
            'ultimaEntra' => app(SincronizacaoEntra::class)->ultima(),
            'proximaEntra' => app(SincronizacaoEntra::class)->proxima(),
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new Grupo(['ativo' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $grupo = new Grupo;
        $this->salvar($request, $grupo);

        return redirect()->route('cadastros.grupos.index')->with('ok', "Grupo {$grupo->nome} criado.");
    }

    public function edit(Grupo $grupo): View
    {
        return $this->formulario($grupo);
    }

    public function update(Request $request, Grupo $grupo): RedirectResponse
    {
        $this->salvar($request, $grupo);

        return redirect()->route('cadastros.grupos.index')->with('ok', "Grupo {$grupo->nome} atualizado.");
    }

    /**
     * Botão "Importar grupos do Entra ID", em ETAPAS curtas (JSON), como a sincronização do Protheus: sem "id" abre a
     * importação (ou retoma a que está em andamento) e devolve o id na hora; com "id" continua por alguns segundos. A
     * tela chama de novo até "terminou". Antes dos grupos, as contas novas (para os membros já existirem no portal).
     */
    public function importarEntra(Request $request, ImportadorGruposEntra $importador): JsonResponse
    {
        $dados = $request->validate(['id' => ['nullable', 'string', 'max:64']]);
        try {
            $estado = isset($dados['id'])
                ? $importador->continuar($dados['id'], $this->segundosPorEtapa())
                : $importador->iniciar($request->user());
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
        $total = count($estado['grupos']);

        return response()->json([
            'id' => $estado['id'],
            'situacao' => $estado['situacao'],
            'terminou' => $estado['situacao'] !== 'executando',
            'retomada' => (bool) ($estado['retomada'] ?? false),
            'ocupado' => (bool) ($estado['ocupado'] ?? false),
            'fase' => $estado['fase'],
            'fase_texto' => ImportadorGruposEntra::FASES[$estado['fase']] ?? $estado['fase'],
            'total' => $total,
            'posicao' => min((int) $estado['posicao'], $total),
            'resumo' => $estado['resumo'],
            'mensagem' => $estado['mensagem'],
        ]);
    }

    private function segundosPorEtapa(): int
    {
        $segundos = max(5, (int) config('oee.entra_grupos_segundos_por_etapa', 20));
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < $segundos + 45 && ! @set_time_limit($segundos + 45)) {
            $segundos = max(5, min($segundos, $limite - 15));
        }

        return $segundos;
    }

    private function formulario(Grupo $grupo): View
    {
        return view('cadastros.grupos.form', [
            'grupo' => $grupo,
            'catalogo' => config('oee.permissoes'),
            'permissoes' => $grupo->exists ? $grupo->permissoes() : [],
            'perfis' => Usuario::perfisDisponiveis(),
            'usuarios' => Usuario::orderBy('nome')->get(),
            'membros' => $grupo->exists ? $grupo->usuarios()->pluck('usuarios.id')->all() : [],
        ]);
    }

    private function salvar(Request $request, Grupo $grupo): void
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80', Rule::unique('grupos', 'nome')->ignore($grupo->id)],
            'descricao' => ['nullable', 'string', 'max:300'],
            'ativo' => ['required', 'boolean'],
            'permissoes' => ['array'],
            'permissoes.*' => [Rule::in(array_keys(config('oee.permissoes')))],
            'usuarios' => ['array'],
            'usuarios.*' => ['integer', Rule::exists('usuarios', 'id')],
            'perfis' => ['array'],
            'perfis.*' => [Rule::in(array_keys(Usuario::perfisDisponiveis()))],
        ], [
            'nome.required' => 'Informe o nome do grupo.',
            'nome.unique' => 'Já existe um grupo com esse nome.',
            'nome.max' => 'O nome pode ter até 80 caracteres.',
            'descricao.max' => 'A descrição pode ter até 300 caracteres.',
        ]);

        DB::transaction(function () use ($grupo, $dados) {
            // Grupo do Entra ID: nome, descrição e membros vêm do Entra; aqui só situação, páginas e perfis.
            $grupo->fill($grupo->doEntra() ? ['ativo' => $dados['ativo']] : ['nome' => $dados['nome'], 'descricao' => $dados['descricao'] ?? null, 'ativo' => $dados['ativo']]);
            $grupo->perfis = array_values(array_intersect(array_keys(Usuario::perfisDisponiveis()), $dados['perfis'] ?? [])) ?: null;
            $grupo->save();
            $grupo->definirPermissoes($dados['permissoes'] ?? []);
            if (! $grupo->doEntra()) {
                $grupo->usuarios()->sync($dados['usuarios'] ?? []);
            }
            // Grupo ativo que dá perfil: os membros bloqueados no portal são desbloqueados (o acesso vem do grupo).
            if ($grupo->ativo && $grupo->perfisDoGrupo() !== []) {
                Usuario::whereIn('id', $grupo->usuarios()->select('usuarios.id'))->where('ativo', false)->podeDesbloquearPorGrupo()->update(['ativo' => true, 'atualizado_em' => now()]);
            }
        });
    }
}
