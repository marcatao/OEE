<?php

namespace App\Models\Manutencao;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ativo NÃO produtivo da manutenção (ar-condicionado, compressor, empilhadeira, portão…): cadastrado só no portal
 * (Ordens de serviço › Ativos) para abrir SS/OS para ele no lugar da máquina, nas unidades de `oee.os_unidades_ativo`
 * (Manutenção). Desativado, nunca excluído.
 */
class AtivoManutencao extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'os_ativos';

    protected $fillable = ['unidade', 'codigo', 'descricao', 'tipo', 'local', 'local_id', 'centro_custo', 'marca_modelo', 'numero_serie', 'observacao', 'ativo'];

    protected $attributes = ['ativo' => true, 'unidade' => 'manutencao'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('os_ativos.ativo', true);
    }

    public function solicitacoes(): HasMany
    {
        return $this->hasMany(SolicitacaoServico::class, 'ativo_manutencao_id');
    }

    public function ordensServico(): HasMany
    {
        return $this->hasMany(OrdemServico::class, 'ativo_manutencao_id');
    }

    /**
     * Local cadastrado onde o ativo fica (Ordens de serviço › Locais, 09/12/2026). A coluna de texto `local` é a ANTIGA
     * (texto livre): continua gravada e aparece como "Local antigo" até o ativo ganhar um local cadastrado.
     */
    public function localCadastrado(): BelongsTo
    {
        return $this->belongsTo(LocalManutencao::class, 'local_id')->withoutGlobalScopes();
    }

    /** Nome do local: o cadastrado ou, sem ele, o texto antigo. */
    public function nomeDoLocal(): ?string
    {
        return $this->local_id && $this->localCadastrado ? $this->localCadastrado->nome : (trim((string) $this->local) ?: null);
    }

    /** "AC-01 — Ar-condicionado sala de reunião" (com o local, se houver). */
    public function rotulo(): string
    {
        $local = $this->nomeDoLocal();

        return trim($this->codigo.' — '.$this->descricao.($local ? " ({$local})" : ''));
    }
}
