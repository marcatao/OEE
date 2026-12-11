<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\ImportacaoIntegra;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Usuario;
use App\Services\InfoBanco;
use App\Services\Integra\DeParaIntegra;
use App\Services\Integra\ImportadorIntegra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
            'grupos' => DeParaIntegra::gruposEntra()->orderBy('nome')->get(['id', 'nome', 'ativo']),
            'emAndamento' => $importador->emAndamento(),
            'historico' => ImportacaoIntegra::with('usuario')->latest('iniciado_em')->latest('id')->limit(10)->get(),
            'pastaImagens' => implode(' e ', (array) config('integra.pastas_imagens_origem', [])),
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
            'destino' => ['nullable', 'string', Rule::in(['', 'todos', ...DeParaIntegra::gruposEntra()->pluck('id')->map(fn ($i) => (string) $i)->all()])],
        ], ['destino.*' => 'Escolha um grupo do portal, "Todos" ou "Nenhum".']);
        $destino = (string) ($dados['destino'] ?? '');
        $item = $importador->definirDeParaGrupo((int) $dados['id_grupo_intranet'],
            $destino !== '' && $destino !== 'todos' ? (int) $destino : null, $destino === 'todos', $request->user());
        $alvo = $item->todos ? 'Todos' : ($item->grupo?->nome ?? 'nenhum grupo (só moderadores)');

        return back()->with('ok', "Grupo {$item->id_grupo_intranet} da Intranet ligado a: {$alvo}. Importe de novo para completar o público das postagens já importadas.");
    }

    /** Planilha do De-Para (CSV com ; para o Excel): grupos, usuários ou grupos do Entra ID. */
    public function planilha(Request $request, DeParaIntegra $dePara): StreamedResponse|RedirectResponse
    {
        $tipo = (string) $request->query('tipo', 'grupos');
        try {
            [$colunas, $linhas] = match ($tipo) {
                'usuarios' => $dePara->planilhaUsuarios(),
                'entra' => $dePara->planilhaGruposEntra(),
                default => $dePara->planilhaGrupos(),
            };
        } catch (Throwable $e) {
            return back()->with('erro', 'Não foi possível montar a planilha: '.mb_strimwidth($e->getMessage(), 0, 300, '…'));
        }
        $nome = match ($tipo) {
            'usuarios' => 'integra-de-para-usuarios.csv',
            'entra' => 'integra-grupos-entra-id.csv',
            default => 'integra-de-para-grupos.csv',
        };

        return response()->streamDownload(function () use ($colunas, $linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // Excel abre os acentos certos com o BOM
            fputcsv($saida, $colunas, ';');
            foreach ($linhas as $linha) {
                fputcsv($saida, array_map(fn ($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) ? "'".$c : $c, $linha), ';');
            }
            fclose($saida);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Recebe a planilha preenchida (grupos → grupo do Entra ID; usuários → e-mail do usuário do portal). */
    public function importarPlanilha(Request $request, DeParaIntegra $dePara): RedirectResponse
    {
        $request->validate(['planilha' => ['required', 'file', 'max:5120', 'mimes:csv,txt']],
            ['planilha.required' => 'Escolha a planilha (CSV).', 'planilha.mimes' => 'Envie a planilha salva como CSV.', 'planilha.max' => 'A planilha passa de 5 MB.']);
        try {
            $r = $dePara->importar($request->file('planilha')->getRealPath(), $request->user());
        } catch (RuntimeException $e) {
            return back()->with('erro', $e->getMessage());
        }
        $texto = ($r['tipo'] === 'grupos' ? 'De-Para dos grupos' : 'De-Para dos usuários')
            ." importado: {$r['alterados']} alterados, {$r['iguais']} já estavam iguais, {$r['vazios']} em branco (não mudaram)";
        if ($r['erros']) {
            return back()->with('erro', $texto.'. Linhas com problema (não importadas): '.implode(' ', array_slice($r['erros'], 0, 15))
                .(count($r['erros']) > 15 ? ' … e mais '.(count($r['erros']) - 15).'.' : ''));
        }

        return back()->with('ok', $texto.'.'.($r['tipo'] === 'grupos' ? ' Clique em "Aplicar nas postagens" para trocar o público das postagens já importadas.' : ''));
    }

    /** Aplica o De-Para dos grupos no público das postagens vindas da Intranet (as editadas no portal ficam). */
    public function aplicar(Request $request, DeParaIntegra $dePara): RedirectResponse
    {
        $r = $dePara->aplicarNasPostagens($request->user());

        return back()->with('ok', "De-Para aplicado: {$r['postagens']} postagens da Intranet conferidas, {$r['alteradas']} com o público trocado"
            .($r['editadas_puladas'] ? ", {$r['editadas_puladas']} editadas no portal ficaram como estavam" : '')
            .($r['sem_publico'] ? ", {$r['sem_publico']} ficaram sem público (só os moderadores veem até o grupo ter De-Para)" : '').'.');
    }

    /** Confere o que um usuário vê na Intranet × no portal (antes de liberar a produção). */
    public function conferirVisibilidade(Request $request, DeParaIntegra $dePara): View
    {
        $dados = $request->validate(['usuario' => ['nullable', 'integer']]);
        $usuario = isset($dados['usuario']) ? Usuario::find($dados['usuario']) : null;
        $resultado = null;
        $erro = null;
        if ($usuario) {
            try {
                $resultado = $dePara->compararVisibilidade($usuario);
            } catch (Throwable $e) {
                $erro = 'Não foi possível ler a Intranet: '.mb_strimwidth($e->getMessage(), 0, 300, '…');
            }
        }

        return view('admin.integra-visibilidade', [
            'usuarios' => Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'email']),
            'usuario' => $usuario,
            'resultado' => $resultado,
            'erro' => $erro,
        ]);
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
