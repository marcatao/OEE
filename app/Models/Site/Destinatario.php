<?php

namespace App\Models\Site;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quem recebe por e-mail o que chega pelo site: um usuário do portal (o e-mail dele) ou um e-mail digitado.
 * origem = assunto (contato) | oportunidade (currículo da vaga) | curriculos (banco de talentos, origem_id vazio).
 */
class Destinatario extends Model
{
    public const ASSUNTO = 'assunto';

    public const OPORTUNIDADE = 'oportunidade';

    public const CURRICULOS = 'curriculos';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $table = 'site_destinatarios';

    protected $fillable = ['origem', 'origem_id', 'usuario_id', 'email'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** E-mail que recebe (o do usuário, se ele estiver ativo; senão o digitado). */
    public function enderecoEfetivo(): ?string
    {
        if ($this->usuario_id) {
            return $this->usuario && $this->usuario->ativo && $this->usuario->email ? mb_strtolower($this->usuario->email) : null;
        }

        return $this->email ? mb_strtolower($this->email) : null;
    }
}
