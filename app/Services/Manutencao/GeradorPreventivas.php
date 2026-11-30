<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\PlanoPreventiva;
use App\Models\Manutencao\SolicitacaoServico;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PAMP: gera sozinho as OS preventivas dos planos ativos. Cada plano tem a próxima data (proxima_em); quando ela está a
 * "antecedencia_dias" de hoje (ou já passou), cria a OS (uma por plano e data: índice único) com o checklist do plano e
 * avança a próxima data pela periodicidade (semanal, quinzenal ou os meses marcados no ano).
 */
final class GeradorPreventivas
{
    public function __construct(private FluxoOrdemServico $fluxo) {}

    /**
     * Gera as OS preventivas devidas. Uma geração por vez (agendador × botão "Gerar agora"): a segunda espera a primeira
     * terminar e só cria o que ainda faltar — a mesma OS (plano + data prevista) nunca sai duas vezes.
     *
     * @return list<OrdemServico> OS criadas
     */
    public function gerar(?CarbonImmutable $hoje = null): array
    {
        return Cache::lock('os-gerar-preventivas', 600)->block(120, fn () => $this->gerarAgora($hoje));
    }

    /** @return list<OrdemServico> */
    private function gerarAgora(?CarbonImmutable $hoje): array
    {
        $hoje ??= CarbonImmutable::now(HorasManutencao::fuso())->startOfDay();
        $criadas = [];
        $planos = PlanoPreventiva::withoutGlobalScopes()->where('ativo', true)->whereNull('excluido_em')->with(['itens' => fn ($q) => $q->where('ativo', true)->orderBy('ordem')])->get();
        foreach ($planos as $plano) {
            if ($plano->proxima_em === null) {
                $plano->proxima_em = self::proximaData($plano, $hoje->subDay());
                $plano->save();
            }
            // Limite de voltas: um plano esquecido há anos não gera centenas de OS de uma vez (só as do último ano).
            for ($voltas = 0; $voltas < 60 && $plano->proxima_em !== null; $voltas++) {
                $data = CarbonImmutable::parse($plano->proxima_em->format('Y-m-d'), HorasManutencao::fuso());
                if ($data->subDays((int) $plano->antecedencia_dias) > $hoje) {
                    break;
                }
                if ($data >= $hoje->subYear()) {
                    $os = $this->criarOs($plano, $data);
                    if ($os) {
                        $criadas[] = $os;
                    }
                }
                $plano->proxima_em = self::proximaData($plano, $data);
                $plano->save();
            }
        }

        return $criadas;
    }

    private function criarOs(PlanoPreventiva $plano, CarbonImmutable $data): ?OrdemServico
    {
        // Sem escopo de unidade: pelo botão, o usuário logado não enxerga as OS de outras unidades (e geraria de novo).
        $existe = OrdemServico::withoutGlobalScopes()->where('plano_preventiva_id', $plano->id)->whereDate('prevista_para', $data->format('Y-m-d'))->exists();
        if ($existe) {
            return null;
        }

        return DB::transaction(function () use ($plano, $data) {
            $maquina = $plano->maquina()->withoutGlobalScopes()->first();
            // Solicitante = o usuário do mantenedor responsável do plano: é ele quem avalia a OS ao concluir.
            $solicitanteId = $plano->responsavel_id ? $plano->responsavel()->value('usuario_id') : null;
            $os = OrdemServico::create([
                'solicitante_id' => $solicitanteId ? (int) $solicitanteId : null,
                'unidade' => $plano->unidade === 'ambos' ? ($maquina && $maquina->unidade !== 'ambos' ? $maquina->unidade : 'manutencao') : $plano->unidade,
                'plano_preventiva_id' => $plano->id,
                'prevista_para' => $data->format('Y-m-d'),
                'tipo' => 'preventiva',
                'maquina_id' => $plano->maquina_id,
                'area_executante_id' => $plano->area_executante_id,
                'centro_custo' => $maquina?->centro_custo,
                'prioridade' => SolicitacaoServico::prioridadeAtual($plano->prioridade),
                'maquina_parada' => false,
                'titulo' => mb_substr("Preventiva {$plano->codigo}: {$plano->descricao}", 0, 120),
                'descricao' => "Preventiva {$plano->codigo}: {$plano->descricao}",
                'responsavel_id' => $plano->responsavel_id,
                'status' => 'aberta',
            ]);
            if ($plano->responsavel_id) {
                $os->incluirMantenedor((int) $plano->responsavel_id);
            }
            $this->fluxo->garantirChecklistDoPlano($os); // o checklist cadastrado no plano
            $this->fluxo->registrar($os, null, 'gerada_preventiva', null, 'aberta', "Gerada pela PAMP para {$data->format('d/m/Y')}", null);

            return $os;
        });
    }

    /** Próxima data depois de $depoisDe, pela periodicidade do plano. */
    public static function proximaData(PlanoPreventiva $plano, CarbonImmutable $depoisDe): ?CarbonImmutable
    {
        $base = $depoisDe->startOfDay();

        if ($plano->periodicidade === 'semanal' || $plano->periodicidade === 'quinzenal') {
            $passo = $plano->periodicidade === 'semanal' ? 7 : 14;
            // A partir da última data programada (se houver) para manter o mesmo dia da semana.
            $atual = $plano->proxima_em ? CarbonImmutable::parse($plano->proxima_em->format('Y-m-d'), HorasManutencao::fuso()) : $base;
            while ($atual <= $base) {
                $atual = $atual->addDays($passo);
            }

            return $atual;
        }

        $meses = str_pad((string) $plano->meses, 12, '0');
        if (! str_contains($meses, '1')) {
            return null;
        }
        $dia = max(1, min(28, (int) ($plano->dia_mes ?: 1)));
        $mes = $base->startOfMonth();
        for ($i = 0; $i < 25; $i++, $mes = $mes->addMonth()) {
            if ($meses[$mes->month - 1] === '1') {
                $data = $mes->setDay($dia);
                if ($data > $base) {
                    return $data;
                }
            }
        }

        return null;
    }
}
