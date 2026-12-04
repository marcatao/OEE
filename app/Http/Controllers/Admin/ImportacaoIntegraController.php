<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Grupo;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\ImportacaoIntegra;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Services\InfoBanco;
use App\Services\Integra\ImportadorIntegra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Segurança › Importar Integra (só Administrador de Tecnologia, como a da Portaria): copia o histórico do Integra da
 * Intranet 4 para o portal (App\Services\Integra\ImportadorIntegra), com a conferência antes, o De-Para das pessoas (o
 * mesmo da Portaria) e o De-Para dos grupos (público das postagens).
 */
class ImportacaoIntegraController extends Controller
{
    public function index(ImportadorIntegra $importador, InfoBanco $banco): View
    {
        [$ok, $mensagem] = $importador->testarOrigem();
        $conferencia = null;
        $erroConferencia = null;
        if ($ok) {
            try {
                $importador->prepararGruposDePara(auth()->user());
                $conferencia = $importador->conferencia();
            } catch (Throwable $e) {
                $erroConferencia = 'Não foi possível conferir a Intranet: '.mb_strimwidth($e->getMessage(), 0, 300, '…');
            }
        }

        return view('admin.integra-importacao', [
            'conexao' => $banco->descricao(config('integra.conexao_origem', 'intranet')),
            'ok' => $ok,
            'mensagem' => $mensagem,
            'conferencia' => $conferencia,
            'erroConferencia' => $erroConferencia,
            'temDePara' => DeParaUsuarioPortaria::query()->exists(),
            'deParaGrupos' => DeParaGrupoIntegra::with('grupo')->orderBy('nome_intranet')->orderBy('id_grupo_intranet')->get(),
            'grupos' => Grupo::orderBy('nome')->get(['id', 'nome', 'ativo']),
            'emAndamento' => $importador->emAndamento(),
            'historico' => ImportacaoIntegra::with('usuario')->latest('iniciado_em')->latest('id')->limit(10)->get(),
            'pastaImagens' => (string) config('integra.pasta_imagens_origem'),
        ]);
    }

    /** Uma etapa do botão "Importar" (sem id: abre ou retoma; com id: continua). A tela chama até "terminou". */
    public function etapa(Request $request, ImportadorIntegra $importador): JsonResponse
    {
        $dados = $request->validate(['id' => ['nullable', 'integer']]);
        $retomada = false;
        try {
            if (isset($dados['id'])) {
                $registro = $importador->continuar(ImportacaoIntegra::findOrFail($dados['id']), $this->segundosPorEtapa());
            } else {
                $retomada = $importador->emAndamento() !== null;
                $registro = $importador->iniciar($request->user());
            }
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
        $etapas = $importador->etapas();

        return response()->json([
            'id' => $registro->id,
            'situacao' => $registro->situacao,
            'terminou' => $registro->situacao !== 'executando',
            'retomada' => $retomada,
            'tabela' => $registro->tabela_atual,
            'tabelas' => collect($registro->progresso ?? [])->map(fn ($p, $t) => [
                'descricao' => $etapas[$t] ?? $t,
                'lidos' => (int) $p['lidos'], 'novos' => (int) $p['novos'], 'ja_existiam' => (int) $p['ja_existiam'],
                'sem_de_para' => (int) $p['sem_de_para'], 'faltando' => (int) ($p['faltando'] ?? 0), 'terminou' => (bool) $p['terminou'],
            ]),
            'lidos' => $registro->total('lidos'),
            'mensagem' => $registro->mensagem,
        ]);
    }

    /** Liga um grupo da Intranet a um grupo do portal, a "Todos" ou a nenhum (só moderadores). */
    public function salvarDeParaGrupo(Request $request, ImportadorIntegra $importador): RedirectResponse
    {
        $dados = $request->validate([
            'id_grupo_intranet' => ['required', 'integer', 'min:1'],
            'destino' => ['nullable', 'string', Rule::in(['', 'todos', ...Grupo::pluck('id')->map(fn ($i) => (string) $i)->all()])],
        ], ['destino.*' => 'Escolha um grupo do portal, "Todos" ou "Nenhum".']);
        $destino = (string) ($dados['destino'] ?? '');
        $item = $importador->definirDeParaGrupo((int) $dados['id_grupo_intranet'],
            $destino !== '' && $destino !== 'todos' ? (int) $destino : null, $destino === 'todos', $request->user());
        $alvo = $item->todos ? 'Todos' : ($item->grupo?->nome ?? 'nenhum grupo (só moderadores)');

        return back()->with('ok', "Grupo {$item->id_grupo_intranet} da Intranet ligado a: {$alvo}. Importe de novo para completar o público das postagens já importadas.");
    }

    private function segundosPorEtapa(): int
    {
        $segundos = max(5, (int) config('integra.segundos_por_etapa', 20));
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < $segundos + 45 && ! @set_time_limit($segundos + 45)) {
            $segundos = max(5, min($segundos, $limite - 12));
        }

        return $segundos;
    }
}
