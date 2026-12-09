<?php

namespace App\Models\Manutencao;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use App\Models\Edificacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Local da empresa (pedido do usuário em 09/12/2026): sala, banheiro, escritório, refeitório… cadastrado só no portal
 * (Ordens de serviço › Locais). A SS de qualquer unidade pode dizer ONDE é o serviço — sozinho (descarga do banheiro
 * do RH) ou junto da máquina, do ativo, da ferramenta ou do item de TI (projetor da sala de reunião). O ativo também
 * aponta o local onde fica. Desativado, nunca excluído.
 */
class LocalManutencao extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'os_locais';

    protected $fillable = ['unidade', 'codigo', 'nome', 'tipo', 'edificacao_id', 'andar', 'centro_custo', 'observacao', 'ativo'];

    protected $attributes = ['ativo' => true, 'unidade' => 'manutencao'];

    /** Sugestões de tipo (a tela aceita escrever um novo). */
    public const TIPOS = ['Sala', 'Sala de reunião', 'Banheiro', 'Escritório', 'Refeitório', 'Recepção', 'Vestiário',
        'Almoxarifado', 'Sala de servidores', 'Área externa'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('os_locais.ativo', true);
    }

    public function edificacao(): BelongsTo
    {
        return $this->belongsTo(Edificacao::class)->withoutGlobalScopes();
    }

    public function solicitacoes(): HasMany
    {
        return $this->hasMany(SolicitacaoServico::class, 'local_id');
    }

    public function ordensServico(): HasMany
    {
        return $this->hasMany(OrdemServico::class, 'local_id');
    }

    /** "SR-01 — Sala de reunião marketing · Sala de reunião · Prédio administrativo" (formato da lista da SS). */
    public function rotulo(): string
    {
        return implode(' · ', array_filter([trim($this->codigo.' — '.$this->nome), $this->tipo, $this->edificacao?->nome]));
    }

    /** "SR-01 — Sala de reunião marketing" (listas curtas). */
    public function rotuloCurto(): string
    {
        return trim($this->codigo.' — '.$this->nome);
    }
}
