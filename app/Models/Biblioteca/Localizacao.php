<?php

namespace App\Models\Biblioteca;

/** Localização na estante (INF_BIBLI_CAMINHO). */
class Localizacao extends CadastroApoio
{
    public const CAMPO_LIVRO = 'localizacao_id';

    protected $table = 'biblioteca_localizacoes';
}
