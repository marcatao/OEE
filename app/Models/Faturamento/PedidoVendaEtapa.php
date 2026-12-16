<?php

namespace App\Models\Faturamento;

use App\Services\Faturamento\EtapasPedidoVenda;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pedido de venda (filial + número): status do Protheus (C5_XSTEX → etapa), datas de cada status (dt_ax … dt_996),
 * valores e desde quando, resumidos pela procedure dbo.sp_calcular_etapas_pedidos_venda a partir de pedidos_venda
 * (SC5 + SC6, um item por linha). Só a procedure grava aqui.
 */
class PedidoVendaEtapa extends Model
{
    public $timestamps = false;

    protected $table = 'pedidos_venda_etapas';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['valor_total' => 'float', 'valor_saldo' => 'float', 'valor_faturado' => 'float', 'parcial' => 'boolean',
            'etapa_desde' => 'datetime', 'calculado_em' => 'datetime'];
    }

    public function numero(): string
    {
        return rtrim((string) $this->c5_num);
    }

    public function rotuloEtapa(): string
    {
        return EtapasPedidoVenda::ETAPAS[$this->etapa]['rotulo'] ?? 'Encerrado';
    }

    public function emAberto(): bool
    {
        return $this->etapa !== null && ! in_array($this->etapa, EtapasPedidoVenda::ENCERRADAS, true);
    }

    /** Valor mostrado na tela: o saldo a faturar (em aberto), o faturado ou o total (cancelado). */
    public function valor(): float
    {
        return match (true) {
            $this->emAberto() => (float) $this->valor_saldo,
            $this->etapa === EtapasPedidoVenda::FATURADO => (float) $this->valor_faturado,
            default => (float) $this->valor_total,
        };
    }

    /** Dias inteiros desde que o pedido entrou na etapa atual. */
    public function diasNaEtapa(?CarbonImmutable $agora = null): ?int
    {
        if (! $this->etapa_desde) {
            return null;
        }

        return max(0, (int) floor($this->etapa_desde->diffInMinutes($agora ?? CarbonImmutable::now(), true) / 1440));
    }

    /** "AAAAMMDD" → "dd/mm/aaaa" (vazio = "-"). */
    public static function data(?string $valor): string
    {
        $v = trim((string) $valor);

        return preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : '-';
    }
}
