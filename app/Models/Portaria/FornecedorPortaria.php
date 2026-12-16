<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Fornecedor das notas fiscais da Portaria, pelo CNPJ da chave da NF-e (só da Portaria, sem vínculo com a SA2).
 * Consulta e cadastro pela regra única App\Services\Portaria\OperacaoPortaria (fornecedorDoCnpj / entradaNotas).
 * O CNPJ nunca muda; o nome pode ser corrigido UMA vez na entrada da nota e depois fica confirmado (16/12/2026).
 */
class FornecedorPortaria extends Model
{
    use Auditavel;

    protected $table = 'portaria_fornecedores';

    protected $fillable = ['cnpj', 'nome', 'origem', 'nome_confirmado_em', 'nome_confirmado_por_id'];

    protected function casts(): array
    {
        return ['nome_confirmado_em' => 'datetime'];
    }

    /** Nome confirmado (travado): corrigido uma vez na entrada ou digitado pelo porteiro no cadastro (origem portal). */
    public function confirmado(): bool
    {
        return $this->nome_confirmado_em !== null || $this->origem === 'portal';
    }
}
