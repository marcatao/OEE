<?php

namespace App\Models\MonitorApis;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma verificação de um endpoint (retenção `apis.monitor.dias_verificacoes`). */
class VerificacaoApi extends Model
{
    protected $table = 'monitor_apis_verificacoes';

    public $timestamps = false;

    protected $fillable = ['endpoint_id', 'api_id', 'executado_em', 'status_http', 'latencia_ms', 'ok', 'erro'];

    protected function casts(): array
    {
        return ['executado_em' => 'datetime', 'ok' => 'boolean', 'status_http' => 'integer', 'latencia_ms' => 'integer',
            'api_id' => 'integer', 'endpoint_id' => 'integer'];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(EndpointMonitorado::class, 'endpoint_id');
    }
}
