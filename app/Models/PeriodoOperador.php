<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Período em que um usuário foi o operador responsável de uma máquina com uma OP (tabela operadores_responsaveis;
 * regra única em App\Services\OperadorResponsavel). Vale de "inicio" até "encerrado_em" (trocado ou deixado sem
 * responsável) ou, sem ele, até "fim" (fim do turno). Datas em UTC.
 */
class PeriodoOperador extends Model
{
    public const AUTOMATICO = 'automatico';

    public const MANUAL = 'manual';

    protected $table = 'operadores_responsaveis';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $fillable = ['maquina_id', 'ordem_producao_id', 'usuario_id', 'origem', 'inicio', 'fim', 'encerrado_em',
        'definido_por_id', 'encerrado_por_id', 'apontamento_id'];

    protected function casts(): array
    {
        return ['inicio' => 'immutable_datetime', 'fim' => 'immutable_datetime', 'encerrado_em' => 'immutable_datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function definidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'definido_por_id');
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class)->withoutGlobalScopes();
    }

    /** Até quando vale: o encerramento antecipado ou o fim do turno. */
    public function terminaEm(): CarbonImmutable
    {
        return $this->encerrado_em !== null && $this->encerrado_em->lessThan($this->fim) ? $this->encerrado_em : $this->fim;
    }

    /** "Assumiu ao apontar" ou "Indicado por Fulano". */
    public function rotuloOrigem(): string
    {
        if ($this->origem === self::AUTOMATICO) {
            return 'Assumiu ao apontar';
        }

        return 'Indicado por '.($this->definidoPor?->nome ?? '—');
    }
}
