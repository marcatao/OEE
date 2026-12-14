<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Services\Biblioteca\ImportadorBiblioteca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Segurança › Importar Biblioteca (perfil:admin_tecnologia): traz da Intranet antiga (INF_BIBLI_*, só leitura) os
 * cadastros, livros, empréstimos e as capas, em etapas JSON (nunca a importação inteira numa requisição). As pessoas
 * pelo MESMO De-Para da Portaria e do Integra.
 */
class ImportacaoBibliotecaController extends Controller
{
    public function index(ImportadorBiblioteca $importador): View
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

        return view('admin.biblioteca-importacao', [
            'ok' => $ok, 'mensagem' => $mensagem, 'conferencia' => $conferencia, 'erroConferencia' => $erroConferencia,
            'temDePara' => DeParaUsuarioPortaria::query()->exists(),
            'estado' => $importador->estado(),
            'pastaCapas' => (string) config('biblioteca.pasta_capas_origem'),
            'buscaWeb' => (bool) config('biblioteca.busca_web'),
        ]);
    }

    /** Uma etapa do botão "Importar" (`iniciar` = começa outra; sem ele retoma). A tela chama até "terminou". */
    public function etapa(Request $request, ImportadorBiblioteca $importador): JsonResponse
    {
        try {
            if ($request->boolean('iniciar')) {
                $estado = $importador->estado();
                if (! $estado || $estado['etapa'] === 'fim') {
                    $importador->limpar();
                    $importador->iniciar($request->boolean('web'));
                }
            }
            $estado = $importador->continuar(max(5, (int) config('biblioteca.segundos_por_etapa', 20)));
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['erro' => 'Erro na importação: '.mb_strimwidth($e->getMessage(), 0, 300, '…')], 500);
        }

        return response()->json([
            'terminou' => $estado['etapa'] === 'fim',
            'etapa' => ImportadorBiblioteca::ETAPAS[$estado['etapa']] ?? $estado['etapa'],
            'contagem' => $estado['contagem'],
            'sem_de_para' => $estado['codigos_sem_de_para'],
            'erros' => $estado['erros'],
        ]);
    }
}
