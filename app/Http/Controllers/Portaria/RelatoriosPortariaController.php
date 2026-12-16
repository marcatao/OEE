<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Models\Portaria\SaidaFrota;
use App\Models\Portaria\Visita;
use App\Providers\AppServiceProvider;
use App\Services\Portaria\NomesFornecedores;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portaria › Relatórios (Visitas, Frotas, Gestores, Notas fiscais): período (abre no mês atual, no fuso local), busca,
 * lista paginada, tempo de permanência e CSV. Cada um com a sua permissão `portaria_*_relatorio`.
 */
class RelatoriosPortariaController extends Controller
{
    private const POR_PAGINA = 50;

    public function visitas(Request $request)
    {
        [$de, $ate, $inicio, $fim, $busca] = $this->filtros($request);
        $q = Visita::with(['visitante:ID,RG,NOME', 'empresa', 'responsavelVisita:id,nome', 'porteiro:id,nome'])
            ->whereBetween('DT_IN', [$inicio, $fim])
            ->when($busca !== '', fn (Builder $q) => $q->where(fn ($w) => $w->where('MOTIVO', 'like', "%{$busca}%")
                ->orWhereHas('visitante', fn ($v) => $v->where('NOME', 'like', "%{$busca}%")->orWhere('RG', 'like', "%{$busca}%"))
                ->orWhereHas('empresa', fn ($e) => $e->where('NOME', 'like', "%{$busca}%"))
                ->orWhereHas('responsavelVisita', fn ($u) => $u->where('nome', 'like', "%{$busca}%"))))
            ->orderByDesc('DT_IN');
        $colunas = ['Entrada', 'Saída', 'Permanência', 'Visitante', 'Documento', 'Empresa', 'Motivo', 'Responsável pela visita', 'Porteiro', 'Situação'];
        $linha = fn (Visita $v) => [$this->dt($v->DT_IN), $this->dt($v->DT_OUT), (int) $v->STATUS === 0 ? 'na empresa há '.OperacaoPortaria::duracao($v->DT_IN) : OperacaoPortaria::duracao($v->DT_IN, $v->DT_OUT),
            $v->visitante?->NOME ?? '(visitante não encontrado)', $v->visitante?->RG, $v->empresa?->NOME ?? '(empresa não encontrada)', $v->MOTIVO,
            $v->responsavelVisita?->nome ?? 'não identificado', $v->porteiro?->nome, $this->situacao($v->STATUS, ['Na empresa', 'Saída registrada', 'Alterada (sistema antigo)'])];

        return $this->responder($request, 'Relatório de visitas', 'portaria.relatorios.visitas', 'visitas', $q, $colunas, $linha, $de, $ate, $busca);
    }

    public function frotas(Request $request)
    {
        [$de, $ate, $inicio, $fim, $busca] = $this->filtros($request);
        $q = SaidaFrota::with(['veiculo:ID,NOME,PLACA', 'motorista:id,nome', 'porteiro:id,nome'])
            ->whereBetween('DT_OUT', [$inicio, $fim])
            ->when($busca !== '', fn (Builder $q) => $q->where(fn ($w) => $w
                ->whereHas('veiculo', fn ($v) => $v->where('NOME', 'like', "%{$busca}%")->orWhere('PLACA', 'like', "%{$busca}%"))
                ->orWhereHas('motorista', fn ($u) => $u->where('nome', 'like', "%{$busca}%"))))
            ->orderByDesc('DT_OUT');
        $colunas = ['Saída', 'Retorno', 'Tempo em serviço', 'Veículo', 'Placa', 'Motorista', 'Porteiro', 'Situação'];
        $linha = fn (SaidaFrota $s) => [$this->dt($s->DT_OUT), $this->dt($s->DT_IN), (int) $s->STATUS === 0 ? 'em serviço há '.OperacaoPortaria::duracao($s->DT_OUT) : OperacaoPortaria::duracao($s->DT_OUT, $s->DT_IN),
            $s->veiculo?->NOME, $s->veiculo?->PLACA, $s->motorista?->nome ?? 'não identificado', $s->porteiro?->nome,
            $this->situacao($s->STATUS, ['Em serviço', 'Retornou', 'Alterada (sistema antigo)'])];

        return $this->responder($request, 'Relatório de frotas', 'portaria.relatorios.frotas', 'frotas', $q, $colunas, $linha, $de, $ate, $busca);
    }

