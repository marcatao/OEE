<?php

namespace Tests\Feature;

use App\Models\Portaria\Motorista;
use App\Models\Portaria\VeiculoMotorista;
use App\Services\Portaria\CadastroMotoristas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Portaria: cadastro de motoristas (RG + nome) com um ou mais veículos, e o cadastro montado das notas antigas. */
class PortariaMotoristasTest extends TestCase
{
    use RefreshDatabase;

    private function cadastro(): CadastroMotoristas
    {
        return app(CadastroMotoristas::class);
    }

    private function erros(callable $acao): array
    {
        try {
            $acao();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Era para recusar.');
    }

    public function test_motorista_com_varios_veiculos_e_placas_validas(): void
    {
        $m = $this->cadastro()->salvar(null, ['rg' => '28.158.038-8', 'nome' => 'Leandro  Teles Costa'], [
            ['veiculo' => 'Strada', 'placa' => 'elg 0545'],
            ['veiculo' => 'Carreta', 'placa' => 'EFW3692/DPC9444'],
            ['veiculo' => 'Fiorino', 'placa' => 'BRA2E19'], // Mercosul
            ['veiculo' => '', 'placa' => ''],            // linha vazia do formulário
        ]);

        $this->assertSame('LEANDRO TELES COSTA', $m->nome);
        $this->assertSame('281580388', $m->rg_normalizado);
        $this->assertSame(['CARRETA', 'FIORINO', 'STRADA'], $m->veiculosAtivos->pluck('veiculo')->all());
        $this->assertSame('ELG0545', $m->veiculosAtivos->firstWhere('veiculo', 'STRADA')->placa);
    }

    public function test_recusa_cadastro_incompleto_placa_invalida_e_rg_repetido(): void
    {
        $e = $this->erros(fn () => $this->cadastro()->salvar(null, ['rg' => '', 'nome' => ''], []));
        $this->assertArrayHasKey('rg', $e);
        $this->assertArrayHasKey('nome', $e);
        $this->assertArrayHasKey('veiculos', $e);

        $e = $this->erros(fn () => $this->cadastro()->salvar(null, ['rg' => '1', 'nome' => 'A'], [
            ['veiculo' => 'Gol', 'placa' => 'AB12345'], ['veiculo' => 'Uno', 'placa' => 'ABC1234'], ['veiculo' => 'Uno 2', 'placa' => 'abc-1234'],
        ]));
        $this->assertArrayHasKey('veiculos.0.placa', $e);
        $this->assertSame('Placa repetida para este motorista.', $e['veiculos.2.placa'][0]);

        $this->cadastro()->salvar(null, ['rg' => '12.345.678-9', 'nome' => 'Fulano'], [['veiculo' => 'Gol', 'placa' => 'ABC1234']]);
        $e = $this->erros(fn () => $this->cadastro()->salvar(null, ['rg' => '123456789', 'nome' => 'Outro'], [['veiculo' => 'Gol', 'placa' => 'XYZ9876']]));
        $this->assertSame('Já existe motorista cadastrado com este RG.', $e['rg'][0]);
    }

    public function test_veiculo_tirado_e_desativado_e_volta_pela_mesma_placa(): void
    {
        $m = $this->cadastro()->salvar(null, ['rg' => '111', 'nome' => 'Beltrano'], [
            ['veiculo' => 'Strada', 'placa' => 'ELG0545'], ['veiculo' => 'Carreta', 'placa' => 'EFW3692'],
        ]);
        $strada = $m->veiculosAtivos->firstWhere('veiculo', 'STRADA');

        $m = $this->cadastro()->salvar($m, ['rg' => '111', 'nome' => 'Beltrano'], [['id' => $strada->id, 'veiculo' => 'Strada 1.4', 'placa' => 'ELG0545']]);
        $this->assertSame(['STRADA 1.4'], $m->veiculosAtivos->pluck('veiculo')->all());
        $this->assertSame(2, VeiculoMotorista::count()); // nada apagado

        $m = $this->cadastro()->salvar($m, ['rg' => '111', 'nome' => 'Beltrano'], [
            ['id' => $strada->id, 'veiculo' => 'Strada', 'placa' => 'ELG0545'], ['veiculo' => 'Carreta', 'placa' => 'efw-3692'],
        ]);
        $this->assertCount(2, $m->veiculosAtivos);
        $this->assertSame(2, VeiculoMotorista::count());
    }

    public function test_busca_por_rg_nome_ou_placa(): void
    {
        $this->cadastro()->salvar(null, ['rg' => '28.158.038-8', 'nome' => 'Leandro Teles'], [['veiculo' => 'Strada', 'placa' => 'ELG0545']]);
        $this->cadastro()->salvar(null, ['rg' => '99', 'nome' => 'Dian Silva'], [['veiculo' => 'Carreta', 'placa' => 'EFW3692']]);

        $this->assertSame(['LEANDRO TELES'], $this->cadastro()->buscar('281580')->pluck('nome')->all());
        $this->assertSame(['DIAN SILVA'], $this->cadastro()->buscar('efw-36')->pluck('nome')->all());
        $this->assertSame(['LEANDRO TELES'], $this->cadastro()->buscar('leandro')->pluck('nome')->all());
    }

    public function test_cadastro_montado_das_notas_antigas_sem_duplicar(): void
    {
        $nota = fn (int $id, ?string $rg, string $nome, string $veiculo, string $placa) => ['ID' => $id, 'RG_MOTO' => $rg,
            'NOME_MOTORISTA' => $nome, 'VEICULO' => $veiculo, 'PLACA_VEICULO' => $placa, 'STATUS' => 1];
        DB::table('PORT007')->insert([
            $nota(1, '281580388', 'LEANDRO TELES COSTA', 'STRADA', 'ELG 0545'),
            $nota(2, '28.158.038-8', 'LEANDRO  TELES COSTA', 'STRADA', 'ELG0545'),
            $nota(3, '281580388', 'LEANDRO TELES COSTA', 'CARRETA', 'EFW3692/DPC9444'),
            $nota(4, '39887619', 'DIAN FRANS', 'CARRETA', 'EFW3692/DPC9444'),
            $nota(5, null, 'SEM RG', 'GOL', 'AAA1111'),
        ]);

        $r = $this->cadastro()->doHistorico();
        $this->assertSame(['motoristas' => 2, 'veiculos' => 3, 'sem_rg' => 1], $r);
        $leandro = Motorista::where('rg_normalizado', '281580388')->first();
        $this->assertSame('LEANDRO TELES COSTA', $leandro->nome);
        $this->assertSame('historico', $leandro->origem);
        $this->assertCount(2, $leandro->veiculosAtivos);

        $this->assertSame(['motoristas' => 0, 'veiculos' => 0, 'sem_rg' => 1], $this->cadastro()->doHistorico());
    }
}
