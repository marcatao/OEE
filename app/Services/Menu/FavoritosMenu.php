<?php

namespace App\Services\Menu;

use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Favoritos do menu lateral (pedido do usuário em 16/12/2026): regra ÚNICA. Cada pessoa marca a estrela ao lado de uma
 * tela do menu; a tela vai para o grupo "Meus favoritos", logo abaixo do Integra (`layouts.portal`).
 *
 * Guarda só o NOME DA ROTA (`usuario_favoritos`). Quem pode ver o quê continua com o menu: o grupo é montado a partir
 * dos links que o menu já desenhou para a pessoa, então uma tela que ela perdeu o acesso simplesmente não aparece (a
 * linha fica, e volta se o acesso voltar).
 */
class FavoritosMenu
{
    public const MAXIMO = 20;

    /** @var array<int, list<string>> memória por requisição */
    private array $memoria = [];

    /** Rotas favoritas da pessoa, na ordem do grupo. @return list<string> */
    public function rotas(Usuario $u): array
    {
        return $this->memoria[(int) $u->id] ??= DB::table('usuario_favoritos')->where('usuario_id', $u->id)
            ->orderBy('ordem')->orderBy('id')->pluck('rota')->map(fn ($r) => (string) $r)->all();
    }

    /** Liga ou desliga a estrela da tela. Devolve se ficou favorita. */
    public function alternar(Usuario $u, string $rota): bool
    {
        $existe = DB::table('usuario_favoritos')->where('usuario_id', $u->id)->where('rota', $rota)->exists();
        unset($this->memoria[(int) $u->id]);
        if ($existe) {
            DB::table('usuario_favoritos')->where('usuario_id', $u->id)->where('rota', $rota)->delete();

            return false;
        }
        $this->exigirRotaDoMenu($rota);
        $total = DB::table('usuario_favoritos')->where('usuario_id', $u->id)->count();
        if ($total >= self::MAXIMO) {
            throw ValidationException::withMessages(['rota' => 'Você já tem '.self::MAXIMO.' favoritos. Tire a estrela de algum antes.']);
        }
        // Sem insertOrIgnore: o SQL Server não tem ("does not support inserting while ignoring errors"). A chave única
        // segura o clique duplo.
        try {
            DB::table('usuario_favoritos')->insert([
                'usuario_id' => $u->id,
                'rota' => $rota,
                'ordem' => (int) DB::table('usuario_favoritos')->where('usuario_id', $u->id)->max('ordem') + 1,
                'criado_em' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // já estava favorita: outro clique chegou antes
        }

        return true;
    }

    /** O grupo "Meus favoritos" está recolhido para a pessoa? (seta da seção, guardada por usuário) */
    public function recolhido(Usuario $u): bool
    {
        return (bool) $u->menu_favoritos_recolhido;
    }

    /** Abre ou recolhe o grupo "Meus favoritos" (direto na tabela: não é alteração de cadastro). */
    public function recolher(Usuario $u, bool $recolhido): void
    {
        DB::table('usuarios')->where('id', $u->id)->update(['menu_favoritos_recolhido' => $recolhido]);
        $u->menu_favoritos_recolhido = $recolhido;
        $u->syncOriginalAttribute('menu_favoritos_recolhido');
    }

    /** Só tela do portal: rota com nome, aberta por GET e sem parâmetro obrigatório (como os links do menu). */
    private function exigirRotaDoMenu(string $rota): void
    {
        $r = Route::getRoutes()->getByName($rota);
        $valida = $r && in_array('GET', $r->methods(), true) && ! preg_match('/\{[^}?]+\}/', $r->uri());
        if (! $valida) {
            throw ValidationException::withMessages(['rota' => 'Essa tela não pode ser favoritada.']);
        }
    }
}
