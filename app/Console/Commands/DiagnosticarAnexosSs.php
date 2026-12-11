<?php

namespace App\Console\Commands;

use App\Models\Manutencao\AnexoInteracaoOs;
use App\Models\Manutencao\AnexoSolicitacao;
use App\Models\Manutencao\InteracaoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * SÓ LEITURA: mostra os anexos de uma SS (e da OS gerada dela) como o banco e o disco estão, para entender por que o
 * app não mostra as fotos (pedido do usuário em 10/12/2026, SS 000132). Não altera nada.
 */
class DiagnosticarAnexosSs extends Command
{
    protected $signature = 'os:anexos-ss {numero : Número da SS (ex.: 132 ou 000132)}';

    protected $description = 'Mostra (sem alterar) os anexos de uma SS e da OS dela, no banco e no disco';

    public function handle(): int
    {
        $id = (int) preg_replace('/\D/', '', (string) $this->argument('numero'));
        $ss = SolicitacaoServico::withoutGlobalScopes()->find($id);
        if (! $ss) {
            $this->error("SS {$id} não encontrada.");

            return self::FAILURE;
        }
        $this->line("{$ss->numeroFormatado()} — {$ss->titulo} — situação {$ss->status}, unidade {$ss->unidade}");
        $linhas = AnexoSolicitacao::where('solicitacao_id', $ss->id)->orderBy('id')->get()->map(fn ($a) => [
            $a->id, $a->nome, $a->mime, $a->tamanho, $a->caminho, Storage::disk('local')->exists($a->caminho) ? 'sim' : 'NÃO',
        ])->all();
        $this->info('Anexos da SS (ss_anexos) — o que "Avaliar SS" do app lista:');
        $linhas ? $this->table(['id', 'nome', 'mime', 'bytes', 'caminho', 'arquivo existe'], $linhas) : $this->warn('  nenhum');
        // A relação usada pela API (pode diferir se algo estiver errado na chave).
        $this->line('Pela relação $ss->anexos: '.$ss->anexos()->count().' anexo(s).');

        $os = OrdemServico::withoutGlobalScopes()->where('solicitacao_id', $ss->id)->first();
        if ($os) {
            $anexosOs = AnexoInteracaoOs::whereIn('interacao_id', InteracaoOs::where('ordem_servico_id', $os->id)->select('id'))->orderBy('id')->get()
                ->map(fn ($a) => [$a->id, $a->nome, $a->mime, $a->caminho, Storage::disk('local')->exists($a->caminho) ? 'sim' : 'NÃO'])->all();
            $this->info("Anexos da {$os->numeroFormatado()} (interações) — o que \"Ver imagens\" do app lista:");
            $anexosOs ? $this->table(['id', 'nome', 'mime', 'caminho', 'arquivo existe'], $anexosOs) : $this->warn('  nenhum');
        }
        $this->line('Nada foi alterado.');

        return self::SUCCESS;
    }
}
