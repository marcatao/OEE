<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\ImportadorGruposEntra;
use App\Services\ImportadorUsuariosEntra;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Segurança › Grupos. Só o Administrador de Tecnologia. O grupo define as telas e, se marcado, os perfis dos membros.
 * Grupos do Entra ID (só de segurança): os membros vêm do Entra ("Importar grupos do Entra ID" e todo dia); aqui o
 * administrador só escolhe as páginas, os perfis e se o grupo vale (ativo).
 */
class GrupoController extends Controller
{
    public function index(): View
    {
        return view('cadastros.grupos.index', [
            'grupos' => Grupo::withCount('usuarios')->orderBy('nome')->get(),
            'catalogo' => config('oee.permissoes'),
            'perfis' => Usuario::perfisDisponiveis(),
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

    /** Botão "Importar grupos do Entra ID": antes, as contas novas (para os membros já existirem no portal). */
    public function importarEntra(ImportadorUsuariosEntra $usuarios, ImportadorGruposEntra $grupos): RedirectResponse
    {
        try {
            $u = $usuarios->importar();
            $r = $grupos->importar();
        } catch (Throwable $e) {
            Log::warning('Importação de grupos do Entra ID falhou', ['erro' => $e->getMessage(), 'tipo' => $e::class]);
            $motivo = $e instanceof RuntimeException && ! $e instanceof QueryException
                ? $e->getMessage() : 'erro ao falar com o Microsoft Graph ou com o banco (detalhes no log do portal).';

            return back()->with('erro', 'Não foi possível importar do Entra ID: '.$motivo);
        }

        return back()->with('ok', "Entra ID: {$r['grupos']} grupo(s) de segurança lido(s), {$r['novos']} novo(s), {$r['desativados']} desativado(s) (sumiram do Entra); "
            ."{$r['incluidos']} membro(s) incluído(s) e {$r['removidos']} removido(s); {$r['ativados']} usuário(s) desbloqueado(s) por entrar em grupo com perfil; "
            ."{$u['criados']} conta(s) nova(s)".($r['sem_cadastro'] ? "; {$r['sem_cadastro']} membro(s) sem conta habilitada no portal" : '').'.');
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
                Usuario::whereIn('id', $grupo->usuarios()->select('usuarios.id'))->where('ativo', false)->update(['ativo' => true, 'atualizado_em' => now()]);
            }
        });
    }
}