    public function gestores(Request $request)
    {
        [$de, $ate, $inicio, $fim, $busca] = $this->filtros($request);
        $q = MovimentoGestor::with(['gestor:id,nome', 'porteiro:id,nome'])
            ->whereBetween('DT_IN', [$inicio, $fim])
            ->when($busca !== '', fn (Builder $q) => $q->where(fn ($w) => $w->where('PLACA_IN', 'like', "%{$busca}%")->orWhere('VEICULO_IN', 'like', "%{$busca}%")
                ->orWhere('PLACA_OUT', 'like', "%{$busca}%")->orWhereHas('gestor', fn ($u) => $u->where('nome', 'like', "%{$busca}%"))))
            ->orderByDesc('DT_IN');
        $colunas = ['Entrada', 'Como entrou', 'Saída', 'Como saiu', 'Permanência', 'Gestor', 'Porteiro', 'Situação'];
        $linha = fn (MovimentoGestor $m) => [$this->dt($m->DT_IN), OperacaoPortaria::transporteGestor($m->VEICULO_IN, $m->PLACA_IN), $this->dt($m->DT_OUT),
            OperacaoPortaria::vazia($m->DT_OUT) ? '' : OperacaoPortaria::transporteGestor($m->VEICULO_OUT, $m->PLACA_OUT),
            (int) $m->STATUS === 0 ? 'na empresa há '.OperacaoPortaria::duracao($m->DT_IN) : OperacaoPortaria::duracao($m->DT_IN, $m->DT_OUT),
            $m->gestor?->nome ?? 'não identificado', $m->porteiro?->nome, $this->situacao($m->STATUS, ['Na empresa', 'Saiu', 'Alterado (sistema antigo)'])];

        return $this->responder($request, 'Relatório de gestores', 'portaria.relatorios.gestores', 'gestores', $q, $colunas, $linha, $de, $ate, $busca);
    }

    public function notas(Request $request)
    {
        [$de, $ate, $inicio, $fim, $busca] = $this->filtros($request);
        // Fornecedor: o nome ATUAL do cadastro pelo CNPJ (pedido do usuário em 16/12/2026); o gravado na nota não muda e
        // vai na coluna "Fornecedor gravado na nota" quando é diferente. A busca acha pelos dois.
        $nomes = app(NomesFornecedores::class);
        $cnpjsDoNome = $busca !== '' ? $nomes->cnpjsDoNome($busca) : [];
        $q = NotaFiscalPortaria::with(['porteiroEntrada:id,nome', 'porteiroSaida:id,nome'])
            ->whereBetween('DATA_IN', [$inicio, $fim])
            ->when($busca !== '', fn (Builder $q) => $q->where(fn ($w) => $w->where('FORNECEDOR', 'like', "%{$busca}%")->orWhere('NOME_MOTORISTA', 'like', "%{$busca}%")
                ->orWhere('RG_MOTO', 'like', "%{$busca}%")->orWhere('PLACA_VEICULO', 'like', "%{$busca}%")->orWhere('CHAVE_NFE', 'like', "%{$busca}%")
                ->orWhere('CNPJ', 'like', "%{$busca}%")->when($cnpjsDoNome !== [], fn ($n) => $n->orWhereIn('CNPJ', $cnpjsDoNome))
                ->when(ctype_digit($busca), fn ($n) => $n->orWhere('NR_NF', (int) $busca))))
            ->orderByDesc('DATA_IN')->orderBy('ID');
        $colunas = ['Entrada', 'Saída do motorista', 'Tempo na empresa', 'NF', 'Chave NF-e', 'Fornecedor', 'Fornecedor gravado na nota', 'CNPJ', 'Motorista', 'RG', 'Veículo', 'Placa', 'Responsável', 'Devolução', 'Porteiro (entrada)', 'Situação'];
        $linha = fn (NotaFiscalPortaria $n) => [$this->dt($n->DATA_IN), $this->dt($n->DATA_OUT),
            (int) $n->STATUS === 0 ? 'na empresa há '.OperacaoPortaria::duracao($n->DATA_IN) : OperacaoPortaria::duracao($n->DATA_IN, $n->DATA_OUT),
            $n->NR_NF !== null ? (string) (int) $n->NR_NF : '', $n->CHAVE_NFE, ...array_values($nomes->daNota($n->CNPJ, $n->FORNECEDOR)), $n->CNPJ, $n->NOME_MOTORISTA, $n->RG_MOTO, $n->VEICULO, $n->PLACA_VEICULO,
            $n->RESPONSAVEL, trim((string) $n->MATERIAL_DEVOLVIDO) === 'S' ? 'Sim' : 'Não', $n->porteiroEntrada?->nome,
            (int) $n->STATUS === 9 ? 'Excluída' : $this->situacao($n->STATUS, ['Motorista na empresa', 'Motorista saiu'])];

        return $this->responder($request, 'Relatório de notas fiscais', 'portaria.relatorios.notas', 'notas', $q, $colunas, $linha, $de, $ate, $busca);
    }

