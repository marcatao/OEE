<?php

namespace App\Models\Site;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Assunto do campo "Qual é o objetivo do contato?" do site (Webmaster › Contato). Sem unidade: o site é da empresa toda.
 * Desativado sai do site; excluído (`excluido_em`) sai também do portal, mas os contatos recebidos continuam.
 */
class AssuntoContato extends Model
{
    use Auditavel;

    protected $table = 'site_assuntos_contato';

    protected $fillable = ['nome', 'descricao', 'ordem', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer', 'excluido_em' => 'datetime'];
    }

    public function scopeNaoExcluidos(Builder $q): Builder
    {
        return $q->whereNull('excluido_em');
    }

    /** Os que aparecem no formulário do site, na ordem. */
    public function scopeNoSite(Builder $q): Builder
    {
        return $q->whereNull('excluido_em')->where('ativo', true)->orderBy('ordem')->orderBy('nome');
    }

    public function destinatarios(): HasMany
    {
        return $this->hasMany(Destinatario::class, 'origem_id')->where('origem', Destinatario::ASSUNTO);
    }

    public function contatos(): HasMany
    {
        return $this->hasMany(ContatoSite::class, 'assunto_id');
    }
}
