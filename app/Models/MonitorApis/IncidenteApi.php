<?php

namespace App\Models\MonitorApis;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Incidente de uma API: abre depois de N falhas seguidas (ou certificado vencendo) e fecha na recuperação. */
class IncidenteApi extends Model
{
    protected $table = 'monitor_apis_incidentes';

    public $timestamps = false;

    public const TIPOS = ['disponibilidade' => 'Fora do ar', 'certificado' => 'Certificado TLS'];

    protected $fillable = ['api_id', 'endpoint_id', 'tipo', 'severidade', 'resumo', 'aberto_em', 'reconhecido_em',
        'reconhecido_por_id', 'fechado_em', 'fechamento', 'fechado_por_id', 'nota'];

    protected function casts(): array
    {
        return ['aberto_em' => 'datetime', 'reconhecido_em' => 'datetime', 'fechado_em' => 'datetime',
            'api_id' => 'integer', 'endpoint_id' => 'integer'];
    }

    public function api(): BelongsTo
    {
        return $this->belongsTo(ApiMonitorada::class, 'api_id');
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(EndpointMonitorado::class, 'endpoint_id');
    }

    public function reconhecidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'reconhecido_por_id');
    }

    public function fechadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'fechado_por_id');
    }

    public function scopeAbertos(Builder $q): Builder
    {
        return $q->whereNull('fechado_em');
    }

    public function aberto(): bool
    {
        return $this->fechado_em === null;
    }
}
