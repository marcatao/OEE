<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\FornecedorPortaria;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Portaria › Fornecedores (pedido do usuário em 16/12/2026): o Administrador de Tecnologia (`portaria_remover`) corrige o
 * nome do fornecedor das notas fiscais sem precisar dar entrada numa nota (e sem mexer no banco). O CNPJ nunca muda;
 * as notas já gravadas não mudam; cada correção pede o motivo e fica no histórico (`portaria_eventos`).
 */
class FornecedoresController extends Controller
{
    public const POR_PAGINA = 30;

    public function index(Request $request, OperacaoPortaria $operacao): View
    {
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 50);
        $digitos = preg_replace('/\D/', '', $busca);
        $situacao = in_array($request->query('situacao'), ['confirmados', 'pendentes'], true) ? $request->query('situacao') : 'todos';

        $consulta = FornecedorPortaria::query()->orderBy('nome');
        if ($busca !== '') {
            $consulta->where(function ($q) use ($busca, $digitos) {
                $q->where('nome', 'like', '%'.mb_strtoupper($busca).'%');
                if (strlen($digitos) >= 4) {
                    $q->orWhere('cnpj', 'like', '%'.$digitos.'%');
                }
            });
        }
        if ($situacao === 'confirmados') {
            $consulta->where(fn ($q) => $q->whereNotNull('nome_confirmado_em')->orWhere('origem', 'portal'));
        } elseif ($situacao === 'pendentes') {
            $consulta->whereNull('nome_confirmado_em')->where('origem', '<>', 'portal');
        }
        $fornecedores = $consulta->paginate(self::POR_PAGINA)->withQueryString();

        // CNPJ completo que ainda não está no cadastro, mas aparece nas notas antigas: também pode ser corrigido.
        $soNoHistorico = null;
        if (strlen($digitos) === 14 && ! FornecedorPortaria::where('cnpj', $digitos)->exists()) {
            $doHistorico = $operacao->fornecedorDoCnpj($digitos);
            $soNoHistorico = $doHistorico ? ['cnpj' => $digitos, 'nome' => $doHistorico['nome']] : null;
        }

        $cnpjs = $fornecedores->pluck('cnpj')->push($soNoHistorico['cnpj'] ?? null)->filter()->values()->all();

        return view('portaria.fornecedores', [
            'fornecedores' => $fornecedores,
            'soNoHistorico' => $soNoHistorico,
            'busca' => $busca,
            'situacao' => $situacao,
            'notas' => $this->notasPorCnpj($cnpjs),
            'historico' => $this->historico($fornecedores->pluck('id')->map(fn ($id) => (int) $id)->all()),
        ]);
    }

    public function corrigir(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $cnpj = preg_replace('/\D/', '', (string) $request->input('cnpj'));
        $nome = $operacao->corrigirFornecedor($cnpj, $request->input('nome'), $request->input('motivo'), $request->user());

        return back()->with('ok', 'Nome do fornecedor do CNPJ '.self::cnpj($cnpj)." corrigido para {$nome}. As próximas notas já saem com este nome.");
    }

    public static function cnpj(string $cnpj): string
    {
        return strlen($cnpj) === 14
            ? substr($cnpj, 0, 2).'.'.substr($cnpj, 2, 3).'.'.substr($cnpj, 5, 3).'/'.substr($cnpj, 8, 4).'-'.substr($cnpj, 12, 2)
            : $cnpj;
    }

    /** Notas (não excluídas) e a mais recente de cada CNPJ da página (o histórico grava com ou sem pontuação). */
    private function notasPorCnpj(array $cnpjs): array
    {
        if ($cnpjs === []) {
            return [];
        }
        $formas = [];
        foreach ($cnpjs as $c) {
            $formas[$c] = $c;
            $formas[self::cnpj($c)] = $c;
        }
        $resultado = [];
        // Chave só de dígitos vira INTEIRO no array do PHP: sem o strval o SQL Server converte a coluna CNPJ para bigint
        // e quebra nos CNPJs com pontuação (erro 500 de 16/12/2026; o SQLite dos testes não pega).
        $valores = array_map('strval', array_keys($formas));
        NotaFiscalPortaria::query()->whereIn('CNPJ', $valores)->where('STATUS', '<>', 9)
            ->groupBy('CNPJ')->selectRaw('CNPJ, COUNT(*) as total, MAX(DATA_IN) as ultima')->get()
            ->each(function ($linha) use ($formas, &$resultado) {
                $c = $formas[$linha->CNPJ] ?? null;
                if ($c === null) {
                    return;
                }
                $resultado[$c]['total'] = ($resultado[$c]['total'] ?? 0) + (int) $linha->total;
                $resultado[$c]['ultima'] = max((string) ($resultado[$c]['ultima'] ?? ''), (string) $linha->ultima);
            });

        return $resultado;
    }

    /** Correções de nome de cada fornecedor da página (mais recente primeiro), com quem fez. */
    private function historico(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('portaria_eventos as e')->leftJoin('usuarios as u', 'u.id', '=', 'e.usuario_id')
            ->where('e.tabela', OperacaoPortaria::EVENTO_FORNECEDOR)->whereIntegerInRaw('e.registro_id', $ids)
            ->orderByDesc('e.em')->get(['e.registro_id', 'e.acao', 'e.detalhe', 'e.em', 'u.nome'])
            ->groupBy(fn ($e) => (int) $e->registro_id)->all();
    }
}
