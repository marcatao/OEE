<?php

namespace App\Models\Integra;

use Illuminate\Database\Eloquent\Model;

/** Tag desativada (a REP002 não tem situação): some da escolha; as postagens antigas continuam com ela. */
class TagDesativada extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'integra_tags_desativadas';

    protected $primaryKey = 'id_tag';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_tag' => 'integer', 'desativada_em' => 'datetime'];
    }
}
