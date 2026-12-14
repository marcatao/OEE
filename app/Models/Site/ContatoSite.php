<?php

namespace App\Models\Site;

use App\Http\Controllers\Site\ContatoSiteController;
use Illuminate\Database\Eloquent\Model;

/**
 * Mensagem do formulário de contato do site público (base de leads). Gravada pelo
 * {@see ContatoSiteController}; nunca apagada.
 */
class ContatoSite extends Model
{
    protected $table = 'site_contatos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['criado_em' => 'datetime'];

    /** Perfis do formulário (valor gravado => texto da tela). */
    public const PERFIS = [
        'consumidor' => 'Sou consumidor',
        'lojista' => 'Sou lojista ou revendedor',
        'representante' => 'Sou representante',
        'arquiteto' => 'Sou arquiteto ou projetista',
        'instalador' => 'Sou instalador',
        'construtora' => 'Sou construtora',
    ];
}