    /** @return array{0: string, 1: string, 2: Carbon, 3: Carbon, 4: string} de, até (local, Y-m-d), limites em UTC e busca */
    private function filtros(Request $request): array
    {
        $fuso = config('oee.fuso_exibicao');
        $hoje = now($fuso);
        $de = $this->data($request->query('de')) ?? $hoje->copy()->startOfMonth()->toDateString();
        $ate = $this->data($request->query('ate')) ?? $hoje->toDateString();
        if ($ate < $de) {
            [$de, $ate] = [$ate, $de];
        }

        return [$de, $ate, Carbon::parse($de, $fuso)->startOfDay()->utc(), Carbon::parse($ate, $fuso)->endOfDay()->utc(),
            mb_substr(trim((string) $request->query('busca', '')), 0, 50)];
    }

    private function data(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : null;
    }

    private function responder(Request $request, string $titulo, string $rota, string $tipo, Builder $q, array $colunas, callable $linha, string $de, string $ate, string $busca)
    {
        if ($request->boolean('csv')) {
            return $this->csv($q, $colunas, $linha, "portaria-{$tipo}-{$de}-a-{$ate}.csv");
        }
        $registros = $q->paginate(self::POR_PAGINA)->withQueryString();

        return view('portaria.relatorios.lista', [
            'titulo' => $titulo, 'rota' => $rota, 'tipo' => $tipo, 'colunas' => $colunas, 'registros' => $registros,
            'linhas' => $registros->getCollection()->map(fn ($r) => ['modelo' => $r, 'celulas' => $linha($r)]),
            'de' => $de, 'ate' => $ate, 'busca' => $busca,
            'podeExcluirNota' => $tipo === 'notas' && $request->user()->pode('portaria_remover'),
        ]);
    }

    private function csv(Builder $q, array $colunas, callable $linha, string $arquivo): StreamedResponse
    {
        return response()->streamDownload(function () use ($q, $colunas, $linha) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // Excel abre os acentos certos com o BOM
            fputcsv($saida, $colunas, ';');
            $q->chunk(500, function ($registros) use ($saida, $linha) {
                foreach ($registros as $r) {
                    fputcsv($saida, array_map(fn ($c) => self::celulaSegura($c), $linha($r)), ';');
                }
            });
            fclose($saida);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Célula que começa com = + - @ não vira fórmula no Excel. */
    private static function celulaSegura(mixed $valor): string
    {
        $texto = (string) ($valor ?? '');

        return preg_match('/^[=+\-@\t\r]/', $texto) ? "'".$texto : $texto;
    }

    private function dt(mixed $valor): string
    {
        return OperacaoPortaria::vazia($valor) ? '' : AppServiceProvider::dataHora($valor);
    }

    private function situacao(mixed $status, array $rotulos): string
    {
        return $rotulos[(int) $status] ?? (string) $status;
    }
}
