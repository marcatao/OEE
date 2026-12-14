<?php

namespace App\Models\Site;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mensagem do formulário de contato do site público (base de leads, `site_contatos`; nunca apagada). Gravada pela regra
 * única App\Services\Site\ContatosSite::receber; o atendimento (situação, responsável, avisos) é do Webmaster › Contato.
 * `assunto` = texto do assunto no envio (renomear o assunto depois não muda); `assunto_id` = o cadastro do portal.
 */
class ContatoSite extends Model
{
    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'site_contatos';

    protected $guarded = ['id'];

    /** Perfis do formulário ("Você é", valor gravado => texto da tela). */
    public const PERFIS = [
        'consumidor' => 'Sou consumidor',
        'lojista' => 'Sou lojista ou revendedor',
        'representante' => 'Sou representante',
        'arquiteto' => 'Sou arquiteto ou projetista',
        'instalador' => 'Sou instalador',
        'construtora' => 'Sou construtora',
    ];

    protected function casts(): array
    {
        return ['criado_em' => 'datetime', 'lido_em' => 'datetime', 'aviso_enviado_em' => 'datetime',
            'aviso_tentativas' => 'integer'];
    }

    public function assuntoCadastro(): BelongsTo
    {
        return $this->belongsTo(AssuntoContato::class, 'assunto_id');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsavel_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoSite::class, 'registro_id')->where('registro', EventoSite::CONTATO)->orderByDesc('id');
    }

    public function numero(): string
    {
        return 'C-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function rotuloPerfil(): ?string
    {
        return $this->perfil ? (self::PERFIS[$this->perfil] ?? $this->perfil) : null;
    }

    public function rotuloAssunto(): string
    {
        return $this->assunto ?: 'Sem assunto';
    }
}
