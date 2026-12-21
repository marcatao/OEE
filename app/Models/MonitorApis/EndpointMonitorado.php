<?php

namespace App\Models\MonitorApis;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Endpoint verificado pelo monitor (removido = `excluido_em`, nunca apagado). */
class EndpointMonitorado extends Model
{
    use Auditavel;

    protected $table = 'monitor_apis_endpoints';

    public const METODOS = ['GET', 'HEAD', 'POST', 'OPTIONS'];

    protected $fillable = ['api_id', 'metodo', 'caminho', 'descricao', 'monitorar', 'status_esperado', 'timeout_s', 'intervalo_min', 'latencia_alerta_ms'];

    protected function casts(): array
    {
        return [
            'api_id' => 'integer', 'monitorar' => 'boolean', 'ultimo_ok' => 'boolean', 'ultima_verificacao_em' => 'datetime',
            'status_esperado' => 'integer', 'timeout_s' => 'integer', 'intervalo_min' => 'integer',
            'latencia_alerta_ms' => 'integer', 'falhas_seguidas' => 'integer', 'excluido_em' => 'datetime',
        ];
    }

    public function api(): BelongsTo
    {
        return $this->belongsTo(ApiMonitorada::class, 'api_id');
    }

    public function urlCompleta(): string
    {
        return rtrim((string) $this->api->base_url, '/').'/'.ltrim((string) $this->caminho, '/');
    }

    /** Já passou o intervalo desde a última verificação (5 s de folga para o agendador de minuto em minuto). */
    public function vencido(): bool
    {
        return $this->ultima_verificacao_em === null
            || $this->ultima_verificacao_em->copy()->addMinutes($this->intervalo_min)->subSeconds(5)->isPast();
    }
}
