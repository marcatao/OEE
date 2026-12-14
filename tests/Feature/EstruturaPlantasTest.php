<?php

namespace Tests\Feature;

use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Plantas e linhas (14/12/2026): árvore recolhível com "Editar" em janela e o comando que apaga os dados de teste. */
class EstruturaPlantasTest extends TestCase
{
    use RefreshDatabase;

    private function montar(): array
    {
        $planta = Planta::create(['codigo' => 'MAT', 'nome' => 'Matriz', 'unidade' => 'manutencao', 'ativo' => true]);
        $ed = Edificacao::create(['planta_id' => $planta->id, 'codigo' => 'G1', 'nome' => 'Galpão 1', 'unidade' => 'manutencao', 'ativo' => true]);
        $linha = Linha::create(['planta_id' => $planta->id, 'edificacao_id' => $ed->id, 'codigo' => 'L1', 'nome' => 'Linha 1', 'unidade' => 'manutencao', 'ativo' => true]);
        $maquina = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => false]);

        return [$planta, $ed, $linha, $maquina];
    }

    public function test_arvore_com_editar_em_janela(): void
    {
        [$planta, $ed, $linha] = $this->montar();
        $admin = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Adm', 'email' => 'adm@empresa.com', 'perfil' => 'admin']);
        $this->actingAs($admin)->get('/oee/admin/plantas-e-linhas')->assertOk()
            ->assertSee('class="arvore-no arvore-planta"', false)->assertSee('data-abrir-dialogo="editar-planta-'.$planta->id.'"', false)
            ->assertSee('id="editar-edificacao-'.$ed->id.'"', false)->assertSee('id="editar-linha-'.$linha->id.'"', false)
            ->assertSeeInOrder(['Matriz', 'Galpão 1', 'Linha 1']);
        // A janela salva pelos mesmos endereços de antes.
        $this->put("/oee/admin/linhas/{$linha->id}", ['nome' => 'Linha Um', 'ativo' => '1', 'unidade' => 'manutencao', 'edificacao_id' => ''])
            ->assertRedirect();
        $this->assertSame(['Linha Um', null], [$linha->fresh()->nome, $linha->fresh()->edificacao_id]);
    }

    public function test_limpar_so_lista_sem_confirmar_e_apaga_soltando_maquinas(): void
    {
        [, , , $maquina] = $this->montar();
        $this->artisan('estrutura:limpar')->expectsOutputToContain('Plantas que serão APAGADAS: 1')
            ->expectsOutputToContain('Máquinas vinculadas (NÃO são apagadas; ficam SEM linha): 1')
            ->expectsOutputToContain('Nada foi apagado')->assertExitCode(0);
        $this->assertSame([1, 1, 1], [Planta::withoutGlobalScopes()->count(), Edificacao::withoutGlobalScopes()->count(), Linha::withoutGlobalScopes()->count()]);

        $this->artisan('estrutura:limpar --confirmar')->expectsConfirmation('Apagar DEFINITIVAMENTE todas as plantas, edificações e linhas listadas? Não dá para desfazer.', 'no')
            ->assertExitCode(1);
        $this->assertSame(1, Planta::withoutGlobalScopes()->count());

        $this->artisan('estrutura:limpar --confirmar')->expectsConfirmation('Apagar DEFINITIVAMENTE todas as plantas, edificações e linhas listadas? Não dá para desfazer.', 'yes')
            ->assertExitCode(0);
        $this->assertSame([0, 0, 0], [DB::table('plantas')->count(), DB::table('edificacoes')->count(), DB::table('linhas')->count()]);
        $this->assertNull($maquina->fresh()->linha_id); // a máquina continua, sem linha
    }
}
