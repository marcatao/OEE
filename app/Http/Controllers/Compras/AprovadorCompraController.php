<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Sincronizacao;
use App\Models\Usuario;
use App\Services\Compras\AprovadoresCompras;
use App\Services\Compras\UsuariosProtheus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Compras › Aprovadores: vínculo dos usuários do Protheus — aprovadores da alçada (SCR) e compradores dos pedidos
 * (C7_USER) — com os usuários do portal; o vínculo grava o ID e o login do Protheus no cadastro do usuário.
 */
class AprovadorCompraController extends Controller
{
    public function index(Request $request, AprovadoresCompras $aprovadores, UsuariosProtheus $protheus): View
    {
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);
        $vinculo = in_array($request->query('vinculo'), ['com', 'sem'], true) ? (string) $request->query('vinculo') : '';
        $todos = $aprovadores->lista();
        $compradores = $protheus->compradores();

        return view('compras.aprovadores.index', [
            'lista' => $aprovadores->lista($busca, $vinculo),
            'totais' => ['todos' => $todos->count(), 'com' => $todos->filter(fn ($a) => $a['usuario'])->count(),
                'sem' => $todos->reject(fn ($a) => $a['usuario'])->count(),
                'sem_aguardando' => $todos->reject(fn ($a) => $a['usuario'])->where('aguardando', '>', 0)->count()],
            'compradores' => $protheus->compradores($busca, $vinculo),
            'totaisCompradores' => ['todos' => $compradores->count(), 'sem' => $compradores->reject(fn ($c) => $c['usuario'])->count()],
            'busca' => $busca,
            'vinculo' => $vinculo,
            'usuarios' => Usuario::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'email', 'id_protheus']),
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'pedidos_compra_protheus')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ]);
    }

    public function vincular(Request $request, AprovadoresCompras $aprovadores): RedirectResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:10'],
            'usuario_id' => ['nullable', 'integer'],
        ]);
        try {
            $r = $aprovadores->vincular($dados['codigo'], isset($dados['usuario_id']) ? (int) $dados['usuario_id'] : null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('erro', $e->getMessage());
        }
        $gravou = in_array($r['cadastro']['situacao'] ?? '', ['gravado'], true);
        $texto = $r['mudou'] ? 'Vínculo do aprovador salvo.' : ($gravou ? 'Cadastro do usuário atualizado.' : 'Nenhuma alteração no vínculo.');

        return redirect()->to(url()->previous(route('compras.aprovadores')).'#aprovador-'.$dados['codigo'])
            ->with('ok', $texto.$this->textoCadastro($r['cadastro']));
    }

    /** Comprador (C7_USER) → usuário do portal: grava o ID/login do Protheus no cadastro dele (vazio = desvincula). */
    public function vincularComprador(Request $request, UsuariosProtheus $protheus): RedirectResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:10'],
            'usuario_id' => ['nullable', 'integer'],
        ]);
        $codigo = trim($dados['codigo']);
        $voltar = url()->previous(route('compras.aprovadores')).'#comprador-'.$codigo;
        if (! DB::table('pedidos_compra_protheus')->where('c7_user', $codigo)->exists()) {
            return back()->with('erro', 'Comprador não encontrado nos pedidos de compra.');
        }
        if (empty($dados['usuario_id'])) {
            $antes = $protheus->liberar($codigo);

            return redirect()->to($voltar)->with('ok', $antes
                ? 'O ID Protheus '.$codigo.' saiu do cadastro de '.$antes->nome.'.' : 'Nenhuma alteração no vínculo.');
        }
        $usuario = Usuario::find((int) $dados['usuario_id']);
        if (! $usuario) {
            return back()->with('erro', 'Usuário do portal não encontrado.');
        }
        $r = $protheus->gravar($usuario, $codigo, true);

        return redirect()->to($voltar)->with('ok', ($r['situacao'] === 'gravado' ? 'Vínculo do comprador salvo.' : 'Nenhuma alteração no vínculo.')
            .$this->textoCadastro($r));
    }

    private function textoCadastro(?array $cadastro): string
    {
        if (! $cadastro) {
            return '';
        }
        $outro = $cadastro['outro'] ?? null;

        return match ($cadastro['situacao']) {
            'gravado' => ' ID e login do Protheus gravados no cadastro do usuário.'.($outro ? ' O ID saiu do cadastro de '.$outro->nome.'.' : ''),
            'sem_codigo' => ' O aprovador ainda não tem usuário do Protheus na alçada: o cadastro do usuário não mudou.',
            default => '',
        };
    }
}
