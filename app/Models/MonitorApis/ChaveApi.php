<?php

namespace App\Models\MonitorApis;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Chave de uma API (consumo ou telemetria): só o SHA-256 fica gravado; revogar = `revogada_em`. */
class ChaveApi extends Model
{
    use Auditavel;

    protected $table = 'monitor_apis_chaves';

    public const TIPOS = ['consumo' => 'Consumo', 'telemetria' => 'Telemetria (da própria API)'];

    protected $fillable = ['api_id', 'consumidor_id', 'tipo', 'descricao', 'prefixo', 'hash', 'escopos', 'expira_em'];

    protected $hidden = ['hash'];

    protected function casts(): array
    {
        return ['expira_em' => 'datetime', 'revogada_em' => 'datetime', 'ultimo_uso_em' => 'datetime',
            'api_id' => 'integer', 'consumidor_id' => 'integer'];
    }

    public function api(): BelongsTo
    {
        return $this->belongsTo(ApiMonitorada::class, 'api_id');
    }

    public function consumidor(): BelongsTo
    {
        return $this->belongsTo(ConsumidorApi::class, 'consumidor_id');
    }

    public function revogadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revogada_por_id');
    }

    public function ativa(): bool
    {
        return $this->revogada_em === null && ($this->expira_em === null || $this->expira_em->isFuture());
    }

    public function situacao(): string
    {
        return match (true) {
            $this->revogada_em !== null => 'revogada',
            $this->expira_em !== null && $this->expira_em->isPast() => 'expirada',
            default => 'ativa',
        };
    }

    /** @return list<string> */
    public function listaEscopos(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->escopos))));
    }
}
