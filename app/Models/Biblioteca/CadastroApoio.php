<?php

namespace App\Models\Biblioteca;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cadastro de apoio da Biblioteca (autor, editora, categoria, localização, doador): só nome e situação, como nas
 * tabelas INF_BIBLI_* da Intranet. Desativado, nunca excluído.
 */
abstract class CadastroApoio extends Model
{
    use Auditavel;

    /** Coluna do livro que aponta para este cadastro. */
    public const CAMPO_LIVRO = '';

    protected $fillable = ['nome', 'ativo', 'intranet_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'intranet_id' => 'integer'];
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }

    public function scopeOrdenados(Builder $q): Builder
    {
        return $q->orderBy('nome');
    }

    public function livros(): HasMany
    {
        return $this->hasMany(Livro::class, static::CAMPO_LIVRO);
    }
}
