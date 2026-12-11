<?php

namespace App\Console\Commands;

use App\Models\ApontamentoEstado;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use Illuminate\Console\Command;

/**
 * SÓ LISTA (não altera nada) as SS automáticas que perderam a máquina na avaliação (pedido do usuário em 10/12/2026):
 * a avaliação no portal abria com a lista de máquinas da unidade escolhida e a máquina de outra unidade (ex.: SS da
 * legenda 97 do IoT aberta para a Tecnologia numa injetora da Manutenção) caía em "Sem máquina"; ao aprovar, a SS e a OS
 * ficavam sem ela. A máquina certa é a do apontamento real que abriu a SS (`apontamento_estado_id`).
 * A correção NÃO é feita aqui: o usuário decide depois de ver a lista.
 */
class MaquinasPerdidasNasSs extends Command
{
    protected $signature = 'os:maquinas-perdidas';

    protected $description = 'Lista (sem alterar) as SS automáticas e as OS delas que ficaram sem a máquina do apontamento';

    public function handle(): int
    {
        $linhas = [];
        SolicitacaoServico::withoutGlobalScopes()->where('automatica', true)->whereNull('maquina_id')->whereNotNull('apontamento_estado_id')
            ->orderBy('id')->chunkById(500, function ($lote) use (&$linhas) {
                $aps = ApontamentoEstado::withoutGlobalScopes()->whereIntegerInRaw('id', $lote->pluck('apontamento_estado_id')->map(fn ($i) => (int) $i)->all())
                    ->get(['id', 'maquina_id'])->keyBy(fn ($a) => (int) $a->id);
                $maquinas = Maquina::withoutGlobalScopes()->whereIntegerInRaw('id', $aps->pluck('maquina_id')->filter()->map(fn ($i) => (int) $i)->all())
                    ->get(['id', 'codigo', 'nome', 'unidade', 'centro_custo'])->keyBy(fn ($m) => (int) $m->id);
                foreach ($lote as $ss) {
                    $maquina = $maquinas->get((int) ($aps->get((int) $ss->apontamento_estado_id)?->maquina_id));
                    if (! $maquina) {
                        continue; // o apontamento não existe mais ou não tem máquina: nada a sugerir
                    }
                    $os = OrdemServico::withoutGlobalScopes()->where('solicitacao_id', $ss->id)->first(['id', 'maquina_id', 'status', 'centro_custo']);
                    $linhas[] = [
                        $ss->numeroFormatado(), SolicitacaoServico::STATUS[$ss->status] ?? $ss->status, $os?->numeroFormatado() ?? '—',
                        $os ? ($os->maquina_id ? 'com máquina' : 'SEM máquina') : '—',
                        "{$maquina->codigo} — {$maquina->nome}", config('oee.unidades')[$maquina->unidade] ?? $maquina->unidade,
                        trim((string) $maquina->centro_custo) ?: '—', trim((string) ($os->centro_custo ?? $ss->centro_custo)) ?: '—',
                    ];
                }
            });

        if ($linhas === []) {
            $this->info('Nenhuma SS automática sem a máquina do apontamento.');

            return self::SUCCESS;
        }
        $this->table(['SS', 'Situação da SS', 'OS', 'Máquina na OS', 'Máquina do apontamento', 'Unidade da máquina', 'CC da máquina', 'CC na SS/OS'], $linhas);
        $this->line(count($linhas).' SS sem a máquina. Nada foi alterado: a correção só depois da sua decisão.');

        return self::SUCCESS;
    }
}
