<?php

namespace App\Models\Compras;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Tag de um pedido de compra (filial + número da SC7). Regra: App\Services\Compras\TagsPedidosCompra. */
class TagPedidoCompra extends Model
{
    use Auditavel;

    protected $table = 'compras_pedido_tags';

    protected $fillable = ['c7_filial', 'c7_num', 'tag', 'removido_em', 'removido_por_id'];

    protected function casts(): array
    {
        return ['removido_em' => 'datetime'];
    }
}
