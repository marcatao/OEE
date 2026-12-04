<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Execução da importação do histórico do Integra da Intranet 4 (em etapas). */
class ImportacaoIntegra extends Model
{
    public $timestamps = false;

    protected $table = 'integra_importacoes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['progresso' => 'array', 'iniciado_em' => 'datetime', 'sinal_em' => 'datetime', 'concluido_em' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /** Soma de um contador em todas as etapas (lidos, novos, ja_existiam, sem_de_para...). */
    public function total(string $contador): int
    {
        return (int) collect($this->progresso ?? [])->sum(fn ($p) => (int) ($p[$contador] ?? 0));
    }
}
