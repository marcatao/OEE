<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Favoritos do menu lateral (16/12/2026): a estrela ao lado de cada tela liga/desliga a tela em "Meus favoritos"; só
 * telas do portal (rota GET sem parâmetro) e cada um só as suas.
 */
class FavoritosMenuTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $nome, array $perfis): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.$nome, 'nome' => $nome, 'email' => $nome.'@alumbra.com.br']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    public function test_estrela_liga_e_desliga_e_o_menu_mostra_o_grupo(): void
    {
        $u = $this->usuario('ana', ['gestao_rh']);

        $this->actingAs($u)->get('/oee/integra')->assertOk()
            ->assertSee('data-favoritar="cardapio.index"', false)->assertSee('data-rotas=\'[]\'', false);

        $this->actingAs($u)->postJson('/oee/favoritos', ['rota' => 'cardapio.index'])->assertOk()
            ->assertJson(['favorito' => true, 'rotas' => ['cardapio.index']]);
        $this->actingAs($u)->postJson('/oee/favoritos', ['rota' => 'biblioteca.index'])->assertOk()
            ->assertJson(['favorito' => true, 'rotas' => ['cardapio.index', 'biblioteca.index']]);

        $this->actingAs($u)->get('/oee/integra')->assertOk()
            ->assertSee('Meus favoritos')->assertSee('data-rotas=\'["cardapio.index","biblioteca.index"]\'', false)
            ->assertSee('aria-label="Tirar Cardápio dos favoritos"', false);

        $this->actingAs($u)->postJson('/oee/favoritos', ['rota' => 'cardapio.index'])->assertOk()
            ->assertJson(['favorito' => false, 'rotas' => ['biblioteca.index']]);
        $this->assertSame(1, DB::table('usuario_favoritos')->where('usuario_id', $u->id)->count());
    }

    public function test_seta_recolhe_o_grupo_e_a_escolha_fica_por_pessoa(): void
    {
        $ana = $this->usuario('ana', ['gestao_rh']);
        $beto = $this->usuario('beto', ['gestao_rh']);

        $this->actingAs($ana)->get('/oee/integra')->assertOk()
            ->assertSee('data-menu-favoritos-secao aria-expanded="true"', false)->assertDontSee('menu-favoritos fechado', false);

        $this->actingAs($ana)->postJson('/oee/favoritos/recolher', ['recolhido' => true])->assertOk()->assertJson(['recolhido' => true]);
        $this->actingAs($ana->fresh())->get('/oee/integra')->assertOk()
            ->assertSee('menu-favoritos fechado', false)->assertSee('data-menu-favoritos-secao aria-expanded="false"', false);
        $this->actingAs($beto)->get('/oee/integra')->assertOk()->assertDontSee('menu-favoritos fechado', false);

        $this->actingAs($ana)->postJson('/oee/favoritos/recolher', ['recolhido' => false])->assertOk()->assertJson(['recolhido' => false]);
        $this->assertFalse((bool) DB::table('usuarios')->where('id', $ana->id)->value('menu_favoritos_recolhido'));
        $this->actingAs($ana)->postJson('/oee/favoritos/recolher', [])->assertStatus(422);
    }

    public function test_recusa_rota_que_nao_e_tela_e_cada_um_ve_so_os_seus(): void
    {
        $ana = $this->usuario('ana', ['gestao_rh']);
        $beto = $this->usuario('beto', ['operador']);

        $this->actingAs($ana)->postJson('/oee/favoritos', ['rota' => 'nao.existe'])->assertStatus(422);
        $this->actingAs($ana)->postJson('/oee/favoritos', ['rota' => 'favoritos.alternar'])->assertStatus(422); // POST
        $this->actingAs($ana)->postJson('/oee/favoritos', ['rota' => 'biblioteca.livro'])->assertStatus(422); // com parâmetro

        $this->actingAs($ana)->postJson('/oee/favoritos', ['rota' => 'cardapio.index'])->assertOk();
        $this->actingAs($beto)->get('/oee/integra')->assertOk()->assertSee('data-rotas=\'[]\'', false);
    }

    /** O SQL Server não tem insertOrIgnore ("does not support inserting while ignoring errors"; erro de 16/12/2026). */
    public function test_codigo_nao_usa_insert_or_ignore(): void
    {
        $usos = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $arq) {
            if ($arq->isFile() && $arq->getExtension() === 'php' && str_contains((string) file_get_contents($arq->getPathname()), '->insertOrIgnore(')) {
                $usos[] = $arq->getPathname();
            }
        }
        $this->assertSame([], $usos);
    }
}
