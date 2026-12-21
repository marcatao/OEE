<?php

namespace App\Models\MonitorApis;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** Segurança › Monitoramento de APIs: uma API externa monitorada (desativada, nunca excluída). */
class ApiMonitorada extends Model
{
    use Auditavel;

    protected $table = 'monitor_apis';

    public const SISTEMAS = ['protheus' => 'Protheus', 'site' => 'Site Alumbra', 'portaria' => 'Portaria', 'mercanet' => 'Mercanet',
        'oee' => 'Portal (OEE)', 'microsoft' => 'Microsoft', 'outro' => 'Outro'];

    public const SITUACOES = ['rascunho' => 'Rascunho', 'ativa' => 'Ativa', 'depreciada' => 'Depreciada', 'desativada' => 'Desativada'];

    /** Situações que o monitor verifica. */
    public const MONITORADAS = ['ativa', 'depreciada'];

    public const CRITICIDADES = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta'];

    public const AMBIENTES = ['producao' => 'Produção', 'homologacao' => 'Homologação', 'desenvolvimento' => 'Desenvolvimento'];

    public const AUTENTICACOES = ['nenhuma' => 'Nenhuma', 'basic' => 'Basic', 'bearer' => 'Bearer/JWT', 'apikey' => 'API Key', 'oauth2' => 'OAuth 2.0 (token)'];

    protected $fillable = [
        'codigo', 'nome', 'descricao', 'sistema_origem', 'ambiente', 'base_url', 'versao', 'situacao', 'criticidade',
        'responsavel_id', 'responsavel_email', 'auth_tipo', 'auth_cabecalho', 'documentacao_url', 'openapi_url',
        'dados_pessoais', 'validar_tls', 'falhas_para_incidente', 'limite_req_min', 'descontinuacao_em',
    ];

    protected $hidden = ['auth_valor_cifrado'];

    protected function casts(): array
    {
        return [
            'dados_pessoais' => 'boolean', 'validar_tls' => 'boolean', 'falhas_para_incidente' => 'integer',
            'limite_req_min' => 'integer', 'descontinuacao_em' => 'date', 'cert_expira_em' => 'datetime',
            'cert_verificado_em' => 'datetime', 'responsavel_id' => 'integer',
        ];
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsavel_id');
    }

    public function endpoints(): HasMany
    {
        return $this->hasMany(EndpointMonitorado::class, 'api_id')->whereNull('excluido_em');
    }

    public function chaves(): HasMany
    {
        return $this->hasMany(ChaveApi::class, 'api_id');
    }

    public function incidentes(): HasMany
    {
        return $this->hasMany(IncidenteApi::class, 'api_id');
    }

    public function incidenteAberto(): HasOne
    {
        return $this->hasOne(IncidenteApi::class, 'api_id')->whereNull('fechado_em')->latestOfMany('aberto_em');
    }

    public function monitorada(): bool
    {
        return in_array($this->situacao, self::MONITORADAS, true);
    }

    /** E-mail de quem recebe os alertas desta API: o do responsável (usuário do portal) ou o informado. */
    public function emailResponsavel(): ?string
    {
        return $this->responsavel?->email ?: ($this->responsavel_email ?: null);
    }

    public function nomeResponsavel(): ?string
    {
        return $this->responsavel?->nome ?: ($this->responsavel_email ?: null);
    }

    /** Grava a credencial do monitor cifrada (vazio = mantém a atual). */
    public function definirSegredo(?string $valor): void
    {
        if ($valor !== null && $valor !== '') {
            $this->auth_valor_cifrado = Crypt::encryptString($valor);
        }
    }

    /** Credencial do monitor; null se não há ou se a APP_KEY mudou (não abre). */
    public function segredo(): ?string
    {
        if (! $this->auth_valor_cifrado) {
            return null;
        }
        try {
            return Crypt::decryptString($this->auth_valor_cifrado);
        } catch (Throwable) {
            return null;
        }
    }

    public function temSegredo(): bool
    {
        return ! empty($this->auth_valor_cifrado);
    }
}
