<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Linha extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'linhas';

    protected $fillable = ['unidade', 'planta_id', 'edificacao_id', 'codigo', 'nome', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function planta(): BelongsTo
    {
        return $this->belongsTo(Planta::class);
    }

    /** Edificação da linha (09/12/2026; vazia = linha ainda só na planta). */
    public function edificacao(): BelongsTo
    {
        return $this->belongsTo(Edificacao::class);
    }

    public function maquinas(): HasMany
    {
        return $this->hasMany(Maquina::class);
    }
}
