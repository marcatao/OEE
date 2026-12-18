<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Aviso "sem perfil" da tela Usuários (pedido do usuário em 18/12/2026): não conta quem recebe perfil por grupo. */
class UsuariosSemPerfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_aviso_informativo_conta_so_quem_nao_tem_perfil_proprio_nem_por_grupo(): void
    {
        $admin = Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin TI', 'email' => 'ti@empresa.com']);
        $admin->definirPerfis(['admin_tecnologia']);
        $semNada = Usuario::create(['entra_oid' => 'oid-1', 'nome' => 'Sem Nada', 'email' => 'sem@empresa.com']);
        $peloGrupo = Usuario::create(['entra_oid' => 'oid-2', 'nome' => 'Pelo Grupo', 'email' => 'grupo@empresa.com']);
        $grupoInativo = Usuario::create(['entra_oid' => 'oid-3', 'nome' => 'Grupo Inativo', 'email' => 'gi@empresa.com']);
        $proprio = Usuario::create(['entra_oid' => 'oid-4', 'nome' => 'Proprio', 'email' => 'p@empresa.com']);
        $proprio->definirPerfis(['solicitante_manutencao']);
        Usuario::create(['entra_oid' => 'oid-5', 'nome' => 'Bloqueado', 'email' => 'b@empresa.com', 'ativo' => false]);
        Grupo::create(['nome' => 'Manutenção', 'ativo' => true, 'perfis' => ['solicitante_manutencao']])->usuarios()->attach($peloGrupo->id);
        Grupo::create(['nome' => 'Antigo', 'ativo' => false, 'perfis' => ['solicitante_manutencao']])->usuarios()->attach($grupoInativo->id);
        Grupo::create(['nome' => 'Sem perfil', 'ativo' => true, 'perfis' => []])->usuarios()->attach($semNada->id);

        $this->assertEqualsCanonicalizing([$semNada->id, $grupoInativo->id],
            Usuario::semPerfil()->where('ativo', true)->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($admin->fresh())->get(route('cadastros.usuarios.index'))->assertOk()
            ->assertSee('2 usuários ativos estão sem perfil')->assertDontSee('aguardam liberação')
            ->assertSee('Sem perfil (só páginas públicas)');
        $this->get(route('cadastros.usuarios.index', ['perfil' => 'sem_acesso', 'situacao' => 'ativo']))->assertOk()
            ->assertSee('Sem Nada')->assertSee('Grupo Inativo')->assertDontSee('Pelo Grupo')->assertDontSee('p@empresa.com');
    }
}
