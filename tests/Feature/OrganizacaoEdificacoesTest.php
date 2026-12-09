<?php

namespace Tests\Feature;

use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\Planta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comando estrutura:organizar-edificacoes (aprovado pelo usuário em 09/12/2026): plantas atuais → edificações da MATRIZ. */
class OrganizacaoEdificacoesTest extends TestCase
{
    use RefreshDatabase;

    public function test_previa_e_depois_grava_sem_duplicar(): void
    {
        $adm = Planta::create(['codigo' => 'ADM', 'nome' => 'Administrativo', 'unidade' => 'tecnologia']);
        $g1 = Planta::create(['codigo' => 'G01', 'nome' => 'Galpão 01']);
        $g2 = Planta::create(['codigo' => 'G02', 'nome' => 'Galpao 02']);
        $linhas = [
            'COM01' => $adm, 'Dir01' => $adm, 'Inj01' => $g1, 'tor01' => $g1, 'Mont02' => $g2,
        ];
        $maquinas = [];
        foreach ($linhas as $codigo => $planta) {
            $l = Linha::create(['planta_id' => $planta->id, 'codigo' => $codigo, 'nome' => "Linha {$codigo}"]);
            $maquinas[$codigo] = Maquina::create(['linha_id' => $l->id, 'codigo' => "M-{$codigo}", 'nome' => "Máquina {$codigo}", 'ativo' => false]);
        }

        // Prévia: mostra e não grava nada.
        $this->artisan('estrutura:organizar-edificacoes')
            ->expectsOutputToContain('Planta MATRIZ: será criada')
            ->expectsOutputToContain('edificação "Prédio administrativo" da MATRIZ')
            ->expectsOutputToContain('edificação "Galpão 02" da MATRIZ')
            ->expectsOutputToContain('Nada foi alterado')->assertSuccessful();
        $this->assertSame(0, Edificacao::withoutGlobalScopes()->count());
        $this->assertNull(Planta::withoutGlobalScopes()->where('codigo', 'MATRIZ')->first());

        // Com --confirmar: MATRIZ + 3 edificações; linhas na MATRIZ, cada uma na edificação equivalente; máquinas intactas.
        $this->artisan('estrutura:organizar-edificacoes --confirmar')->expectsOutputToContain('3 edificação(ões) criada(s), 5 linha(s)')->assertSuccessful();
        $matriz = Planta::withoutGlobalScopes()->where('codigo', 'MATRIZ')->sole();
        $this->assertSame('ambos', $matriz->unidade);
        $eds = Edificacao::withoutGlobalScopes()->where('planta_id', $matriz->id)->pluck('nome', 'codigo')->all();
        $this->assertEquals(['ADM' => 'Prédio administrativo', 'G01' => 'Galpão 01', 'G02' => 'Galpão 02'], $eds);
        $this->assertSame('tecnologia', Edificacao::withoutGlobalScopes()->where('codigo', 'ADM')->value('unidade'));
        $esperado = ['COM01' => 'ADM', 'Dir01' => 'ADM', 'Inj01' => 'G01', 'tor01' => 'G01', 'Mont02' => 'G02'];
        foreach ($esperado as $codigo => $ed) {
            $l = Linha::withoutGlobalScopes()->with('edificacao')->where('codigo', $codigo)->sole();
            $this->assertSame([(int) $matriz->id, $ed], [(int) $l->planta_id, $l->edificacao->codigo]);
            $m = $maquinas[$codigo]->fresh();
            $this->assertSame((int) $l->id, (int) $m->linha_id);
        }
        // Plantas antigas desativadas, nunca excluídas.
        $this->assertSame(4, Planta::withoutGlobalScopes()->count());
        $this->assertFalse((bool) $g2->fresh()->ativo);

        // Rodar de novo não duplica nada.
        $this->artisan('estrutura:organizar-edificacoes --confirmar')->expectsOutputToContain('Nada a reorganizar')->assertSuccessful();
        $this->assertSame([3, 4, 5], [Edificacao::withoutGlobalScopes()->count(), Planta::withoutGlobalScopes()->count(), Linha::withoutGlobalScopes()->count()]);
    }
}
