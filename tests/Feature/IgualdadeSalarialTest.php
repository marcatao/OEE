<?php

namespace Tests\Feature;

use App\Http\Controllers\IgualdadeSalarialController;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Igualdade salarial (14/12/2026): o PDF do relatório dentro do portal, para todo usuário ativo; atalho no Integra. */
class IgualdadeSalarialTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis = [], bool $ativo = true): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.uniqid(), 'nome' => 'Ana', 'email' => uniqid().'@alumbra.com.br', 'ativo' => $ativo]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    public function test_todo_usuario_ativo_ve_o_relatorio_dentro_do_portal(): void
    {
        foreach ([[], ['operador']] as $perfis) {
            $this->actingAs($this->usuario($perfis))->get('/oee/igualdade-salarial')->assertOk()
                ->assertSee('Módulo Igualdade Salarial')
                ->assertSee('<iframe src="'.IgualdadeSalarialController::PDF.'#view=FitH"', false)
                ->assertSee('Abrir em tela cheia')->assertSee('Baixar PDF');
        }
    }

    public function test_menu_e_atalho_no_integra(): void
    {
        $this->actingAs($this->usuario(['operador']))->get('/oee/integra')->assertOk()
            ->assertSee(route('igualdade-salarial'))
            ->assertSee('Veja o Relatório de Transparência e Igualdade Salarial da Alumbra.');
    }

    public function test_usuario_bloqueado_nao_abre(): void
    {
        $this->actingAs($this->usuario([], false))->get('/oee/igualdade-salarial')->assertRedirect();
    }

    public function test_visitante_vai_para_o_login(): void
    {
        $this->get('/oee/igualdade-salarial')->assertRedirect();
    }
}
