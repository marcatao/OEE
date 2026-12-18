<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Grupo de usuários. Os grupos dão as permissões de tela (catálogo em config/oee.php) e, se o administrador marcar, também
 * PERFIS (`perfis`). Grupo vindo do Entra ID (`entra_id`): só grupos de segurança; os membros são mantidos no Entra e
 * copiados pela importação (App\Services\ImportadorGruposEntra), nunca editados no portal.
 */
class Grupo extends Model
{
    use Auditavel;

    protected $table = 'grupos';

    protected $fillable = ['nome', 'descricao', 'ativo', 'entra_id', 'entra_sincronizado_em', 'perfis'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'perfis' => 'array', 'entra_sincronizado_em' => 'datetime', 'desativado_pelo_entra_em' => 'datetime'];
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'grupo_usuario');
    }

    /** Grupo do Entra ID (membros mantidos lá). */
    public function doEntra(): bool
    {
        return (string) $this->entra_id !== '';
    }

    /** @return list<string> perfis válidos que o grupo dá aos membros */
    public function perfisDoGrupo(): array
    {
        return array_values(array_intersect(array_keys(Usuario::perfisDisponiveis()), (array) ($this->perfis ?? [])));
    }

    /** @return list<string> */
    public function permissoes(): array
    {
        return DB::table('grupo_permissoes')->where('grupo_id', $this->id)->orderBy('permissao')->pluck('permissao')->all();
    }

    /** Troca as permissões do grupo pelas informadas (só chaves do catálogo). */
    public function definirPermissoes(array $permissoes): void
    {
        $validas = array_values(array_intersect(array_keys(config('oee.permissoes')), $permissoes));

        DB::transaction(function () use ($validas) {
            DB::table('grupo_permissoes')->where('grupo_id', $this->id)->delete();
            DB::table('grupo_permissoes')->insert(
                array_map(fn ($p) => ['grupo_id' => $this->id, 'permissao' => $p], $validas)
            );
        });
    }
}
