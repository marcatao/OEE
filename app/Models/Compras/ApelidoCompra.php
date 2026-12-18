<?php

namespace App\Models\Compras;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Apelido de um item comprado de um fornecedor (fornecedor + loja + produto). Regra: App\Services\Compras\ApelidosCompras. */
class ApelidoCompra extends Model
{
    use Auditavel;

    protected $table = 'compras_apelidos';

    protected $fillable = ['fornecedor_cod', 'fornecedor_loja', 'produto', 'apelido', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
