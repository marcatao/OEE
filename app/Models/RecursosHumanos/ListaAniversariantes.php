<?php

namespace App\Models\RecursosHumanos;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Planilha de aniversariantes enviada pela Gestão de RH para um mês. Cada envio é uma linha nova; a mais recente do
 * mês é a que vale (nada é apagado). `criado_por_id` = quem enviou (autor da postagem do Integra).
 */
class ListaAniversariantes extends Model
{
    use Auditavel;

    protected $table = 'rh_aniversariantes_listas';

    protected $fillable = ['ano', 'mes', 'arquivo_nome', 'total'];

    protected function casts(): array
    {
        return ['ano' => 'integer', 'mes' => 'integer', 'total' => 'integer'];
    }

    public function pessoas(): HasMany
    {
        return $this->hasMany(Aniversariante::class, 'lista_id')->orderBy('dia')->orderBy('nome');
    }
}
