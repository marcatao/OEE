<?php

namespace App\Models\MonitorApis;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Quem consome as APIs (sistema, parceiro ou pessoa); desativado, nunca excluído. */
class ConsumidorApi extends Model
{
    use Auditavel;

    protected $table = 'monitor_apis_consumidores';

    public const TIPOS = ['sistema' => 'Sistema', 'parceiro' => 'Parceiro', 'usuario' => 'Pessoa'];

    protected $fillable = ['nome', 'tipo', 'contato_nome', 'contato_email', 'observacao', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function chaves(): HasMany
    {
        return $this->hasMany(ChaveApi::class, 'consumidor_id');
    }
}
