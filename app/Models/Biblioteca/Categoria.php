<?php

namespace App\Models\Biblioteca;

/** Categoria / assunto (INF_BIBLI_CATEGORIA). */
class Categoria extends CadastroApoio
{
    public const CAMPO_LIVRO = 'categoria_id';

    protected $table = 'biblioteca_categorias';
}
