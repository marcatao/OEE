<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Postagem do Integra: mesma tabela e campos da Intranet 4 (REP001). STATUS 0 = rascunho, 1 = publicada, 9 = excluída
 * (só no portal; nada é apagado). AUTOR = usuarios.id. ID_GRUPO = texto com os grupos da Intranet separados por vírgula
 * (histórico); o público no portal fica em `integra_publicos`. Dados do portal (título, agendamento, fixar, edição,
 * exclusão) em `integra_postagens` (relação `portal`).
 */
class Postagem extends Model
{
    public const RASCUNHO = 0;

    public const PUBLICADA = 1;

    public const EXCLUIDA = 9;

    public $timestamps = false;

    protected $table = 'REP001';

    protected $primaryKey = 'ID_POST';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['AUTOR' => 'integer', 'TAG' => 'integer', 'STATUS' => 'integer', 'DT_POST' => 'datetime', 'DT_DESTAQUE' => 'datetime'];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'AUTOR');
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'TAG', 'ID_TAG');
    }

    public function portal(): HasOne
    {
        return $this->hasOne(PostagemPortal::class, 'id_post', 'ID_POST');
    }

    public function publicos(): HasMany
    {
        return $this->hasMany(PublicoPostagem::class, 'id_post', 'ID_POST');
    }

    /** Grupos da Intranet (REP001_), como vieram no histórico. */
    public function gruposIntranet(): HasMany
    {
        return $this->hasMany(PostagemGrupoIntranet::class, 'ID_POST', 'ID_POST');
    }

    public function curtidas(): HasMany
    {
        return $this->hasMany(Curtida::class, 'ID_POST', 'ID_POST');
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(Comentario::class, 'ID_POST', 'ID_POST');
    }

    public function visualizacoes(): HasMany
    {
        return $this->hasMany(Visualizacao::class, 'ID_POST', 'ID_POST');
    }

    public function imagens(): HasMany
    {
        return $this->hasMany(ImagemIntegra::class, 'id_post', 'ID_POST');
    }

    public function rascunho(): bool
    {
        return (int) $this->STATUS === self::RASCUNHO;
    }

    public function excluida(): bool
    {
        return (int) $this->STATUS === self::EXCLUIDA;
    }

    /** Publicada e já no ar (sem agendamento ou com a data do agendamento passada). */
    public function noAr(): bool
    {
        $agendada = $this->portal?->publicar_em;

        return (int) $this->STATUS === self::PUBLICADA && ($agendada === null || $agendada->lessThanOrEqualTo(now()));
    }

    /** Publicada com data futura: ainda não aparece no mural. */
    public function agendada(): bool
    {
        return (int) $this->STATUS === self::PUBLICADA && ! $this->noAr();
    }

    public function fixada(): bool
    {
        $ate = $this->portal?->fixado_ate;

        return $ate !== null && $ate->greaterThan(now());
    }
}
