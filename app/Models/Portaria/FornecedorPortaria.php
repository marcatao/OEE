<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Fornecedor das notas fiscais da Portaria, pelo CNPJ da chave da NF-e (só da Portaria, sem vínculo com a SA2).
 * Consulta e cadastro pela regra única App\Services\Portaria\OperacaoPortaria (fornecedorDoCnpj / entradaNotas).
 */
class FornecedorPortaria extends Model
{
    use Auditavel;

    protected $table = 'portaria_fornecedores';

    protected $fillable = ['cnpj', 'nome', 'origem'];
}
