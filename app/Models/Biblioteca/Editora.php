<?php

namespace App\Models\Biblioteca;

/** Editora (INF_BIBLI_EDITORA). */
class Editora extends CadastroApoio
{
    public const CAMPO_LIVRO = 'editora_id';

    protected $table = 'biblioteca_editoras';
}
