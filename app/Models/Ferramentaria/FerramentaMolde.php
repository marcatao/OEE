<?php

namespace App\Models\Ferramentaria;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ferramenta / molde do portal (Ferramentaria › Ferramentas / moldes; pedido do usuário em 17/12/2026): cadastro
 * próprio, separado da SH4 do Protheus (`ferramentas`). É o "Ferramenta / molde" da SS da Ferramentaria. Desativado,
 * nunca excluído.
 */
class FerramentaMolde extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'ferr_ferramentas';

    protected $fillable = ['unidade', 'codigo', 'descricao', 'observacao', 'ativo'];

    // "codigo" sempre presente (mesmo vazio, no cadastro novo): sem ele, $f->codigo cairia no método codigo() e o Laravel o
    // trataria como relação (erro 500 em Ferramentas / moldes › Nova, 17/12/2026).
    protected $attributes = ['ativo' => true, 'unidade' => 'ferramentaria', 'codigo' => null];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->where('ferr_ferramentas.ativo', true);
    }

    /**
     * Mesma "cara" da ferramenta da SH4 (`codigo()` e `h4_descri`) para as telas de SS/OS que mostram a ferramenta/molde
     * (partials manutencao._maquina e _recurso-nome) sem saber de qual cadastro ela vem.
     */
    public function codigo(): string
    {
        return (string) ($this->attributes['codigo'] ?? '');
    }

    public function getH4DescriAttribute(): string
    {
        return (string) ($this->attributes['descricao'] ?? '');
    }

    /** "MD-0142 — Molde tampa caixa 4x2". */
    public function rotulo(): string
    {
        return $this->codigo.' — '.$this->descricao;
    }
}
