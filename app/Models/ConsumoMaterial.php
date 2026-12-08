<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Apontamento de consumo de materiais de uma máquina na OP atual dela (antes o papel "Requisição de Material").
 * Responsável = criado_por_id (usuário logado); turno pelo horário (TurnoDaMaquina::turnoEm). Excluir não apaga:
 * grava quem e quando. Envio ao Protheus aprovado no portal (status_protheus). Regra única em App\Services\ConsumoMateriais.
 */
class ConsumoMaterial extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'consumos_materiais';

    /** Situação do envio ao Protheus. */
    public const STATUS = ['pendente' => 'Pendente de aprovação', 'aprovado' => 'Aprovado para o Protheus', 'enviado' => 'Enviado ao Protheus'];

    protected $fillable = ['unidade', 'maquina_id', 'ordem_producao_id', 'turno', 'apontado_em', 'dia', 'origem', 'observacao'];

    protected $attributes = ['status_protheus' => 'pendente'];

    protected function casts(): array
    {
        return ['apontado_em' => 'datetime', 'dia' => 'date', 'excluido_em' => 'datetime', 'turno' => 'integer',
            'aprovado_em' => 'datetime', 'enviado_protheus_em' => 'datetime'];
    }

    public function excluido(): bool
    {
        return $this->excluido_em !== null;
    }

    /** Pode editar ou excluir: não excluído e ainda não aprovado para o Protheus. */
    public function editavel(): bool
    {
        return ! $this->excluido() && ($this->status_protheus ?? 'pendente') === 'pendente';
    }

    public function rotuloStatus(): string
    {
        return self::STATUS[$this->status_protheus ?? 'pendente'] ?? (string) $this->status_protheus;
    }

    public function itens(): HasMany
    {
        return $this->hasMany(ConsumoMaterialItem::class, 'consumo_material_id');
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class)->withoutGlobalScopes();
    }

    public function ordemProducao(): BelongsTo
    {
        return $this->belongsTo(OrdemProducao::class);
    }

    public function excluidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'excluido_por_id');
    }

    public function aprovadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'aprovado_por_id');
    }
}
