<?php

namespace App\Models\Biblioteca;

/** Autor do livro (INF_BIBLI_AUTOR). */
class Autor extends CadastroApoio
{
    public const CAMPO_LIVRO = 'autor_id';

    protected $table = 'biblioteca_autores';
}
