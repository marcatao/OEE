<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\LocalManutencao;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ordens de serviço › Ativos: equipamentos NÃO produtivos que a manutenção atende (ar-condicionado, compressor,
 * empilhadeira, portão…). Cadastro dos administradores; a SS da Manutenção pode ser aberta para um ativo no lugar da
 * máquina (SolicitacaoController). Desativado, nunca excluído.
 */
class AtivoManutencaoController extends Controller
{
    public function index(Request $request): View
    {
        $situacao = (string) $request->input('situacao', '');
        $busca = trim((string) $request->input('busca', ''));
        $tipo = trim((string) $request->input('tipo', ''));
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
        $daUnidade = fn ($q) => $q->when($unidade !== '', fn ($w) => $w->whereIn('unidade', [$unidade, 'ambos']));
        $consulta = AtivoManutencao::tap($daUnidade)->with('localCadastrado')
            ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false), fn ($q) => $q->where('ativo', true))
            ->when($tipo !== '', fn ($q) => $q->where('tipo', $tipo))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "%{$busca}%")->orWhere('descricao', 'like', "%{$busca}%")
                ->orWhere('local', 'like', "%{$busca}%")
                ->orWhereHas('localCadastrado', fn ($l) => $l->where('nome', 'like', "%{$busca}%")->orWhere('codigo', 'like', "%{$busca}%"))
                ->orWhere('marca_modelo', 'like', "%{$busca}%")->orWhere('numero_serie', 'like', "%{$busca}%")))
            ->withCount(['ordensServico as os_abertas' => fn ($q) => $q->whereIn('status', OrdemServico::STATUS_ABERTOS)]);

        return view('manutencao.cadastros.ativos', [
            'ativos' => $consulta->orderBy('codigo')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca, 'tipo' => $tipo, 'tipos' => $this->tipos(),
            'totais' => ['ativos' => AtivoManutencao::tap($daUnidade)->where('ativo', true)->count(),
                'inativos' => AtivoManutencao::tap($daUnidade)->where('ativo', false)->count()],
            'unidades' => $unidades, 'unidade' => $unidade,
            'podeAbrirSs' => AcessoOs::podeSolicitar($request->user()),
        ]);
    }

    public function form(Request $request, ?int $ativo = null): View
    {
        $a = $ativo ? AtivoManutencao::findOrFail($ativo) : new AtivoManutencao(['ativo' => true]);

        return view('manutencao.cadastros.ativo', [
            'a' => $a,
            'tipos' => $this->tipos(),
            // Locais cadastrados (Ordens de serviço › Locais) ativos das unidades do usuário + o que o ativo já tem.
            'locais' => LocalManutencao::with('edificacao')->where(fn ($q) => $q->where('ativo', true)
                ->when($a->local_id, fn ($w) => $w->orWhere('id', $a->local_id)))->orderBy('codigo')->get(),
            'centros' => AcessoOs::centrosCusto(),
            // Chamados do ativo que o usuário pode ver (os mais recentes primeiro).
            'chamados' => $a->exists ? AcessoOs::filtrar(OrdemServico::query(), $request->user())->where('ativo_manutencao_id', $a->id)
                ->orderByDesc('id')->limit(30)->get() : collect(),
            'pendentes' => $a->exists ? AcessoOs::filtrar(SolicitacaoServico::query(), $request->user())->where('ativo_manutencao_id', $a->id)
                ->where('status', 'pendente')->orderByDesc('id')->get() : collect(),
            'podeAbrirSs' => AcessoOs::podeSolicitar($request->user()),
        ]);
    }

    public function salvar(Request $request, ?int $ativo = null): RedirectResponse
    {
        $a = $ativo ? AtivoManutencao::findOrFail($ativo) : new AtivoManutencao;
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $a->exists ? $a->unidade : null),
            'codigo' => ['required', 'string', 'max:30', Rule::unique('os_ativos', 'codigo')->ignore($a->id)],
            'descricao' => ['required', 'string', 'max:150'],
            'tipo' => ['required', 'string', 'max:60'],
            // Local cadastrado (09/12/2026); o texto antigo `local` não é mais editado e continua gravado.
            'local_id' => ['nullable', 'integer', Rule::exists('os_locais', 'id')],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'marca_modelo' => ['nullable', 'string', 'max:100'],
            'numero_serie' => ['nullable', 'string', 'max:60'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
        ], [
            'codigo.required' => 'Informe o código ou patrimônio.', 'codigo.unique' => 'Já existe um ativo com esse código.',
            'descricao.required' => 'Informe a descrição.', 'tipo.required' => 'Informe o tipo (ex.: Ar-condicionado).',
        ]);
        $cc = trim((string) ($dados['centro_custo'] ?? ''));
        if ($cc !== '' && ! AcessoOs::centroCustoExiste($cc)) {
            throw ValidationException::withMessages(['centro_custo' => 'Escolha um centro de custo da lista.']);
        }
        $localId = $dados['local_id'] ?? null;
        if ($localId && (int) $a->local_id !== (int) $localId
            && ! LocalManutencao::withoutGlobalScopes()->where('ativo', true)->whereKey($localId)->whereIn('unidade', [$dados['unidade'], 'ambos'])->exists()) {
            throw ValidationException::withMessages(['local_id' => 'Escolha um local ativo da mesma unidade do ativo (ou de "Todas").']);
        }
        $dados['local_id'] = $localId ?: null;
        $dados['centro_custo'] = $cc !== '' ? $cc : null;
        $dados['tipo'] = trim($dados['tipo']);
        $a->fill($dados)->save();

        return redirect()->route('os.cadastros.ativos')->with('ok', "Ativo {$a->codigo} salvo.");
    }

    /** Tipos já usados (sugestões ao digitar, para todos escreverem "Ar-condicionado" do mesmo jeito). */
    private function tipos()
    {
        return AtivoManutencao::withoutGlobalScopes()->whereNotNull('tipo')->select('tipo')->distinct()->orderBy('tipo')->limit(200)->pluck('tipo');
    }
}
