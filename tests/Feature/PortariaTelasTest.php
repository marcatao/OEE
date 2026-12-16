<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Portaria\EmpresaVisitante;
use App\Models\Portaria\FornecedorPortaria;
use App\Models\Portaria\Motorista;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Models\Portaria\SaidaFrota;
use App\Models\Portaria\VeiculoFrota;
use App\Models\Portaria\VeiculoGestor;
use App\Models\Portaria\Visita;
use App\Models\Portaria\Visitante;
use App\Models\Usuario;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Portaria: telas de Visitas, Frotas, Gestores e Notas fiscais, relatórios, regras de acesso e menu. */
class PortariaTelasTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $porteiro;

    private Usuario $funcionario;

    private Usuario $outroFuncionario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->porteiro = $this->usuario('Raimundo', ['portaria']);
        $this->funcionario = $this->usuario('Jair Nunes da Cruz', []);
        $this->outroFuncionario = $this->usuario('Eder Laitano', []);
    }

    private function usuario(string $nome, array $perfis): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.md5($nome), 'nome' => $nome, 'email' => md5($nome).'@alumbra.com.br']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** Chave de NF-e de teste com o dígito verificador certo. */
    private function chave(string $cnpj, int $numero): string
    {
        $base = '35'.'2611'.$cnpj.'55'.'001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1'.'12345678';
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += (int) $base[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $dv = 11 - ($soma % 11);

        return $base.($dv >= 10 ? 0 : $dv);
    }

    public function test_visita_cadastro_entrada_unica_e_saida(): void
    {
        $this->actingAs($this->porteiro);
        $this->post(route('portaria.visitas.empresas'), ['empresa_nome' => 'acme  transportes'])->assertRedirect();
        $empresa = EmpresaVisitante::where('NOME', 'ACME TRANSPORTES')->firstOrFail();
        $this->post(route('portaria.visitas.empresas'), ['empresa_nome' => 'Acme Transportes'])->assertSessionHasErrors('empresa_nome');

        $this->post(route('portaria.visitas.visitantes'), ['nome' => 'José da Silva', 'rg' => '12.345.678-9', 'empresa_id' => $empresa->ID])->assertRedirect();
        $visitante = Visitante::where('NOME', 'JOSÉ DA SILVA')->firstOrFail();
        // Mesmo documento com outra pontuação: recusado.
        $this->post(route('portaria.visitas.visitantes'), ['nome' => 'Outro', 'rg' => '123456789', 'empresa_id' => $empresa->ID])->assertSessionHasErrors('rg');
        // Sem empresa: recusado.
        $this->post(route('portaria.visitas.visitantes'), ['nome' => 'Sem Empresa', 'rg' => '999'])->assertSessionHasErrors('empresa_id');

        $this->get(route('portaria.visitas', ['busca' => '12345']))->assertOk()->assertSee('JOSÉ DA SILVA');
        $this->post(route('portaria.visitas.entrada'), ['visitante_id' => $visitante->ID, 'responsavel_id' => $this->funcionario->id, 'motivo' => 'Reunião'])->assertRedirect();
        $this->post(route('portaria.visitas.entrada'), ['visitante_id' => $visitante->ID, 'responsavel_id' => $this->funcionario->id, 'motivo' => 'Reunião'])
            ->assertSessionHasErrors('visitante');
        $this->post(route('portaria.visitas.entrada'), ['visitante_id' => $visitante->ID, 'responsavel_id' => $this->funcionario->id, 'motivo' => 'Festa'])
            ->assertSessionHasErrors('motivo');

        $visita = Visita::firstOrFail();
        $this->assertSame(0, (int) $visita->STATUS);
        $this->assertSame((int) $empresa->ID, (int) $visita->ID_EMPRESA);
        $this->assertSame($this->funcionario->id, (int) $visita->ID_RESPONSAVEL);
        $this->get(route('portaria.visitas'))->assertOk()->assertSee('Na empresa agora')->assertSee('Jair Nunes da Cruz');
        $this->get(route('portaria.visitas', ['parcial' => 1]))->assertOk()->assertSee('JOSÉ DA SILVA')->assertDontSee('Buscar visitante');

        $this->post(route('portaria.visitas.saida', $visita->ID))->assertRedirect();
        $visita->refresh();
        $this->assertSame(1, (int) $visita->STATUS);
        $this->assertNotNull($visita->DT_OUT);
        $this->post(route('portaria.visitas.saida', $visita->ID))->assertSessionHasErrors('visita');
        $this->assertSame(['cadastro', 'cadastro', 'entrada', 'saida'], DB::table('portaria_eventos')->orderBy('id')->pluck('acao')->all());
    }

    public function test_frota_uma_saida_aberta_por_veiculo_e_por_motorista(): void
    {
        $admin = $this->usuario('Admin TI', ['admin_tecnologia', 'portaria']);
        $this->actingAs($this->porteiro)->post(route('portaria.frotas.veiculos'), ['nome' => 'Strada', 'placa' => 'ABC1234'])->assertForbidden();
        $this->actingAs($admin)->post(route('portaria.frotas.veiculos'), ['nome' => 'Strada', 'placa' => 'abc-1234'])->assertRedirect();
        $this->post(route('portaria.frotas.veiculos'), ['nome' => 'Outra', 'placa' => 'ABC1234'])->assertSessionHasErrors('placa');
        $this->post(route('portaria.frotas.veiculos'), ['nome' => 'Fiorino', 'placa' => 'BRA2E19'])->assertRedirect();
        [$strada, $fiorino] = [VeiculoFrota::where('NOME', 'STRADA')->first(), VeiculoFrota::where('NOME', 'FIORINO')->first()];

        $this->actingAs($this->porteiro)->get(route('portaria.frotas'))->assertOk()
            ->assertSee('Veículos da frota na empresa')->assertSee('Veículos da frota em serviço')->assertDontSee('Cadastrar veículo na frota');
        $this->post(route('portaria.frotas.saida', $strada->ID), ['motorista_id' => $this->funcionario->id])->assertRedirect();
        $this->assertSame(1, (int) $strada->fresh()->STATUS);
        // O mesmo veículo não sai de novo; o mesmo motorista não sai com outro veículo.
        $this->post(route('portaria.frotas.saida', $strada->ID), ['motorista_id' => $this->outroFuncionario->id])->assertSessionHasErrors('veiculo');
        $this->post(route('portaria.frotas.saida', $fiorino->ID), ['motorista_id' => $this->funcionario->id])->assertSessionHasErrors('motorista_id');
        $this->get(route('portaria.frotas'))->assertSee('Com <strong>Jair Nunes da Cruz</strong>', false);

        $this->post(route('portaria.frotas.retorno', $strada->ID))->assertRedirect();
        $this->assertSame(0, (int) $strada->fresh()->STATUS);
        $saida = SaidaFrota::firstOrFail();
        $this->assertSame(1, (int) $saida->STATUS);
        $this->assertNotNull($saida->DT_IN);
        // Depois do retorno, pode sair de novo no mesmo dia.
        $this->post(route('portaria.frotas.saida', $fiorino->ID), ['motorista_id' => $this->funcionario->id])->assertRedirect();
        $this->assertSame(2, SaidaFrota::count());
    }

    public function test_gestor_entra_e_sai_so_escolhendo_sem_digitar(): void
    {
        $this->actingAs($this->porteiro);
        $gestor = $this->funcionario->id;
        $entrada = ['gestor_id' => $gestor, 'acao' => 'entrada'];
        $saida = ['gestor_id' => $gestor, 'acao' => 'saida'];

        // A pé: grava como no sistema antigo ("ACESSO S/" + "VEÍCULO").
        $this->post(route('portaria.gestores.registrar'), $entrada)->assertSessionHasErrors('modo');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $gestor, 'modo' => 'sem_veiculo'])->assertSessionHasErrors('gestor_id'); // sem a ação
        $this->post(route('portaria.gestores.registrar'), $entrada + ['modo' => 'sem_veiculo'])->assertRedirect();
        $m = MovimentoGestor::firstOrFail();
        $this->assertSame([0, 'ACESSO S/', 'VEÍCULO'], [(int) $m->STATUS, $m->VEICULO_IN, $m->PLACA_IN]);
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertOk()
            ->assertSee('Na empresa')->assertSee('Registrar saída')->assertSee('Sem veículo (a pé)')->assertSee('name="acao" value="saida"', false);

        $this->travel(2)->minutes();
        // Já está na empresa: uma segunda entrada (tela desatualizada) é recusada e não vira saída.
        $this->post(route('portaria.gestores.registrar'), $entrada + ['modo' => 'sem_veiculo'])->assertSessionHasErrors('gestor_id');
        $this->assertSame([1, 0], [MovimentoGestor::count(), (int) $m->fresh()->STATUS]);
        // Sai de carona com outro funcionário (escolhido na lista; não pode ser ele mesmo).
        $this->post(route('portaria.gestores.registrar'), $saida + ['modo' => 'carona', 'carona_id' => $gestor])->assertSessionHasErrors('carona_id');
        $this->post(route('portaria.gestores.registrar'), $saida + ['modo' => 'carona', 'carona_id' => $this->outroFuncionario->id])->assertRedirect();
        $m->refresh();
        $this->assertSame([1, 'CARONA C/', 'EDER LAITANO'], [(int) $m->STATUS, $m->VEICULO_OUT, $m->PLACA_OUT]);
        $this->assertSame('Carona com EDER LAITANO', OperacaoPortaria::transporteGestor($m->VEICULO_OUT, $m->PLACA_OUT));
        // Já saiu: uma segunda saída é recusada e não vira entrada.
        $this->post(route('portaria.gestores.registrar'), $saida + ['modo' => 'sem_veiculo'])->assertSessionHasErrors('gestor_id');
        $this->assertSame(1, MovimentoGestor::count());
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertSee('name="acao" value="entrada"', false);

        $this->travel(2)->minutes();
        // Veículo próprio: só os cadastrados; o cadastro confere a placa e não repete.
        $this->post(route('portaria.gestores.registrar'), $entrada + ['modo' => 'veiculo'])->assertSessionHasErrors('veiculo_gestor_id');
        $this->post(route('portaria.gestores.veiculos'), ['gestor_id' => $gestor, 'novo_veiculo' => 'Corolla prata', 'nova_placa' => 'placa ruim'])->assertSessionHasErrors('nova_placa');
        $this->post(route('portaria.gestores.veiculos'), ['gestor_id' => $gestor, 'novo_veiculo' => 'Corolla prata', 'nova_placa' => 'xyz9a87'])->assertRedirect();
        $this->post(route('portaria.gestores.veiculos'), ['gestor_id' => $gestor, 'novo_veiculo' => 'Outro', 'nova_placa' => 'XYZ-9A87'])->assertSessionHasErrors('nova_placa');
        $corolla = VeiculoGestor::firstOrFail();
        // Clique duplo em "Registrar entrada": o segundo é recusado (já está na empresa), nunca vira saída.
        $outro = ['gestor_id' => $this->outroFuncionario->id, 'acao' => 'entrada', 'modo' => 'sem_veiculo'];
        $this->post(route('portaria.gestores.registrar'), $outro)->assertRedirect();
        $this->post(route('portaria.gestores.registrar'), $outro)->assertSessionHasErrors('gestor_id');
        $this->assertSame(0, (int) MovimentoGestor::where('ID_FUNC', $this->outroFuncionario->id)->value('STATUS'));
        $this->post(route('portaria.gestores.registrar'), $entrada + ['modo' => 'veiculo', 'veiculo_gestor_id' => $corolla->id])->assertRedirect();
        $novo = MovimentoGestor::orderByDesc('ID')->first();
        $this->assertSame(['COROLLA PRATA', 'XYZ9A87'], [$novo->VEICULO_IN, $novo->PLACA_IN]);
        // Na saída, o mesmo veículo já vem marcado.
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertSee('value="'.$corolla->id.'" required data-rotulo="Veículo do gestor" checked', false);
    }

    public function test_gestor_entrada_sem_saida_antes_do_corte_e_ignorada_e_depois_exige_a_saida(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 12:00', 'UTC'));
        $antes = $this->outroFuncionario->id;
        $depois = $this->funcionario->id;
        // Histórico: entrada de antes da data de corte (14/12/2026, local) sem saída, com placa válida — ignorada.
        $historico = MovimentoGestor::create(['ID_FUNC' => $antes, 'VEICULO_IN' => 'HILUX', 'PLACA_IN' => 'ABC-1234',
            'DT_IN' => OperacaoPortaria::corteGestores()->subMinute(), 'STATUS' => 0]);
        // Depois do corte, há mais de 24 h, sem saída — conta: a saída tem de ser registrada antes.
        $esquecido = MovimentoGestor::create(['ID_FUNC' => $depois, 'VEICULO_IN' => 'ACESSO S/', 'PLACA_IN' => 'VEÍCULO',
            'DT_IN' => OperacaoPortaria::corteGestores()->addDays(2), 'STATUS' => 0]);

        $this->actingAs($this->porteiro)->get(route('portaria.gestores', ['gestor' => $antes]))->assertOk()
            ->assertSee('Fora da empresa')->assertSee('Registrar entrada')->assertSee('usado antes')->assertDontSee('Na empresa</span> desde', false);
        $this->get(route('portaria.gestores'))->assertDontSee('HILUX'); // fluxo sem o registro de antes do corte
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $antes, 'acao' => 'saida', 'modo' => 'sem_veiculo'])->assertSessionHasErrors('gestor_id');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $antes, 'acao' => 'entrada', 'modo' => 'veiculo', 'veiculo_gestor_id' => 'h:ZZZ9999'])
            ->assertSessionHasErrors('veiculo_gestor_id');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $antes, 'acao' => 'entrada', 'modo' => 'veiculo', 'veiculo_gestor_id' => 'h:ABC1234'])->assertRedirect();
        $this->assertSame(0, (int) $historico->fresh()->STATUS); // o antigo não foi tratado como saída
        $this->assertSame('historico', VeiculoGestor::where('usuario_id', $antes)->value('origem'));

        $this->get(route('portaria.gestores', ['gestor' => $depois]))->assertOk()
            ->assertSee('Na empresa</span> desde', false)->assertSee('Registrar saída')->assertSee('A saída desta entrada nunca foi registrada');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $depois, 'acao' => 'entrada', 'modo' => 'sem_veiculo'])->assertSessionHasErrors('gestor_id');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $depois, 'acao' => 'saida', 'modo' => 'sem_veiculo'])->assertRedirect();
        $this->assertSame(1, (int) $esquecido->fresh()->STATUS);
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $depois, 'acao' => 'entrada', 'modo' => 'sem_veiculo'])->assertRedirect();
        $this->assertSame(4, MovimentoGestor::count());
    }

    public function test_visitas_busca_ao_digitar_e_na_empresa_pela_ordem_de_chegada(): void
    {
        $this->actingAs($this->porteiro);
        $this->post(route('portaria.visitas.empresas'), ['empresa_nome' => 'Coca Cola'])->assertRedirect();
        $empresa = EmpresaVisitante::where('NOME', 'COCA COLA')->firstOrFail();
        $this->post(route('portaria.visitas.visitantes'), ['nome' => 'Ana Lucas', 'rg' => '11.111.111-1', 'empresa_id' => $empresa->ID])->assertRedirect();
        $ana = Visitante::where('NOME', 'ANA LUCAS')->firstOrFail();
        $this->post(route('portaria.visitas.visitantes'), ['nome' => 'Bia Lucas', 'rg' => '22.222.222-2', 'empresa_id' => $empresa->ID])->assertRedirect();
        $bia = Visitante::where('NOME', 'BIA LUCAS')->firstOrFail();

        // Tela: campo de busca sem botões "Buscar" e "Escolher"; a lista vem ao digitar e cada linha é o link.
        $this->get(route('portaria.visitas'))->assertOk()->assertSee('data-busca-digitar', false)
            ->assertDontSee('>Buscar</button>', false)->assertDontSee('Escolher');
        $this->get(route('portaria.visitas.visitantes.buscar', ['busca' => 'l']))->assertOk()->assertSee('pelo menos 2');
        $this->get(route('portaria.visitas.visitantes.buscar', ['busca' => 'coca']))->assertOk()
            ->assertSee('ANA LUCAS')->assertSee('BIA LUCAS')->assertSee('data-busca-item', false)
            ->assertSee(route('portaria.visitas', ['visitante' => $ana->ID]), false)->assertDontSee('Escolher');
        $this->get(route('portaria.visitas.visitantes.buscar', ['busca' => '222222']))->assertOk()->assertSee('BIA LUCAS')->assertDontSee('ANA LUCAS');
        // Escolhido: topo compacto com "Trocar visitante" e o formulário da entrada.
        $this->get(route('portaria.visitas', ['visitante' => $ana->ID]))->assertOk()->assertSee('Trocar visitante')->assertSee('Registrar entrada');

        $this->post(route('portaria.visitas.entrada'), ['visitante_id' => $ana->ID, 'responsavel_id' => $this->funcionario->id, 'motivo' => 'Reunião'])->assertRedirect();
        $this->travel(5)->minutes();
        $this->post(route('portaria.visitas.entrada'), ['visitante_id' => $bia->ID, 'responsavel_id' => $this->funcionario->id, 'motivo' => 'Reunião'])->assertRedirect();
        // Quem está na empresa aparece marcado na busca.
        $this->get(route('portaria.visitas.visitantes.buscar', ['busca' => 'ana']))->assertSee('Na empresa desde');

        // Padrão: quem entrou por último primeiro; "antigos" = ordem de chegada.
        $this->get(route('portaria.visitas', ['parcial' => 1]))->assertSeeInOrder(['BIA LUCAS', 'ANA LUCAS']);
        $this->get(route('portaria.visitas', ['parcial' => 1, 'ordem' => 'antigos']))->assertSeeInOrder(['ANA LUCAS', 'BIA LUCAS']);
        $this->get(route('portaria.visitas', ['parcial' => 1, 'ordem' => 'qualquer']))->assertSeeInOrder(['BIA LUCAS', 'ANA LUCAS']);
        $this->get(route('portaria.visitas', ['ordem' => 'antigos']))->assertOk()->assertSee('Ordenar')
            ->assertSee(route('portaria.visitas', ['parcial' => 1, 'ordem' => 'antigos']));
        // A saída volta para a lista na mesma ordem.
        $visita = Visita::where('ID_VISITANTE', $ana->ID)->first();
        $this->post(route('portaria.visitas.saida', $visita->ID), ['ordem' => 'antigos'])->assertRedirect(route('portaria.visitas', ['ordem' => 'antigos']));
    }

    public function test_notas_so_pela_chave_fornecedor_pelo_cnpj_visita_do_motorista_e_exclusao_so_do_admin_de_ti(): void
    {
        $this->actingAs($this->porteiro);
        $this->post(route('portaria.notas.motoristas'), ['rg' => '28.158.038-8', 'nome' => 'Leandro Teles', 'veiculo' => 'Strada', 'placa' => 'ELG0545'])->assertRedirect();
        $motorista = Motorista::firstOrFail();
        $this->post(route('portaria.notas.motoristas.veiculos', $motorista->id), ['veiculo' => 'Carreta', 'placa' => 'EFW3692/DPC9444'])->assertRedirect()->assertSessionHasInput('veiculo_id');
        $veiculo = $motorista->veiculosAtivos()->where('veiculo', 'CARRETA')->firstOrFail();
        $this->assertSame((int) $veiculo->id, (int) session()->getOldInput('veiculo_id'), 'Volta com o veículo novo já escolhido.');

        // Fornecedor já usado numa nota antiga: o nome vem pelo CNPJ.
        NotaFiscalPortaria::create(['NR_NF' => 1, 'FORNECEDOR' => 'FIDELITY', 'CNPJ' => '11.222.333/0001-81', 'RG_MOTO' => 'X',
            'DATA_IN' => now()->subYear(), 'DATA_OUT' => now()->subYear(), 'STATUS' => 1]);
        $novo = $this->chave('12345678000195', 4321);
        $antigo = $this->chave('11222333000181', 777);

        $this->getJson(route('portaria.notas.chave', ['chave' => $novo]))->assertOk()
            ->assertJson(['valida' => true, 'numero' => 4321, 'cnpj' => '12345678000195', 'fornecedor' => null, 'registrada' => false]);
        $this->getJson(route('portaria.notas.chave', ['chave' => $antigo]))->assertJson(['fornecedor' => 'FIDELITY']);
        $this->getJson(route('portaria.notas.chave', ['chave' => substr($novo, 0, 43).'0']))->assertJson(['valida' => false]);

        $base = ['motorista_id' => $motorista->id, 'veiculo_id' => $veiculo->id, 'responsavel_id' => $this->funcionario->id];
        $this->get(route('portaria.notas', ['motorista' => $motorista->id]))->assertOk()->assertSee('Responsável pela visita')->assertSee('data-url-chave', false)
            ->assertDontSee('Material devolvido')->assertSee('Trocar motorista')->assertSee('form="incluir-veiculo"', false)->assertSee('id="incluir-veiculo"', false);
        $this->get(route('portaria.notas.motoristas.buscar', ['busca' => '28158']))->assertOk()->assertSee('data-motorista', false)->assertDontSee('Na empresa desde');
        // Chave obrigatória e válida; fornecedor novo exige o nome; responsável pela visita obrigatório.
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => substr($novo, 0, 43).'0']]])->assertSessionHasErrors('notas.0.chave');
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['fornecedor' => 'Sem chave']]])->assertSessionHasErrors('notas.0.chave');
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => 'dsfdsf']]])->assertSessionHasErrors(['notas.0.chave' => 'A chave da NF-e tem só números (44 dígitos).']);
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => $novo]]])->assertSessionHasErrors('notas.0.fornecedor');
        $this->post(route('portaria.notas.entrada'), ['responsavel_id' => null] + $base + ['notas' => [['chave' => $novo, 'fornecedor' => 'Yantai Red']]])
            ->assertSessionHasErrors('responsavel_id');
        $this->assertSame(1, NotaFiscalPortaria::count());

        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [
            ['chave' => trim(chunk_split($novo, 4, ' ')), 'fornecedor' => 'Yantai Red'], // com os espaços do DANFE
            ['chave' => $antigo, 'fornecedor' => 'Nome digitado não vale'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $notas = NotaFiscalPortaria::where('RG_MOTO', '28.158.038-8')->orderBy('ID')->get();
        $this->assertCount(2, $notas);
        $this->assertSame(4321, (int) $notas[0]->NR_NF);
        $this->assertSame('12345678000195', $notas[0]->CNPJ);
        $this->assertSame($novo, $notas[0]->CHAVE_NFE); // gravada sem espaços
        $this->assertSame('YANTAI RED', $notas[0]->FORNECEDOR);
        $this->assertSame('FIDELITY', $notas[1]->FORNECEDOR);
        $this->assertSame('JAIR NUNES DA CRUZ', mb_strtoupper($notas[0]->RESPONSAVEL));
        $this->assertSame('CARRETA', $notas[0]->VEICULO);
        $this->assertSame('EFW3692/DPC9444', $notas[0]->PLACA_VEICULO);
        $this->assertSame('N', trim($notas[1]->MATERIAL_DEVOLVIDO));
        $this->assertSame($notas[0]->DATA_IN, $notas[1]->DATA_IN);
        // Os dois fornecedores ficam cadastrados: a próxima leitura já traz o nome.
        $this->assertSame(2, DB::table('portaria_fornecedores')->count());
        $this->getJson(route('portaria.notas.chave', ['chave' => $novo]))->assertJson(['fornecedor' => 'YANTAI RED', 'registrada' => true]);

        // O motorista entrou como visita (motivo Entrega, empresa = fornecedor da 1ª nota, responsável escolhido).
        $visita = Visita::where('STATUS', 0)->firstOrFail();
        $this->assertSame('LEANDRO TELES', mb_strtoupper(Visitante::find($visita->ID_VISITANTE)->NOME));
        $this->assertSame('YANTAI RED', EmpresaVisitante::find($visita->ID_EMPRESA)->NOME);
        $this->assertSame((int) $this->funcionario->id, (int) $visita->ID_RESPONSAVEL);
        $this->assertSame('Entrega', $visita->MOTIVO);

        // A mesma chave não entra de novo; o motorista não entra de novo antes da saída.
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => $novo]]])->assertSessionHasErrors('notas.0.chave');
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => $this->chave('12345678000195', 999)]]])->assertSessionHasErrors('motorista_id');
        $this->get(route('portaria.notas'))->assertOk()->assertSee('Fluxo do dia')->assertSee('Registrar saída')->assertSee('LEANDRO TELES')
            ->assertDontSee('Motoristas na empresa');
        $this->get(route('portaria.notas', ['busca' => 'Leandro']))->assertOk()->assertSee('LEANDRO TELES')->assertDontSee('<th>Veículos</th>', false)->assertDontSee('>Buscar</button>', false);
        // Busca ao digitar: lista sem botão "Escolher"; quem ainda está na empresa aparece, mas não pode ser escolhido.
        $this->get(route('portaria.notas.motoristas.buscar', ['busca' => 'le']))->assertOk()->assertSee('LEANDRO TELES')
            ->assertSee('Na empresa desde')->assertDontSee('data-motorista', false)->assertDontSee('Escolher');
        $this->get(route('portaria.notas.motoristas.buscar', ['busca' => 'x']))->assertOk()->assertSee('pelo menos 2');
        $this->get(route('portaria.notas.motoristas.buscar', ['busca' => 'ninguem assim']))->assertOk()->assertSee('Nenhum motorista encontrado');
        $this->get(route('portaria.notas', ['motorista' => $motorista->id]))->assertOk()->assertSee('ainda está na empresa')
            ->assertDontSee('name="motorista_id"', false)->assertSee('Trocar motorista');

        // Saída pela visita (como qualquer visita) fecha as notas da entrada.
        $this->post(route('portaria.visitas.saida', $visita->ID))->assertRedirect();
        $this->assertSame([1, 1], $notas->map(fn ($n) => (int) $n->fresh()->STATUS)->all());

        // Nova entrada; agora a saída pelo fluxo do dia fecha também a visita.
        $this->post(route('portaria.notas.entrada'), $base + ['notas' => [['chave' => $this->chave('12345678000195', 999)]]])->assertSessionHasNoErrors();
        $terceira = NotaFiscalPortaria::where('NR_NF', 999)->firstOrFail();
        $this->post(route('portaria.notas.saida', $terceira->ID))->assertRedirect();
        $this->assertSame(0, Visita::where('STATUS', 0)->count());
        $this->assertSame(1, (int) $terceira->fresh()->STATUS);

        $this->post(route('portaria.notas.excluir', $notas[1]->ID), ['motivo' => 'teste'])->assertForbidden();
        $admin = $this->usuario('Admin TI', ['admin_tecnologia', 'portaria']);
        $this->actingAs($admin)->post(route('portaria.notas.excluir', $notas[1]->ID), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('portaria.notas.excluir', $notas[1]->ID), ['motivo' => 'Nota lançada em dobro'])->assertRedirect();
        $this->assertSame(9, (int) $notas[1]->fresh()->STATUS);
        $this->assertSame(4, NotaFiscalPortaria::count()); // nada apagado
    }

    public function test_fluxo_do_dia_so_de_hoje_agrupado_e_com_carregar_mais(): void
    {
        $this->actingAs($this->porteiro);
        $agora = now();
        for ($i = 1; $i <= 25; $i++) {
            foreach ([1, 2] as $nf) {
                NotaFiscalPortaria::create(['NR_NF' => $i * 10 + $nf, 'FORNECEDOR' => 'F', 'RG_MOTO' => 'RG'.$i, 'NOME_MOTORISTA' => 'MOTORISTA '.$i,
                    'VEICULO' => 'STRADA', 'PLACA_VEICULO' => 'ABC1234', 'DATA_IN' => $agora, 'STATUS' => 0]);
            }
        }
        NotaFiscalPortaria::create(['NR_NF' => 5, 'FORNECEDOR' => 'F', 'RG_MOTO' => 'ONTEM', 'NOME_MOTORISTA' => 'MOTORISTA DE ONTEM',
            'DATA_IN' => now()->subDays(2), 'STATUS' => 0]);

        $tela = $this->get(route('portaria.notas'))->assertOk()->assertSee('Cadastrar novo motorista')->assertSee('Fluxo do dia')
            ->assertSee('2 notas')->assertSee('Carregar mais')->assertDontSee('MOTORISTA DE ONTEM');
        $this->assertSame(20, substr_count($tela->getContent(), 'Registrar saída</button>'));

        $tudo = $this->get(route('portaria.notas', ['parcial' => 1, 'limite' => 40]))->assertOk()->assertDontSee('Carregar mais');
        $this->assertSame(25, substr_count($tudo->getContent(), 'Registrar saída</button>'));
        $this->assertStringContainsString('<strong>50</strong> notas', $tudo->getContent());
    }

    public function test_relatorios_por_permissao_com_csv_e_menu(): void
    {
        $visitante = Visitante::create(['NOME' => 'MARIA', 'RG' => '1', 'ID_EMPRESA' => null]);
        Visita::create(['ID_VISITANTE' => $visitante->ID, 'ID_EMPRESA' => null, 'ID_RESPONSAVEL' => $this->funcionario->id,
            'DT_IN' => now()->subHour(), 'DT_OUT' => now(), 'STATUS' => 1, 'MOTIVO' => 'Reunião']);

        // O perfil Portaria não vê relatório.
        $this->actingAs($this->porteiro)->get(route('portaria.relatorios.visitas'))->assertForbidden();
        $this->get(route('integra.index'))->assertSee('Visitas')->assertSee('Notas fiscais')->assertDontSee('Visitas - Relatório');

        $rh = $this->usuario('RH', ['portaria']);
        $rh->definirPermissoesDiretas(['portaria_visitas_relatorio']);
        $this->actingAs($rh->fresh())->get(route('portaria.relatorios.visitas'))->assertOk()
            ->assertSee('MARIA')->assertSee('Jair Nunes da Cruz')->assertSee('1 h 00 min');
        $this->get(route('integra.index'))->assertSee('Visitas - Relatório');
        $csv = $this->get(route('portaria.relatorios.visitas', ['csv' => 1]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Entrada;Saída;Permanência;Visitante', $csv);
        $this->assertStringContainsString('MARIA', $csv);
        $this->get(route('portaria.relatorios.frotas'))->assertForbidden();

        // Sem nenhuma permissão da Portaria: nem menu nem telas.
        $operador = $this->usuario('Operador', ['operador']);
        $this->actingAs($operador)->get(route('portaria.visitas'))->assertForbidden();
        $this->get(route('integra.index'))->assertDontSee('data-bloco="portaria"', false);
    }

    public function test_frota_corrige_nome_e_placa_mercosul_e_desativa_so_pelos_administradores(): void
    {
        $admin = $this->usuario('Admin TI', ['admin_tecnologia', 'portaria']);
        $this->actingAs($admin);
        foreach ([['Caravan', 'DFP-3333'], ['Transit', 'FIC-1197'], ['Transit', 'FBZ-5352'], ['Strada', 'ABC1234']] as [$nome, $placa]) {
            $this->post(route('portaria.frotas.veiculos'), ['nome' => $nome, 'placa' => $placa])->assertRedirect();
        }
        $caravan = VeiculoFrota::where('NOME', 'CARAVAN')->firstOrFail();
        $transit = VeiculoFrota::where('PLACA', 'FIC-1197')->firstOrFail();
        $strada = VeiculoFrota::where('NOME', 'STRADA')->firstOrFail();
        $this->post(route('portaria.frotas.saida', $caravan->ID), ['motorista_id' => $this->funcionario->id])->assertRedirect();
        $this->travel(1)->minutes();
        $this->post(route('portaria.frotas.retorno', $caravan->ID))->assertRedirect();

        // Porteiro não corrige nem desativa.
        $this->actingAs($this->porteiro)->post(route('portaria.frotas.editar', $caravan->ID), ['nome' => 'Carnival', 'placa' => 'EAH-3D34'])->assertForbidden();
        $this->post(route('portaria.frotas.situacao', $transit->ID), ['ativar' => 0])->assertForbidden();
        // Administrador de outra área corrige, mas NÃO remove — nem com 'portaria_remover' num grupo (só o Adm. de TI).
        $adminProducao = $this->usuario('Admin Produção', ['admin_producao', 'portaria']);
        $grupo = Grupo::create(['nome' => 'Portaria remoções', 'ativo' => true]);
        $grupo->definirPermissoes(['portaria_remover']);
        DB::table('grupo_usuario')->insert(['grupo_id' => $grupo->id, 'usuario_id' => $adminProducao->id]);
        $this->assertFalse($adminProducao->fresh()->pode('portaria_remover'));
        $this->actingAs($adminProducao)->post(route('portaria.frotas.situacao', $transit->ID), ['ativar' => 0])->assertForbidden();
        $this->get(route('portaria.frotas'))->assertSee('Corrigir')->assertDontSee('Desativar veículo');
        // A permissão aparece nos Grupos com a descrição e o perfil exigido.
        $this->actingAs($admin)->get(route('cadastros.grupos.edit', $grupo))->assertOk()
            ->assertSee('Portaria: remover cadastros')->assertSee('só com o perfil Administrador de Tecnologia')->assertSee('Remoções na Portaria');
        $this->get(route('portaria.frotas'))->assertSee('Desativar veículo');

        // Correção: o MESMO registro (ID e saídas ficam), placa Mercosul aceita; placa inválida ou de outro veículo recusada.
        $this->actingAs($admin)->post(route('portaria.frotas.editar', $caravan->ID), ['nome' => 'Carnival', 'placa' => 'placa ruim'])->assertSessionHasErrors('placa');
        $this->post(route('portaria.frotas.editar', $caravan->ID), ['nome' => 'Carnival', 'placa' => 'abc-1234'])->assertSessionHasErrors('placa');
        $this->post(route('portaria.frotas.editar', $caravan->ID), ['nome' => 'Carnival', 'placa' => 'EAH-3D34'])->assertRedirect();
        $this->assertSame(['CARNIVAL', 'EAH-3D34'], [$caravan->fresh()->NOME, $caravan->fresh()->PLACA]);
        $this->assertSame(4, VeiculoFrota::count());
        $this->assertSame(1, SaidaFrota::where('ID_VEICULO', $caravan->ID)->count());

        // Desativar: sai dos quadros e não sai mais em serviço; em serviço não desativa; reativar volta.
        $this->post(route('portaria.frotas.saida', $strada->ID), ['motorista_id' => $this->outroFuncionario->id])->assertRedirect();
        $this->post(route('portaria.frotas.situacao', $strada->ID), ['ativar' => 0])->assertSessionHasErrors('veiculo');
        $this->post(route('portaria.frotas.situacao', $transit->ID), ['ativar' => 0])->assertRedirect();
        $this->post(route('portaria.frotas.situacao', $transit->ID), ['ativar' => 0])->assertRedirect(); // clique repetido
        $this->assertSame(1, DB::table('portaria_frota_desativados')->count());
        $this->get(route('portaria.frotas', ['parcial' => 1]))->assertDontSee('FIC-1197')->assertSee('FBZ-5352')->assertSee('EAH-3D34');
        $this->get(route('portaria.frotas'))->assertSee('Veículos desativados')->assertSee('FIC-1197');
        $this->post(route('portaria.frotas.saida', $transit->ID), ['motorista_id' => $this->funcionario->id])->assertSessionHasErrors('veiculo');
        $this->post(route('portaria.frotas.situacao', $transit->ID), ['ativar' => 1])->assertRedirect();
        $this->get(route('portaria.frotas', ['parcial' => 1]))->assertSee('FIC-1197');
        $this->assertSame(['edicao', 'desativacao', 'reativacao'], DB::table('portaria_eventos')->where('tabela', 'PORT004')
            ->whereIn('acao', ['edicao', 'desativacao', 'reativacao'])->orderBy('id')->pluck('acao')->all());
    }

    public function test_gestor_veiculo_tirado_da_lista_nao_volta_pelo_historico(): void
    {
        $gestor = $this->funcionario->id;
        MovimentoGestor::create(['ID_FUNC' => $gestor, 'VEICULO_IN' => 'OMEGA', 'PLACA_IN' => 'DUU6762', 'DT_IN' => now()->subDays(30),
            'DT_OUT' => now()->subDays(30), 'STATUS' => 1]);
        $this->actingAs($this->porteiro)->post(route('portaria.gestores.veiculos'), ['gestor_id' => $gestor, 'novo_veiculo' => 'Citroen', 'nova_placa' => 'FUN3D09'])->assertRedirect();
        $citroen = VeiculoGestor::firstOrFail();
        // O porteiro não remove nada cadastrado: sem o "×" e a rota recusa.
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertSee('OMEGA')->assertSee('CITROEN')->assertDontSee('form="tirar-veiculo"', false);
        $this->post(route('portaria.gestores.veiculos.desativar'), ['gestor_id' => $gestor, 'chave' => 'h:DUU6762'])->assertForbidden();
        $this->assertSame(1, VeiculoGestor::count());
        $this->actingAs($this->usuario('Admin TI', ['admin_tecnologia', 'portaria']));
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertSee('form="tirar-veiculo"', false);

        // "Usado antes": entra no cadastro já desativado e some da lista.
        $this->post(route('portaria.gestores.veiculos.desativar'), ['gestor_id' => $gestor, 'chave' => 'h:DUU6762'])->assertRedirect();
        $this->assertFalse(VeiculoGestor::where('placa_normalizada', 'DUU6762')->value('ativo'));
        // Cadastrado: desativado.
        $this->post(route('portaria.gestores.veiculos.desativar'), ['gestor_id' => $gestor, 'chave' => (string) $citroen->id])->assertRedirect();
        $this->assertFalse($citroen->fresh()->ativo);
        $this->get(route('portaria.gestores', ['gestor' => $gestor]))->assertDontSee('value="h:DUU6762"', false)->assertDontSee('value="'.$citroen->id.'" required', false);
        $this->post(route('portaria.gestores.veiculos.desativar'), ['gestor_id' => $gestor, 'chave' => (string) $citroen->id])->assertSessionHasErrors('veiculo_gestor_id');
        $this->post(route('portaria.gestores.registrar'), ['gestor_id' => $gestor, 'acao' => 'entrada', 'modo' => 'veiculo', 'veiculo_gestor_id' => 'h:DUU6762'])
            ->assertSessionHasErrors('veiculo_gestor_id');
        // Cadastrar a mesma placa de novo reativa.
        $this->post(route('portaria.gestores.veiculos'), ['gestor_id' => $gestor, 'novo_veiculo' => 'Citroen C3', 'nova_placa' => 'FUN3D09'])->assertRedirect();
        $this->assertTrue($citroen->fresh()->ativo);
        $this->assertSame(2, VeiculoGestor::count());
    }

    public function test_nota_fiscal_em_maos_entra_sem_veiculo_e_fica_marcada(): void
    {
        $this->actingAs($this->porteiro);
        // Cadastro sem veículo só com "Nota fiscal em mãos".
        $this->post(route('portaria.notas.motoristas'), ['rg' => '45.678.901-2', 'nome' => 'Marcelo Kern'])->assertSessionHasErrors('veiculos');
        $this->post(route('portaria.notas.motoristas'), ['rg' => '45.678.901-2', 'nome' => 'Marcelo Kern', 'sem_veiculo' => 1])->assertRedirect();
        $motorista = Motorista::firstOrFail();
        $this->assertCount(0, $motorista->veiculosAtivos);
        $this->get(route('portaria.notas', ['motorista' => $motorista->id]))->assertOk()
            ->assertSee('Nota fiscal em mãos')->assertSee('name="em_maos" value="1" data-em-maos checked', false);

        $chave = $this->chave('44106466000141', 511503);
        $base = ['motorista_id' => $motorista->id, 'responsavel_id' => $this->funcionario->id, 'notas' => [['chave' => $chave, 'fornecedor' => 'Polimold Industrial']]];
        // Sem veículo e sem a marcação: recusado.
        $this->post(route('portaria.notas.entrada'), $base)->assertSessionHasErrors('veiculo_id');
        $this->post(route('portaria.notas.entrada'), $base + ['em_maos' => 1])->assertRedirect()->assertSessionHasNoErrors();

        $nota = NotaFiscalPortaria::firstOrFail();
        $this->assertSame([OperacaoPortaria::NF_EM_MAOS, ''], [$nota->VEICULO, (string) $nota->PLACA_VEICULO]);
        $this->assertSame([(int) $nota->ID], DB::table('portaria_notas_em_maos')->pluck('nota_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(1, Visita::where('STATUS', 0)->count()); // também entrou em Visitas
        $this->get(route('portaria.notas'))->assertSee('NF EM MÃOS');
    }

    public function test_nome_do_fornecedor_corrigido_uma_vez_e_depois_so_pelo_admin_de_ti_com_motivo(): void
    {
        $cnpj = '44106466000141';
        NotaFiscalPortaria::create(['NR_NF' => 1, 'FORNECEDOR' => 'ONA ELECTROEROSION', 'CNPJ' => $cnpj, 'RG_MOTO' => 'X',
            'DATA_IN' => now()->subYear(), 'DATA_OUT' => now()->subYear(), 'STATUS' => 1]);
        $motoristas = [];
        $this->actingAs($this->porteiro);
        foreach (['11.111.111-1', '22.222.222-2', '33.333.333-3', '44.444.444-4'] as $k => $rg) {
            $this->post(route('portaria.notas.motoristas'), ['rg' => $rg, 'nome' => "Motorista {$k}", 'sem_veiculo' => 1])->assertRedirect();
            $motoristas[] = (int) Motorista::orderByDesc('id')->value('id');
        }
        $entrada = fn (int $m, array $notas) => $this->post(route('portaria.notas.entrada'),
            ['motorista_id' => $motoristas[$m], 'responsavel_id' => $this->funcionario->id, 'em_maos' => 1, 'notas' => $notas]);

        // Nome vindo das notas antigas: ainda pode ser corrigido.
        $this->getJson(route('portaria.notas.chave', ['chave' => $this->chave($cnpj, 10)]))
            ->assertJson(['fornecedor' => 'ONA ELECTROEROSION', 'fornecedor_confirmado' => false, 'pode_corrigir' => true]);
        $this->get(route('portaria.notas', ['motorista' => $motoristas[0]]))->assertOk()->assertSee('data-botao-corrigir', false);

        // Duas notas do mesmo CNPJ corrigidas com nomes diferentes: recusado.
        $entrada(0, [
            ['chave' => $this->chave($cnpj, 10), 'fornecedor' => 'ONA SA', 'corrigir_nome' => 1],
            ['chave' => $this->chave($cnpj, 11), 'fornecedor' => 'ONA LTDA', 'corrigir_nome' => 1],
        ])->assertSessionHasErrors('notas.1.fornecedor');

        // A correção (uma vez) vale para as notas novas do CNPJ; a nota antiga não muda; a troca fica registrada.
        $entrada(0, [
            ['chave' => $this->chave($cnpj, 10), 'fornecedor' => 'Ona  Electroerosion sa', 'corrigir_nome' => 1],
            ['chave' => $this->chave($cnpj, 11), 'fornecedor' => 'qualquer'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['ONA ELECTROEROSION SA', 'ONA ELECTROEROSION SA'],
            NotaFiscalPortaria::whereIn('NR_NF', [10, 11])->orderBy('NR_NF')->pluck('FORNECEDOR')->all());
        $this->assertSame('ONA ELECTROEROSION', NotaFiscalPortaria::where('NR_NF', 1)->value('FORNECEDOR'));
        $cadastro = FornecedorPortaria::where('cnpj', $cnpj)->firstOrFail();
        $this->assertTrue($cadastro->confirmado());
        $this->assertSame((int) $this->porteiro->id, (int) $cadastro->nome_confirmado_por_id);
        $this->assertSame(1, DB::table('portaria_eventos')->where('tabela', OperacaoPortaria::EVENTO_FORNECEDOR)->where('acao', 'corrigir_nome')
            ->where('detalhe', "CNPJ {$cnpj}: ONA ELECTROEROSION → ONA ELECTROEROSION SA")->count());

        // Confirmado: o porteiro não corrige mais (a tela não oferece e o servidor recusa).
        $this->getJson(route('portaria.notas.chave', ['chave' => $this->chave($cnpj, 20)]))
            ->assertJson(['fornecedor' => 'ONA ELECTROEROSION SA', 'fornecedor_confirmado' => true, 'pode_corrigir' => false]);
        $entrada(1, [['chave' => $this->chave($cnpj, 20), 'fornecedor' => 'OUTRO NOME', 'corrigir_nome' => 1]])
            ->assertSessionHasErrors('notas.0.fornecedor');
        $this->assertSame(0, NotaFiscalPortaria::where('NR_NF', 20)->count());
        // Sem pedir correção, o nome digitado não vale: entra o confirmado.
        $entrada(1, [['chave' => $this->chave($cnpj, 20), 'fornecedor' => 'OUTRO NOME']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ONA ELECTROEROSION SA', NotaFiscalPortaria::where('NR_NF', 20)->value('FORNECEDOR'));

        // Administrador de Tecnologia corrige de novo, só com motivo.
        $this->actingAs($this->usuario('Admin TI', ['admin_tecnologia', 'portaria']));
        $this->getJson(route('portaria.notas.chave', ['chave' => $this->chave($cnpj, 30)]))->assertJson(['fornecedor_confirmado' => true, 'pode_corrigir' => true]);
        $entrada(2, [['chave' => $this->chave($cnpj, 30), 'fornecedor' => 'ONA ELECTROEROSION S.A.', 'corrigir_nome' => 1]])
            ->assertSessionHasErrors('notas.0.motivo_correcao');
        $entrada(2, [['chave' => $this->chave($cnpj, 30), 'fornecedor' => 'ONA ELECTROEROSION S.A.', 'corrigir_nome' => 1, 'motivo_correcao' => 'Razão social da NF']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ONA ELECTROEROSION S.A.', $cadastro->fresh()->nome);
        $this->assertSame($cnpj, $cadastro->fresh()->cnpj);
        $this->assertSame('ONA ELECTROEROSION SA', NotaFiscalPortaria::where('NR_NF', 20)->value('FORNECEDOR'), 'Notas já gravadas não mudam.');
        $this->assertTrue(DB::table('portaria_eventos')->where('acao', 'recorrigir_nome')->where('detalhe', 'like', '%motivo: Razão social da NF%')->exists());

        // Fornecedor novo digitado pelo porteiro já nasce confirmado.
        $this->actingAs($this->porteiro);
        $entrada(3, [['chave' => $this->chave('12345678000195', 40), 'fornecedor' => 'Yantai Red']])->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson(route('portaria.notas.chave', ['chave' => $this->chave('12345678000195', 41)]))
            ->assertJson(['fornecedor' => 'YANTAI RED', 'fornecedor_confirmado' => true, 'pode_corrigir' => false]);
    }

    public function test_tela_de_fornecedores_so_do_admin_de_ti_corrige_o_nome_com_motivo_sem_dar_entrada(): void
    {
        $cnpj = '44106466000141';
        NotaFiscalPortaria::create(['NR_NF' => 1, 'FORNECEDOR' => 'ONA ELECTROEROSION', 'CNPJ' => '44.106.466/0001-41', 'RG_MOTO' => 'X',
            'DATA_IN' => now()->subYear(), 'DATA_OUT' => now()->subYear(), 'STATUS' => 1]);

        // O porteiro não abre a tela nem corrige.
        $this->actingAs($this->porteiro);
        $this->get(route('portaria.fornecedores'))->assertForbidden();
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => $cnpj, 'nome' => 'X', 'motivo' => 'Y'])->assertForbidden();
        $this->get(route('portaria.notas'))->assertDontSee('Fornecedores das notas')->assertDontSee(route('portaria.fornecedores'));
        // Administrador de Tecnologia com o perfil Portaria: link no menu e botão na tela das notas.
        $this->actingAs($this->usuario('Admin TI Portaria', ['admin_tecnologia', 'portaria']));
        $this->get(route('portaria.notas'))->assertOk()->assertSee('Fornecedores das notas')->assertSee(route('portaria.fornecedores'));
        $this->actingAs($this->porteiro);

        $admin = $this->usuario('Admin TI', ['admin_tecnologia']);
        $this->actingAs($admin);
        $this->get(route('portaria.notas.chave', ['chave' => $this->chave($cnpj, 5)]))->assertForbidden(); // sem o perfil Portaria
        // CNPJ completo que só está nas notas antigas aparece e pode ser corrigido.
        $this->get(route('portaria.fornecedores', ['busca' => '44.106.466/0001-41']))->assertOk()
            ->assertSee('Só nas notas antigas')->assertSee('ONA ELECTROEROSION');
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => $cnpj, 'nome' => 'ONA ELECTROEROSION SA'])->assertSessionHasErrors('motivo');
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => $cnpj, 'nome' => 'ona electroerosion', 'motivo' => 'x'])->assertSessionHasErrors('nome');
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => '12345678000195', 'nome' => 'A', 'motivo' => 'x'])->assertSessionHasErrors('cnpj');
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => $cnpj, 'nome' => 'Ona Electroerosion SA', 'motivo' => 'Razão social da NF-e'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $cadastro = FornecedorPortaria::where('cnpj', $cnpj)->firstOrFail();
        $this->assertSame('ONA ELECTROEROSION SA', $cadastro->nome);
        $this->assertTrue($cadastro->confirmado());
        $this->assertSame('ONA ELECTROEROSION', NotaFiscalPortaria::where('NR_NF', 1)->value('FORNECEDOR'), 'A nota antiga não muda.');
        // Corrige de novo (já confirmado), sempre com motivo; o histórico aparece na janela.
        $this->post(route('portaria.fornecedores.corrigir'), ['cnpj' => $cnpj, 'nome' => 'ONA ELECTROEROSION S.A.', 'motivo' => 'Ponto na sigla'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ONA ELECTROEROSION S.A.', $cadastro->fresh()->nome);
        $this->get(route('portaria.fornecedores', ['situacao' => 'confirmados']))->assertOk()->assertSee('ONA ELECTROEROSION S.A.')
            ->assertSee('Histórico de correções (2)')->assertSee('motivo: Ponto na sigla')->assertSee('44.106.466/0001-41');
        $this->get(route('portaria.fornecedores', ['situacao' => 'pendentes']))->assertOk()->assertSee('Nenhum fornecedor encontrado');

        // CNPJ vai para a consulta das notas SEMPRE como texto: número faria o SQL Server converter a coluna para bigint
        // (erro 500 de 16/12/2026, que o SQLite não mostra).
        $tipos = [];
        DB::listen(function ($q) use (&$tipos) {
            if (str_contains($q->sql, 'PORT007') && str_contains($q->sql, 'group by')) {
                $tipos = array_merge($tipos, array_map('gettype', array_slice($q->bindings, 0, -1)));
            }
        });
        $this->get(route('portaria.fornecedores'))->assertOk()->assertSee('44.106.466/0001-41');
        $this->assertNotEmpty($tipos);
        $this->assertSame(['string'], array_values(array_unique($tipos)));

        // As telas exibem o nome ATUAL (pelo CNPJ) e mostram o gravado na nota; a nota no banco não muda.
        $hoje = NotaFiscalPortaria::create(['NR_NF' => 19987, 'FORNECEDOR' => 'ONA ELECTROEROSION', 'CNPJ' => $cnpj, 'RG_MOTO' => '4056792',
            'NOME_MOTORISTA' => 'EDNILTON', 'DATA_IN' => now(), 'DATA_OUT' => now(), 'STATUS' => 1]);
        $leitor = $this->usuario('Leitor Portaria', ['portaria']);
        $leitor->definirPermissoesDiretas(['portaria_notas_relatorio']);
        $this->actingAs($leitor->fresh());
        $this->get(route('portaria.notas', ['parcial' => 1]))->assertOk()
            ->assertSee('NF 19987 — ONA ELECTROEROSION S.A.')->assertSee('(na nota: ONA ELECTROEROSION)');
        $this->get(route('portaria.relatorios.notas', ['busca' => 'S.A.']))->assertOk()
            ->assertSee('Fornecedor gravado na nota')->assertSee('ONA ELECTROEROSION S.A.')->assertSee('19987');
        $csv = $this->get(route('portaria.relatorios.notas', ['csv' => 1]))->assertOk()->streamedContent();
        $this->assertStringContainsString('"ONA ELECTROEROSION S.A.";"ONA ELECTROEROSION";', $csv);
        $this->assertSame('ONA ELECTROEROSION', $hoje->fresh()->FORNECEDOR);
    }

    public function test_duracao_e_data_vazia_da_intranet(): void
    {
        $this->assertTrue(OperacaoPortaria::vazia('1900-01-01 00:00:00'));
        $this->assertFalse(OperacaoPortaria::vazia('2026-11-30 10:00:00'));
        $this->assertSame('2 h 05 min', OperacaoPortaria::duracao('2026-11-30 10:00:00', '2026-11-30 12:05:00'));
        $this->assertSame('1 d 2 h', OperacaoPortaria::duracao('2026-11-29 10:00:00', '2026-11-30 12:05:00'));
        $this->assertTrue(OperacaoPortaria::chaveValida($this->chave('12345678000195', 1)));
    }
}
