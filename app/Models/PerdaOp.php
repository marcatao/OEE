<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perda apontada numa OP (portal ou aplicativo): quantidade de peças e peso pelo PU do produto (B1_PESO).
 * Excluir não apaga: grava quem e quando (excluido_por_id / excluido_em) e a perda sai do total da OP.
 */
class PerdaOp extends Model
{
    use Auditavel;

    protected $table = 'perdas_op';

    /**
     * Defeitos da perda (lista fixa do formulário da qualidade; pedido do usuário em 08/12/2026), na ordem da tela.
     * O código é gravado em perdas_op.defeito; as perdas antigas ficam sem defeito (só com a observação digitada).
     */
    public const DEFEITOS = [
        'falha' => 'Falha',
        'cor' => 'Cor',
        'rebarba' => 'Rebarba',
        'pinta' => 'Pinta',
        'mancha' => 'Mancha',
        'umidade' => 'Umidade',
        'quebrada' => 'Quebrada',
        'rechupe' => 'Rechupe',
        'empenamento' => 'Empenamento',
        'marca_extrator' => 'Marca de extrator',
        'sujeira' => 'Sujeira',
        'riscos' => 'Riscos',
        'queimada' => 'Queimada',
        'marca_trinca' => 'Marca de trinca',
        'marca_agua' => "Marca d'água",
        'dispersao_material' => 'Dispersão do material',
    ];

    protected $fillable = ['ordem_producao_id', 'maquina_id', 'dia', 'quantidade', 'peso', 'peso_unitario', 'origem', 'observacao', 'turno', 'defeito'];

    /** Nome do defeito (null nas perdas antigas, sem defeito). */
    public function rotuloDefeito(): ?string
    {
        return $this->defeito ? (self::DEFEITOS[$this->defeito] ?? $this->defeito) : null;
    }

    /** Lista para o app e para a tela: [codigo, nome]. */
    public static function listaDefeitos(): array
    {
        return array_map(fn ($c, $n) => ['codigo' => $c, 'nome' => $n], array_keys(self::DEFEITOS), self::DEFEITOS);
    }

    protected function casts(): array
    {
        return ['dia' => 'date', 'quantidade' => 'float', 'peso' => 'float', 'peso_unitario' => 'float', 'excluido_em' => 'datetime', 'turno' => 'integer'];
    }

    public function excluida(): bool
    {
        return $this->excluido_em !== null;
    }

    public function ordemProducao(): BelongsTo
    {
        return $this->belongsTo(OrdemProducao::class);
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class)->withoutGlobalScopes();
    }

    public function excluidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'excluido_por_id');
    }
}
