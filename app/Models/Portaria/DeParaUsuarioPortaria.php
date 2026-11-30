<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * De-Para das pessoas da Portaria: código do funcionário na Intranet antiga (CD_FUNC) → usuário do portal. Usado só
 * na importação do histórico (a GER001 da Intranet nunca é consultada).
 */
class DeParaUsuarioPortaria extends Model
{
    use Auditavel;

    protected $table = 'portaria_de_para_usuarios';

    protected $fillable = ['cd_func', 'usuario_id', 'origem'];

    protected function casts(): array
    {
        return ['cd_func' => 'integer', 'usuario_id' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
