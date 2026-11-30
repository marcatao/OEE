<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Motorista que entra com nota fiscal na Portaria (cadastro só da Portaria; não é usuário do portal). Tem um ou mais
 * veículos. Gravação pela regra única App\Services\Portaria\CadastroMotoristas.
 */
class Motorista extends Model
{
    use Auditavel;

    protected $table = 'portaria_motoristas';

    protected $fillable = ['rg', 'rg_normalizado', 'nome', 'telefone', 'ativo', 'origem'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function veiculos(): HasMany
    {
        return $this->hasMany(VeiculoMotorista::class, 'motorista_id');
    }

    public function veiculosAtivos(): HasMany
    {
        return $this->veiculos()->where('ativo', true)->orderBy('veiculo');
    }
}
