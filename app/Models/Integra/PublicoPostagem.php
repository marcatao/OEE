<?php

namespace App\Models\Integra;

use App\Models\Grupo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Público de uma postagem no portal: um grupo do portal ou, com grupo_id nulo, "Todos". */
class PublicoPostagem extends Model
{
    public $timestamps = false;

    protected $table = 'integra_publicos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'grupo_id' => 'integer'];
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    public function todos(): bool
    {
        return $this->grupo_id === null;
    }
}
