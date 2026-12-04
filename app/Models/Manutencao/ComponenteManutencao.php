<?php

namespace App\Models\Manutencao;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use App\Models\Maquina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Componente da manutenção ("como se fosse uma submáquina", pedido do usuário em 04/12/2026): cadastrado no portal
 * (Ordens de serviço › Componentes), por unidade, opcionalmente ligado à máquina de que faz parte. É incluído nas OS
 * da mesma unidade (box "Componentes" da OS, só no portal). Desativado, nunca excluído.
 */
class ComponenteManutencao extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'os_componentes';

    protected $fillable = ['unidade', 'codigo', 'descricao', 'maquina_id', 'observacao', 'ativo'];

    protected $attributes = ['ativo' => true, 'unidade' => 'manutencao'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('os_componentes.ativo', true);
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id')->withoutGlobalScopes();
    }

    public function nasOrdens(): HasMany
    {
        return $this->hasMany(ComponenteOs::class, 'componente_id');
    }

    /** "CMP-01 — Redutor da esteira". */
    public function rotulo(): string
    {
        return trim($this->codigo.' — '.$this->descricao);
    }
}
