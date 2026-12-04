<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Imagem de uma postagem (enviada no portal ou copiada da Intranet 4), no disco privado do portal (pasta integra/). */
class ImagemIntegra extends Model
{
    public $timestamps = false;

    protected $table = 'integra_imagens';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'tamanho' => 'integer', 'enviado_em' => 'datetime'];
    }

    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'enviado_por_id');
    }
}
