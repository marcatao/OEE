<?php

namespace App\Models\Site;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Currículo enviado pela página Trabalhe conosco (para uma vaga ou para o banco de talentos). */
class Curriculo extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'site_curriculos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recebido_em' => 'datetime', 'lido_em' => 'datetime', 'aviso_enviado_em' => 'datetime',
            'aviso_tentativas' => 'integer', 'arquivo_bytes' => 'integer'];
    }

    public function oportunidade(): BelongsTo
    {
        return $this->belongsTo(Oportunidade::class, 'oportunidade_id');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsavel_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoSite::class, 'registro_id')->where('registro', EventoSite::CURRICULO)->orderByDesc('id');
    }

    public function numero(): string
    {
        return 'R-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function vaga(): string
    {
        return $this->oportunidade_titulo ?: 'Banco de talentos';
    }
}
