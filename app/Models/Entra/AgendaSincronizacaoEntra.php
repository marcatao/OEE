<?php

namespace App\Models\Entra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuração ÚNICA da sincronização automática com o Entra ID (Segurança › Sincronização Entra ID). Sem linha no
 * banco valem os padrões da tabela (todo dia às 04:47, usuários e grupos, sem espelhar a situação) = o de antes.
 */
class AgendaSincronizacaoEntra extends Model
{
    protected $table = 'entra_sincronizacao_agenda';

    public $timestamps = false;

    /** ISO-8601: 1 = segunda … 7 = domingo. */
    public const DIAS = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];

    public const MAX_HORARIOS = 6;

    protected $fillable = ['ativo', 'dias_semana', 'horarios', 'usuarios', 'grupos', 'espelhar_situacao', 'refletir_no_entra'];

    protected $attributes = [
        'ativo' => true, 'dias_semana' => '1,2,3,4,5,6,7', 'horarios' => '04:47',
        'usuarios' => true, 'grupos' => true, 'espelhar_situacao' => false, 'refletir_no_entra' => false,
    ];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean', 'usuarios' => 'boolean', 'grupos' => 'boolean',
            'espelhar_situacao' => 'boolean', 'refletir_no_entra' => 'boolean',
            'executar_agora_em' => 'datetime', 'atualizado_em' => 'datetime',
        ];
    }

    /** @return list<int> */
    public function dias(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->dias_semana)), fn ($d) => isset(self::DIAS[$d])));
    }

    /** @return list<string> "HH:MM" em ordem */
    public function listaHorarios(): array
    {
        $lista = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->horarios)),
            fn ($h) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h))));
        sort($lista);

        return $lista;
    }

    /** Valores comparáveis (histórico). */
    public function retrato(): array
    {
        return [
            'ativo' => (bool) $this->ativo,
            'dias_semana' => implode(',', $this->dias()),
            'horarios' => implode(',', $this->listaHorarios()),
            'usuarios' => (bool) $this->usuarios,
            'grupos' => (bool) $this->grupos,
            'espelhar_situacao' => (bool) $this->espelhar_situacao,
            'refletir_no_entra' => (bool) $this->refletir_no_entra,
        ];
    }

    public function atualizadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'atualizado_por_id');
    }

    public function pedidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'executar_agora_por_id');
    }
}
