<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\ApontamentoEstado;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Services\Manutencao\ComponentesOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Box "Componentes" da tela da OS (pedido do usuário em 04/12/2026; só no portal): incluir, alterar (prioridade, prazo,
 * % de andamento), cancelar/reativar, excluir e apontar horas. Regras em ComponentesOrdemServico; aqui só a leitura do
 * formulário e o acesso (OS que o usuário enxerga, aberta, e que ele executa).
 */
class ComponenteOsController extends Controller
{
    public function __construct(private ComponentesOrdemServico $componentes) {}

    public function store(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->ordem($request, $ordem);
        $dados = $request->validate(['componente_id' => ['required', 'integer'], 'prioridade' => ['required', 'string'],
            'prazo' => ['nullable', 'date_format:Y-m-d'], 'percentual' => ['nullable', 'integer', 'between:0,100'],
            'observacao' => ['nullable', 'string', 'max:500']],
            ['componente_id.required' => 'Escolha o componente.', 'prazo.date_format' => 'Informe o prazo como uma data.']);
        $co = $this->componentes->incluir($os, (int) $dados['componente_id'],
            ['prioridade' => $dados['prioridade'], 'prazo' => $dados['prazo'] ?? null, 'percentual' => $dados['percentual'] ?? 0,
                'observacao' => $dados['observacao'] ?? null], $request->user());

        return $this->voltar($os, 'Componente '.$co->componente?->codigo.' incluído.');
    }

    public function update(Request $request, int $componente): RedirectResponse
    {
        $co = $this->componente($request, $componente);
        $dados = $request->validate(['prioridade' => ['required', 'string'], 'prazo' => ['nullable', 'date_format:Y-m-d'],
            'percentual' => ['required', 'integer', 'between:0,100'], 'observacao' => ['nullable', 'string', 'max:500']],
            ['percentual.between' => 'O andamento vai de 0 a 100%.', 'prazo.date_format' => 'Informe o prazo como uma data.']);
        $this->componentes->atualizar($co, $dados + ['prazo' => null, 'observacao' => null], $request->user());

        return $this->voltar($co->ordemServico, 'Componente '.$co->componente?->codigo.' atualizado'.($co->situacao === 'concluido' ? ': concluído (100%).' : '.'));
    }

    public function cancelar(Request $request, int $componente): RedirectResponse
    {
        $co = $this->componente($request, $componente);
        $this->componentes->cancelar($co, (string) $request->input('motivo', ''), $request->user());

        return $this->voltar($co->ordemServico, 'Componente '.$co->componente?->codigo.' cancelado.');
    }

    public function reativar(Request $request, int $componente): RedirectResponse
    {
        $co = $this->componente($request, $componente);
        $this->componentes->reativar($co, $request->user());

        return $this->voltar($co->ordemServico, 'Componente '.$co->componente?->codigo.' reativado.');
    }

    public function destroy(Request $request, int $componente): RedirectResponse
    {
        $co = $this->componente($request, $componente);
        $this->componentes->excluir($co, $request->user());

        return $this->voltar($co->ordemServico, 'Componente '.$co->componente?->codigo.' excluído da OS.');
    }

    public function horas(Request $request, int $componente): RedirectResponse
    {
        $co = $this->componente($request, $componente);
        $dados = $request->validate(['mantenedor_id' => ['required', 'integer'], 'inicio' => ['required', 'date'], 'fim' => ['required', 'date'],
            'descricao' => ['nullable', 'string', 'max:1000']],
            ['mantenedor_id.required' => 'Escolha o mantenedor.', 'inicio.required' => 'Informe o início.', 'fim.required' => 'Informe o fim.']);
        $inicio = ApontamentoEstado::deHoraLocal($dados['inicio']);
        $fim = ApontamentoEstado::deHoraLocal($dados['fim']);
        if (! $inicio || ! $fim) {
            throw ValidationException::withMessages(['inicio' => 'Informe o início e o fim.']);
        }
        $this->componentes->apontar($co, (int) $dados['mantenedor_id'], $inicio, $fim, $dados['descricao'] ?? null, $request->user());

        return $this->voltar($co->ordemServico, 'Horas lançadas no componente '.$co->componente?->codigo.'.');
    }

    private function voltar(OrdemServico $os, string $mensagem): RedirectResponse
    {
        return redirect()->to(route('os.ordens.show', $os).'#componentes')->with('ok', $mensagem);
    }

    /** OS que o usuário enxerga, aberta e que ele executa. */
    private function ordem(Request $request, int $id): OrdemServico
    {
        $os = AcessoOs::filtrar(OrdemServico::query(), $request->user())->findOrFail($id);
        AcessoOs::exigirAberta($os);
        abort_unless(ComponentesOrdemServico::podeGerir($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');

        return $os;
    }

    private function componente(Request $request, int $id): ComponenteOs
    {
        $co = ComponenteOs::validos()->findOrFail($id);
        $co->setRelation('ordemServico', $this->ordem($request, (int) $co->ordem_servico_id));

        return $co;
    }
}
