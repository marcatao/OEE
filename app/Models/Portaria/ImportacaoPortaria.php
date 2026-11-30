<?php

namespace App\Models\Portaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma execução da importação do histórico da Portaria (Intranet → portal), feita em etapas pelo botão da tela.
 * "progresso" guarda, por tabela, até onde já leu (último ID) e os contadores/avisos.
 */
class ImportacaoPortaria extends Model
{
    public $timestamps = false;

    protected $table = 'portaria_importacoes';

    protected $fillable = ['situacao', 'tabela_atual', 'progresso', 'mensagem', 'usuario_id', 'iniciado_em', 'sinal_em', 'concluido_em'];

    protected function casts(): array
    {
        return ['progresso' => 'array', 'iniciado_em' => 'datetime', 'sinal_em' => 'datetime', 'concluido_em' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /** Soma de um contador em todas as tabelas. */
    public function total(string $contador): int
    {
        return (int) collect($this->progresso ?? [])->sum(fn ($p) => (int) ($p[$contador] ?? 0));
    }
}
