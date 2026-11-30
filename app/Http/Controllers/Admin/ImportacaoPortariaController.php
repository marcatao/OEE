<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Portaria\ImportacaoPortaria;
use App\Models\Usuario;
use App\Services\InfoBanco;
use App\Services\Portaria\ImportadorPortaria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Segurança › Importar Portaria (só Administrador de Tecnologia): copia o histórico da Portaria da Intranet antiga
 * para o portal (App\Services\Portaria\ImportadorPortaria), com o De-Para das pessoas e a conferência antes.
 */
class ImportacaoPortariaController extends Controller
{
    public function index(Request $request, ImportadorPortaria $importador, InfoBanco $banco): View
    {
        [$ok, $mensagem] = $importador->testarOrigem();
        $conferencia = null;
        $erroConferencia = null;
        if ($ok) {
            try {
                $conferencia = $importador->conferencia();
            } catch (Throwable $e) {
                $erroConferencia = 'Não foi possível conferir a Intranet: '.mb_strimwidth($e->getMessage(), 0, 300, '…');
            }
        }

        return view('admin.portaria-importacao', [
            'conexao' => $banco->descricao(config('portaria.conexao_origem', 'intranet')),
            'ok' => $ok,
            'mensagem' => $mensagem,
            'conferencia' => $conferencia,
            'erroConferencia' => $erroConferencia,
            'tabelas' => $importador->tabelas(),
            'dePara' => DeParaUsuarioPortaria::with('usuario')->orderBy('cd_func')->get(),
            'usuarios' => Usuario::orderBy('nome')->get(['id', 'nome', 'email', 'ativo']),
            'emAndamento' => $importador->emAndamento(),
            'historico' => ImportacaoPortaria::with('usuario')->latest('iniciado_em')->latest('id')->limit(10)->get(),
            'temPlanilha' => is_file((string) config('portaria.de_para_planilha')),
        ]);
    }

    /**
     * Uma etapa do botão "Importar". Sem "id": abre a importação (ou retoma a que está em andamento) e devolve o id
     * na hora. Com "id": continua de onde parou por alguns segundos. A tela chama de novo até "terminou".
     */
    public function etapa(Request $request, ImportadorPortaria $importador): JsonResponse
    {
        $dados = $request->validate(['id' => ['nullable', 'integer']]);
        $retomada = false;
        try {
            if (isset($dados['id'])) {
                $registro = ImportacaoPortaria::findOrFail($dados['id']);
                $registro = $importador->continuar($registro, $this->segundosPorEtapa());
            } else {
                $retomada = $importador->emAndamento() !== null;
                $registro = $importador->iniciar($request->user());
            }
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $registro->id,
            'situacao' => $registro->situacao,
            'terminou' => $registro->situacao !== 'executando',
            'retomada' => $retomada,
            'tabela' => $registro->tabela_atual,
            'descricao' => $registro->tabela_atual ? ($importador->tabelas()[$registro->tabela_atual]['descricao'] ?? '') : null,
            'tabelas' => collect($registro->progresso ?? [])->map(fn ($p, $t) => [
                'descricao' => $importador->tabelas()[$t]['descricao'] ?? $t,
                'lidos' => (int) $p['lidos'], 'novos' => (int) $p['novos'], 'ja_existiam' => (int) $p['ja_existiam'],
                'sem_de_para' => (int) $p['sem_de_para'], 'terminou' => (bool) $p['terminou'],
            ]),
            'lidos' => $registro->total('lidos'),
            'mensagem' => $registro->mensagem,
        ]);
    }

    /** Carrega o De-Para da planilha entregue (não troca o que já existe). */
    public function carregarPlanilha(Request $request, ImportadorPortaria $importador): RedirectResponse
    {
        try {
            $r = $importador->carregarPlanilha($request->user());
        } catch (RuntimeException $e) {
            return back()->with('erro', $e->getMessage());
        }
        $texto = "De-Para carregado da planilha: {$r['novos']} novos, {$r['existentes']} já existiam (não foram trocados)";
        if ($r['sem_usuario']) {
            $texto .= ", {$r['sem_usuario']} ignorados porque o usuário não existe mais no portal";
        }

        return back()->with('ok', $texto.'.');
    }

    /** Liga (ou troca) um código da Intranet a um usuário do portal. */
    public function salvarDePara(Request $request, ImportadorPortaria $importador): RedirectResponse
    {
        $dados = $request->validate([
            'cd_func' => ['required', 'integer', 'min:1'],
            'usuario_id' => ['required', 'integer', Rule::exists('usuarios', 'id')],
        ], [
            'cd_func.*' => 'Informe o código do funcionário na Intranet (CD_FUNC).',
            'usuario_id.*' => 'Escolha o usuário do portal.',
        ]);
        $item = $importador->definirDePara((int) $dados['cd_func'], (int) $dados['usuario_id'], $request->user());

        return back()->with('ok', "Código {$item->cd_func} da Intranet ligado a {$item->usuario->nome}. Importe de novo para completar os registros já importados.");
    }

    private function segundosPorEtapa(): int
    {
        $segundos = max(5, (int) config('portaria.segundos_por_etapa', 20));
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < $segundos + 45 && ! @set_time_limit($segundos + 45)) {
            $segundos = max(5, min($segundos, $limite - 12));
        }

        return $segundos;
    }
}
