<?php

namespace App\Models\RecursosHumanos;

use Illuminate\Database\Eloquent\Model;

/** Postagem automática do Integra de um dia de aniversários (`dia` AAAA-MM-DD local, único). */
class PostagemAniversario extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = 'criado_em';

    protected $table = 'rh_aniversarios_postagens';

    protected $fillable = ['dia', 'id_post', 'total'];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'total' => 'integer'];
    }
}
