<?php

namespace App\Models\Cardapio;

use App\Models\Concerns\Auditavel;
use App\Models\Integra\Postagem;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cardápio da semana (imagem). Cada troca é uma linha nova (a mais recente vale; nada é apagado). `criado_por_id` =
 * quem postou: recebe o aviso dos pedidos de prato light. `id_post` = a postagem "Cardápio" publicada no Integra.
 * As datas da semana ficam como texto AAAA-MM-DD (dia local, sem fuso).
 */
class Cardapio extends Model
{
    use Auditavel;

    protected $table = 'cardapios';

    protected $fillable = ['semana_inicio', 'semana_fim', 'arquivo', 'tipo', 'tamanho', 'nome_original', 'observacao', 'id_post'];

    protected function casts(): array
    {
        return ['tamanho' => 'integer', 'id_post' => 'integer'];
    }

    public function postagem(): BelongsTo
    {
        return $this->belongsTo(Postagem::class, 'id_post', 'ID_POST');
    }

    public function postadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criado_por_id');
    }

    public function inicio(): Carbon
    {
        return Carbon::parse(substr((string) $this->semana_inicio, 0, 10));
    }

    public function fim(): Carbon
    {
        return Carbon::parse(substr((string) $this->semana_fim, 0, 10));
    }

    /** "07/12 a 11/12/2026" */
    public function periodo(): string
    {
        return $this->inicio()->format('d/m').' a '.$this->fim()->format('d/m/Y');
    }
}
