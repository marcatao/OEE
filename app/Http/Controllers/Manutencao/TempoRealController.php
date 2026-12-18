<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Services\Manutencao\ApontamentosTempoReal;
use App\Support\AcessoOs;
use App\Support\UnidadePadraoTela;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ordens de serviço › Apontamentos em tempo real (pedido do usuário em 18/12/2026, prévia aprovada): quem está apontando
 * agora e, com período, os apontamentos finalizados. Abas por unidade (a padrão gravada em filtros_usuarios, tela
 * `os_tempo_real`); a área de dados atualiza a cada 30 s (?parcial=1). Regra: App\Services\Manutencao\ApontamentosTempoReal.
 */
class TempoRealController extends Controller
{
    public const TELA = 'os_tempo_real';

    public function __construct(private readonly ApontamentosTempoReal $tempoReal) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $unidades = AcessoOs::unidadesHabilitadas($u);
        abort_if($unidades === [], 403, 'Seu perfil não tem unidade habilitada nas Ordens de serviço.');
        $gravada = UnidadePadraoTela::gravada($u, self::TELA);
        $padrao = in_array($gravada, $unidades, true) ? $gravada : $unidades[0];
        $pedida = (string) $request->query('unidade', '');
        $unidade = in_array($pedida, $unidades, true) ? $pedida : $padrao;

        $data = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $filtros = [
            'colaborador' => $request->integer('colaborador') ?: null,
            'os' => trim((string) $request->query('os', '')) ?: null,
            'de' => $data($request->query('de')),
            'ate' => $data($request->query('ate')),
        ];
        $dados = $this->tempoReal->montar($u, $unidade, $filtros, max(1, $request->integer('pagina', 1)));
        // Links da paginação com os filtros, sem o ?parcial da atualização automática.
        $dados['apontamentos']->withPath(route('os.tempo-real'))->appends(['unidade' => $unidade] + array_filter($request->only(['colaborador', 'os', 'de', 'ate'])));

        return view($request->boolean('parcial') ? 'manutencao.tempo-real._conteudo' : 'manutencao.tempo-real.index', $dados + [
            'unidades' => $unidades,
            'unidade' => $unidade,
            'padrao' => $padrao,
            'filtros' => $filtros,
            'colaboradores' => $this->tempoReal->colaboradores($unidade),
        ]);
    }

    public function salvarPadrao(Request $request): RedirectResponse
    {
        $u = $request->user();
        $dados = $request->validate(['unidade' => ['required', Rule::in(AcessoOs::unidadesHabilitadas($u))]]);
        UnidadePadraoTela::salvar($u, self::TELA, $dados['unidade']);

        return redirect()->route('os.tempo-real', ['unidade' => $dados['unidade']])->with('ok', 'Unidade padrão salva.');
    }
}
