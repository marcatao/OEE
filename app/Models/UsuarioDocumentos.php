<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Dados para documentos" de um usuário (Segurança › Usuários; dado PESSOAL, só o Administrador de Tecnologia vê e
 * edita): nacionalidade, RG, CPF e endereço — RG, CPF e endereço criptografados pela APP_KEY. Completam o termo de
 * comodato do Inventário de TI na geração (TermosResponsabilidade::gerar). O cargo é o do próprio usuário.
 */
class UsuarioDocumentos extends Model
{
    use Auditavel;

    protected $table = 'usuario_documentos';

    protected $fillable = ['usuario_id', 'nacionalidade', 'rg', 'cpf', 'endereco'];

    protected $hidden = ['rg', 'cpf', 'endereco'];

    protected function casts(): array
    {
        return ['rg' => 'encrypted', 'cpf' => 'encrypted', 'endereco' => 'encrypted'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** Dados no formato do termo (só os preenchidos): cargo (do usuário), nacionalidade, rg, cpf, endereco. */
    public static function paraTermo(?Usuario $u): array
    {
        if (! $u) {
            return [];
        }
        $d = self::where('usuario_id', $u->id)->first();

        return array_filter([
            'cargo' => trim((string) $u->cargo),
            'nacionalidade' => trim((string) $d?->nacionalidade),
            'rg' => trim((string) $d?->rg),
            'cpf' => trim((string) $d?->cpf),
            'endereco' => trim((string) $d?->endereco),
        ], fn ($v) => $v !== '');
    }
}
