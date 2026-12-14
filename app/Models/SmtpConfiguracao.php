<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Servidor de e-mail (SMTP) do portal — uma linha; senha criptografada pela APP_KEY (Segurança › SMTP). */
class SmtpConfiguracao extends Model
{
    use Auditavel;

    public const CRIPTOGRAFIAS = ['tls' => 'STARTTLS (porta 587)', 'ssl' => 'SSL/TLS direto (porta 465)', 'nenhuma' => 'Nenhuma (só rede interna)'];

    protected $table = 'smtp_configuracao';

    protected $fillable = ['host', 'porta', 'criptografia', 'usuario', 'senha', 'remetente_email', 'remetente_nome',
        'tempo_limite', 'verificar_certificado', 'ativo'];

    protected $hidden = ['senha'];

    protected function casts(): array
    {
        return ['senha' => 'encrypted', 'porta' => 'integer', 'tempo_limite' => 'integer', 'ativo' => 'boolean',
            'verificar_certificado' => 'boolean', 'ultimo_teste_em' => 'datetime', 'ultimo_teste_ok' => 'boolean'];
    }
}
