<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\IndicadoresManutencao;
use App\Support\AcessoOs;
use App\Support\UnidadePadraoTela;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ordens de serviço › Indicadores (pedido do usuário em 04/12/2026; permissão `os_indicadores`): os indicadores da
 * reunião setorial da manutenção calculados pelo portal (IndicadoresManutencao). Abas de unidade com a padrão gravada
 * (como nas listas de OS e SS) e período De/Até que SEMPRE abre no mês atual (até hoje).
 */
class IndicadoresController extends Controller
{
    public const TELA = 'os_indicadores';

    public function index(Request $request, IndicadoresManutencao $indicadores): View
    {
        $u = $request->user();
        $unidades = AcessoOs::unidadesHabilitadas($u);
        $unidade = UnidadePadraoTela::escolhida($u, self::TELA, $unidades, $request->query('unidade'));
        $hoje = CarbonImmutable::now(HorasManutencao::fuso())->startOfDay();
        $de = $this->data((string) $request->query('de')) ?? $hoje->startOfMonth();
        $ate = $this->data((string) $request->query('ate')) ?? $hoje;
        if ($de->gt($ate)) {
            [$de, $ate] = [$ate, $de];
        }
        if ($de->diffInDays($ate) > 400) { // período longo demais pesa a tela: até ~13 meses
            $de = $ate->subDays(400);
        }
        $setor = array_key_exists((string) $request->query('setor'), IndicadoresManutencao::SETOR_POR) ? (string) $request->query('setor') : IndicadoresManutencao::SETOR_PADRAO;
        // Tempos de atendimento e reparo (15/12/2026): "Só máquina parada" e "Média | Soma".
        $soParada = $request->boolean('parada');
        $tempo = $request->query('tempo') === 'soma' ? 'soma' : 'media';
        // Checks das seções (17/12/2026): "Só máquina parada" e "Retirar aprendizes" (área SENAI) de cada seção. Na
        // distribuição o "Retirar aprendizes" vem MARCADO (dist_aprendizes=0 desmarca).
        $opcoes = [
            'setor_parada' => $request->boolean('setor_parada'),
            'setor_aprendizes' => $request->boolean('setor_aprendizes'),
            'tempo_aprendizes' => $request->boolean('aprendizes'),
            'dist_aprendizes' => $request->query('dist_aprendizes') !== '0',
        ];

        return view('manutencao.indicadores', [
            'unidades' => $unidades,
            'unidade' => $unidade,
            'unidadePadrao' => UnidadePadraoTela::gravada($u, self::TELA),
            'de' => $de,
            'ate' => $ate,
            'setor' => $setor,
            'soParada' => $soParada,
            'tempo' => $tempo,
            'opcoes' => $opcoes,
            'mesAtual' => $de->equalTo($hoje->startOfMonth()) && $ate->equalTo($hoje),
        ] + $indicadores->dados($u, $unidade, $de, $ate, $setor, $soParada, $opcoes));
    }

    public function salvarPadrao(Request $request): RedirectResponse
    {
        $u = $request->user();
        $dados = $request->validate(['unidade' => ['required', Rule::in([UnidadePadraoTela::TODAS, ...AcessoOs::unidadesHabilitadas($u)])]]);
        UnidadePadraoTela::salvar($u, self::TELA, $dados['unidade']);

        return redirect()->route('os.indicadores', ['unidade' => $dados['unidade']])->with('ok', 'Unidade padrão dos indicadores: '
            .($dados['unidade'] === UnidadePadraoTela::TODAS ? 'todas' : (config('oee.unidades')[$dados['unidade']] ?? $dados['unidade'])).'.');
    }

    private function data(string $valor): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        $d = CarbonImmutable::createFromFormat('Y-m-d', $valor, HorasManutencao::fuso());

        return $d && $d->format('Y-m-d') === $valor ? $d->startOfDay() : null;
    }
}
