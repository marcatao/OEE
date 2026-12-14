<?php

namespace App\Models\Biblioteca;

/** Quem doou o livro (INF_BIBLI_DOADOR). */
class Doador extends CadastroApoio
{
    public const CAMPO_LIVRO = 'doador_id';

    protected $table = 'biblioteca_doadores';
}
