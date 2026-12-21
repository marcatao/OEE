<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Centro de custo MANUAL do usuário (pedido do usuário em 21/12/2026): preenchido em Segurança › Usuários › "Dados para
 * documentos", vale no lugar do centro de custo do Entra ID em todo o portal; vazio = o do Entra ID. Também: bloco
 * Protheus recolhido e "Manutenção (produção)" na 2ª linha dos perfis.
 */
class CentroCustoManualTest extends TestCase
{
    use RefreshDatabase;

    public function test_cc_manual_vale_no_lugar_do_entra_id_e_vazio_volta_ao_entra(): void
    {
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1201', 'ctt_desc01' => 'ENGENHARIA']);
        CentroCusto::create(['ctt_custo' => '1105', 'ctt_desc01' => 'P&D']);
        $ti = Usuario::create(['entra_oid' => 'oid-ti', 'nome' => 'TI', 'email' => 'ti@empresa.com']);
        $ti->definirPerfis(['admin_tecnologia']);
        $ana = Usuario::create(['entra_oid' => 'oid-ana', 'nome' => 'Ana', 'email' => 'ana@empresa.com', 'local_escritorio' => '1201']);
        $this->assertSame('1201', AcessoOs::centroCustoDo($ana));

        $tela = $this->actingAs($ti->fresh())->get("/oee/cadastros/logins/usuarios/{$ana->id}/editar")->assertOk()
            ->assertSee('Centro de custo (manual)')->assertSee('(do Entra ID)')
            ->assertSee('<details class="selecao" id="protheus"', false) // Protheus recolhido
            ->assertSee('perfis-area-linha2', false);
        $this->assertStringNotContainsString('<details class="selecao" id="protheus" open', $tela->getContent());

        // Código que não existe: recusado.
        $this->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 1, 'cc_manual' => '9999'])->assertSessionHasErrors('cc_manual');
        $this->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 1, 'cc_manual' => '1105'])->assertRedirect()->assertSessionHasNoErrors();
        $ana->refresh();
        $this->assertSame(['1105', (int) $ti->id], [$ana->centro_custo_manual, (int) $ana->centro_custo_manual_por_id]);
        $this->assertNotNull($ana->centro_custo_manual_em);
        $this->assertSame('1105', AcessoOs::centroCustoDo($ana));
        $this->assertSame('1105 — P&D', $ana->centroCustoTexto());
        $this->get("/oee/cadastros/logins/usuarios/{$ana->id}/editar")->assertOk()->assertSee('1105 — P&amp;D', false)->assertSee('manual')
            ->assertSee('Entra ID: 1201 (não vale)');
        // O login (Entra ID) não apaga o manual: só o cadastro muda.
        $ana->forceFill(['local_escritorio' => '1201 - Engenharia'])->save();
        $this->assertSame('1105', AcessoOs::centroCustoDo($ana->fresh()));

        // Vazio = volta a valer o do Entra ID.
        $this->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 1, 'cc_manual' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($ana->fresh()->centro_custo_manual);
        $this->assertSame('1201', AcessoOs::centroCustoDo($ana->fresh()));
    }
}
