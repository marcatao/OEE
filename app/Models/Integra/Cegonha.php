<?php

namespace App\Models\Integra;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Postagem do tipo Cegonha no Integra (21/12/2026): o bebê (nome, nascimento, menino/menina) e o colaborador ligado ao
 * login (pai ou mãe, com o setor). A foto é a primeira imagem do texto da postagem. Regras em
 * App\Services\Integra\CegonhaIntegra.
 */
class Cegonha extends Model
{
    use Auditavel;

    protected $table = 'integra_cegonhas';

    protected $fillable = ['id_post', 'nome_bebe', 'nascimento', 'sexo', 'usuario_id', 'parentesco', 'setor'];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'usuario_id' => 'integer', 'nascimento' => 'date'];
    }

    public function postagem(): BelongsTo
    {
        return $this->belongsTo(Postagem::class, 'id_post', 'ID_POST');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function menina(): bool
    {
        return $this->sexo === 'menina';
    }

    /** "o" ou "a", para "Olá, eu sou o Joaquim!". */
    public function artigo(): string
    {
        return $this->menina() ? 'a' : 'o';
    }

    public function rotuloParentesco(): string
    {
        return $this->parentesco === 'mae' ? 'Mãe' : 'Pai';
    }

    /** Primeiro nome + último sobrenome do colaborador (como no modelo da Intranet: "Pai: João Vitor"). */
    public function nomeResponsavel(): ?string
    {
        $nome = trim((string) $this->usuario?->nome);
        if ($nome === '') {
            return null;
        }
        $partes = preg_split('/\s+/u', $nome) ?: [];

        return count($partes) <= 2 ? $nome : $partes[0].' '.end($partes);
    }
}
