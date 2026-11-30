<?php

namespace Tests\Feature;

use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Portaria\ImportacaoPortaria;
use App\Models\Usuario;
use App\Services\Portaria\ImportadorPortaria;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Portaria: importação do histórico da Intranet antiga (PORT001–PORT007) para as tabelas de mesmo nome no portal,
 * com o De-Para das pessoas (CD_FUNC → usuarios.id), sem duplicar, e o perfil Portaria.
 */
class PortariaImportacaoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $porteiro;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-30 15:00:00', 'UTC')); // 12:00 em Brasília
        config(['database.connections.intranet' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('intranet');
        foreach (config('portaria.tabelas') as $tabela => $cfg) {
            Schema::connection('intranet')->create($tabela, function (Blueprint $t) use ($cfg) {
                foreach ($cfg['colunas'] as $coluna) {
                    $coluna === 'ID' ? $t->integer('ID')->primary() : $t->text($coluna)->nullable();
                }
            });
        }

        $this->admin = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Admin TI', 'email' => 'adm@alumbra.com.br']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->porteiro = Usuario::create(['entra_oid' => 'oid-port', 'nome' => 'Raimundo', 'email' => 'raimundo@alumbra.com.br']);
        DeParaUsuarioPortaria::create(['cd_func' => 2812, 'usuario_id' => $this->admin->id, 'origem' => 'planilha']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function intranet(string $tabela, array $linhas): void
    {
        DB::connection('intranet')->table($tabela)->insert($linhas);
    }

    private function historico(): void
    {
        $this->intranet('PORT002', [['ID' => 10, 'NOME' => 'ACME', 'RESP' => 2812, 'DT_ULT_ALT' => '2020-01-01 08:00:00.000'],
            ['ID' => 11, 'NOME' => 'acme ', 'RESP' => 2812, 'DT_ULT_ALT' => '2020-01-02 08:00:00.000']]);
        $this->intranet('PORT001', [['ID' => 47, 'RG' => '123', 'NOME' => 'JOSE MARIA', 'ID_EMPRESA' => 10, 'FOTO' => '/9j/abc',
            'TELEFONE' => '4555-1112', 'EMAIL' => null, 'RESP' => 1050, 'DT_ULT_ATUIALIZAO' => '2017-02-14 14:56:27.077'],
            ['ID' => 48, 'RG' => null, 'NOME' => null, 'ID_EMPRESA' => null, 'FOTO' => null, 'TELEFONE' => null, 'EMAIL' => 'undefined',
                'RESP' => 2812, 'DT_ULT_ATUIALIZAO' => '2022-10-19 14:10:01.000']]);
        $this->intranet('PORT003', [
            // Visita antiga que nunca teve saída: entra com saída = entrada.
            ['ID' => 31, 'ID_VISITANTE' => 47, 'ID_EMPRESA' => 10, 'ID_RESPONSAVEL' => 9999, 'DT_IN' => '2024-05-10 09:00:00.000',
                'DT_OUT' => '1900-01-01 00:00:00.000', 'STATUS' => 0, 'RESPONSAVEL' => 2812, 'DT_ULT_ALTERACAO' => '2024-05-10 09:00:00.000', 'MOTIVO' => 'Reunião'],
            // Visita de hoje, ainda na empresa: continua aberta.
            ['ID' => 32, 'ID_VISITANTE' => 47, 'ID_EMPRESA' => 10, 'ID_RESPONSAVEL' => 2812, 'DT_IN' => '2026-11-30 08:30:00.000',
                'DT_OUT' => '1900-01-01 00:00:00.000', 'STATUS' => 0, 'RESPONSAVEL' => 1050, 'DT_ULT_ALTERACAO' => '2026-11-30 08:30:00.000', 'MOTIVO' => 'Coleta de mercadoria'],
            // Visita encerrada com a saída vazia da Intranet (1900-01-01): saída = entrada.
            ['ID' => 34, 'ID_VISITANTE' => 47, 'ID_EMPRESA' => 10, 'ID_RESPONSAVEL' => 2812, 'DT_IN' => '2019-03-04 10:15:00.000',
                'DT_OUT' => '1900-01-01 00:00:00.000', 'STATUS' => 1, 'RESPONSAVEL' => 2812, 'DT_ULT_ALTERACAO' => '2019-03-04 10:15:00.000', 'MOTIVO' => 'Outros'],
        ]);
        $this->intranet('PORT004', [['ID' => 3, 'NOME' => 'SPRINTER', 'PLACA' => 'EIA-6895', 'STATUS' => 0, 'RESPONSAVEL' => 2812,
            'DT_ULT_ALT' => '2025-09-29 14:56:04.000', 'FOTO' => '/9j/xyz']]);
        $this->intranet('PORT005', [['ID' => 33, 'ID_VEICULO' => 3, 'ID_FUNCIONARIO' => 1157, 'DT_OUT' => '2017-02-16 07:47:30.547',
            'DT_IN' => '2017-02-16 15:39:50.467', 'STATUS' => 1, 'RESPONSAVEL' => 2812, 'DT_ULT_ALTERACAO' => '2023-01-30 16:33:08.000']]);
        $this->intranet('PORT006', [
            ['ID' => 5, 'ID_FUNC' => 2812, 'VEICULO_IN' => 'GOL', 'PLACA_IN' => 'ABC-1234', 'DT_IN' => '2023-03-01 07:00:00.000',
                'VEICULO_OUT' => 'GOL', 'PLACA_OUT' => 'ABC-1234', 'DT_OUT' => '2023-03-01 17:00:00.000', 'RESPONSAVEL' => 2812,
                'DT_ULT_ALT' => '2023-03-01 17:00:00.000', 'STATUS' => 1],
        ]);
        $this->intranet('PORT007', [['ID' => 19656, 'DATA_IN' => '2017-07-27 12:45:14.393', 'USER_IN' => 1050, 'DATA_OUT' => '2017-07-27 15:33:57.160',
            'USER_ALT' => 2812, 'RG_MOTO' => '39887619', 'NOME_MOTORISTA' => 'DIAN', 'VEICULO' => 'CARRETA', 'PLACA_VEICULO' => 'EFW3692',
            'FORNECEDOR' => 'YANTAI RED', 'RESPONSAVEL' => '', 'NR_NF' => 234544, 'CHAVE_NFE' => '', 'MATERIAL_DEVOLVIDO' => 'N',
            'STATUS' => 1, 'CNPJ' => '', 'CD_FORNECEDOR' => null]]);
    }

    private function importar(): ImportacaoPortaria
    {
        $importador = app(ImportadorPortaria::class);
        $registro = $importador->iniciar($this->admin);
        for ($i = 0; $i < 50 && $registro->situacao === 'executando'; $i++) {
            $registro = $importador->continuar($registro, 5);
        }

        return $registro;
    }

    public function test_importa_o_historico_com_o_de_para_e_as_regras_do_usuario(): void
    {
        $this->historico();
        $r = $this->importar();

        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);
        // Mesmo ID da Intranet; pessoa pelo De-Para (2812 → admin); sem De-Para (1050) fica vazia.
        $visitante = DB::table('PORT001')->where('ID', 47)->first();
        $this->assertSame('JOSE MARIA', $visitante->NOME);
        $this->assertSame('/9j/abc', $visitante->FOTO);
        $this->assertNull($visitante->RESP);
        $this->assertSame($this->admin->id, (int) DB::table('PORT001')->where('ID', 48)->value('RESP'));
        // Datas da Intranet (Brasília) em UTC.
        $this->assertStringStartsWith('2017-02-14 16:56:27', DB::table('PORT001')->where('ID', 47)->value('DT_ULT_ATUIALIZAO'));

        // Visita antiga sem saída: saída = entrada e STATUS 1; a de hoje continua na empresa (STATUS 0).
        $antiga = DB::table('PORT003')->where('ID', 31)->first();
        $this->assertSame(1, (int) $antiga->STATUS);
        $this->assertSame($antiga->DT_IN, $antiga->DT_OUT);
        $this->assertNull($antiga->ID_RESPONSAVEL); // 9999 sem De-Para
        $hoje = DB::table('PORT003')->where('ID', 32)->first();
        $this->assertSame(0, (int) $hoje->STATUS);
        $this->assertSame('1900-01-01 00:00:00', $hoje->DT_OUT); // em andamento: fica como está até dar a saída
        // Encerrada com a saída vazia (1900-01-01): saída = entrada (em UTC).
        $encerrada = DB::table('PORT003')->where('ID', 34)->first();
        $this->assertStringStartsWith('2019-03-04 13:15:00', $encerrada->DT_OUT);
        $this->assertSame($encerrada->DT_IN, $encerrada->DT_OUT);
        $this->assertSame(1, (int) $r->progresso['PORT003']['saidas_preenchidas']);

        // Campo obrigatório sem De-Para vira 0; empresa com o mesmo nome (chave) não duplica.
        $this->assertSame(0, (int) DB::table('PORT005')->where('ID', 33)->value('ID_FUNCIONARIO'));
        $this->assertSame(1, DB::table('PORT002')->count());
        $this->assertSame(1, DB::table('PORT006')->count());
        $this->assertSame(1, DB::table('PORT007')->count());
        $this->assertSame($this->admin->id, (int) DB::table('PORT007')->where('ID', 19656)->value('USER_ALT'));

        $this->assertStringContainsString('visitas antigas sem saída', $r->mensagem);
        $this->assertStringContainsString('ATENÇÃO', $r->mensagem);
        $this->assertSame(1, (int) $r->progresso['PORT002']['duplicados']);
        $this->assertArrayHasKey(1050, $r->progresso['PORT001']['codigos']['RESP']);
    }

    public function test_importar_de_novo_nao_duplica_e_completa_as_pessoas_do_de_para(): void
    {
        $this->historico();
        $this->importar();
        $antes = collect(array_keys(config('portaria.tabelas')))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();

        // O porteiro 1050 ganhou De-Para depois da primeira importação.
        app(ImportadorPortaria::class)->definirDePara(1050, $this->porteiro->id, $this->admin);
        $r = $this->importar();

        $this->assertSame('sucesso', $r->situacao);
        foreach ($antes as $tabela => $total) {
            $this->assertSame($total, DB::table($tabela)->count(), "{$tabela} duplicou");
        }
        $this->assertSame(0, $r->total('novos'));
        $this->assertSame($this->porteiro->id, (int) DB::table('PORT001')->where('ID', 47)->value('RESP'));
        $this->assertSame($this->porteiro->id, (int) DB::table('PORT007')->where('ID', 19656)->value('USER_IN'));
        $this->assertGreaterThan(0, $r->total('completados'));
        // O que já tinha pessoa não muda.
        $this->assertSame($this->admin->id, (int) DB::table('PORT001')->where('ID', 48)->value('RESP'));
    }

    public function test_gestores_sem_de_para_e_sem_entrada_nao_param_a_importacao(): void
    {
        // Já no portal (de uma importação anterior): gestor sem De-Para (0) e sem entrada.
        DB::table('PORT006')->insert(['ID' => 1, 'ID_FUNC' => 0, 'DT_IN' => null, 'STATUS' => 1]);
        $linha = fn (int $id, int $func, ?string $entrada) => ['ID' => $id, 'ID_FUNC' => $func, 'VEICULO_IN' => 'GOL', 'PLACA_IN' => 'ABC-1234',
            'DT_IN' => $entrada, 'VEICULO_OUT' => '', 'PLACA_OUT' => '', 'DT_OUT' => null, 'RESPONSAVEL' => 2812, 'DT_ULT_ALT' => null, 'STATUS' => 1];
        $this->intranet('PORT006', [
            $linha(2, 7001, null),                       // repete (0, vazio) do portal
            $linha(3, 7002, null),                       // repete (0, vazio) dentro do lote
            $linha(4, 7003, '2024-01-10 08:00:00.000'),  // entra normalmente (0, data)
            $linha(5, 2812, null),                       // gestor com De-Para: entra
        ]);

        $r = $this->importar();

        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);
        $this->assertSame([1, 4, 5], DB::table('PORT006')->orderBy('ID')->pluck('ID')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(2, (int) $r->progresso['PORT006']['duplicados']);
    }

    public function test_chave_repetida_que_a_conferencia_nao_pega_so_pula_o_registro(): void
    {
        // Uma chave única que a conferência não conhece: o bloco esbarra nela e a importação grava um a um.
        Schema::table('PORT006', fn (Blueprint $t) => $t->unique('PLACA_IN', 'teste_placa_unica'));
        $linha = fn (int $id, string $entrada) => ['ID' => $id, 'ID_FUNC' => 2812, 'VEICULO_IN' => 'GOL', 'PLACA_IN' => 'ABC-1234',
            'DT_IN' => $entrada, 'VEICULO_OUT' => '', 'PLACA_OUT' => '', 'DT_OUT' => null, 'RESPONSAVEL' => 2812, 'DT_ULT_ALT' => null, 'STATUS' => 1];
        $this->intranet('PORT006', [$linha(1, '2024-01-10 08:00:00.000'), $linha(2, '2024-01-11 08:00:00.000')]);
        $this->intranet('PORT007', [['ID' => 9, 'DATA_IN' => '2024-01-10 08:00:00.000', 'STATUS' => 1]]);

        $r = $this->importar();

        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);
        $this->assertSame([1], DB::table('PORT006')->pluck('ID')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(1, (int) $r->progresso['PORT006']['duplicados']);
        $this->assertSame(1, (int) $r->progresso['PORT006']['novos']);
        $this->assertSame(1, DB::table('PORT007')->count()); // seguiu para as tabelas seguintes
    }

    public function test_tela_confere_e_importa_em_etapas_so_para_o_administrador_de_tecnologia(): void
    {
        $this->historico();
        $this->actingAs($this->admin)->get(route('admin.portaria.importar'))
            ->assertOk()
            ->assertSee('Conferência antes de importar')
            ->assertSee('Intranet OK')
            ->assertSee('1050');

        $r = $this->postJson(route('admin.portaria.importar.etapa'))->assertOk()->json();
        $this->assertFalse($r['terminou']);
        for ($i = 0; $i < 30 && ! $r['terminou']; $i++) {
            $r = $this->postJson(route('admin.portaria.importar.etapa'), ['id' => $r['id']])->assertOk()->json();
        }
        $this->assertSame('sucesso', $r['situacao']);
        $this->assertSame(3, DB::table('PORT003')->count());

        $outro = Usuario::create(['entra_oid' => 'oid-prod', 'nome' => 'Adm Produção', 'email' => 'prod@alumbra.com.br']);
        $outro->definirPerfis(['admin_producao']);
        $this->actingAs($outro)->get(route('admin.portaria.importar'))->assertForbidden();
        $this->actingAs($outro)->postJson(route('admin.portaria.importar.etapa'))->assertForbidden();
    }

    public function test_sem_de_para_ou_sem_intranet_nao_comeca_e_avisa(): void
    {
        DeParaUsuarioPortaria::query()->delete();
        $this->actingAs($this->admin)->postJson(route('admin.portaria.importar.etapa'))
            ->assertStatus(422)->assertJsonFragment(['erro' => 'O De-Para está vazio: carregue a planilha do De-Para antes de importar (sem ele nenhuma pessoa seria identificada).']);

        DeParaUsuarioPortaria::create(['cd_func' => 2812, 'usuario_id' => $this->admin->id]);
        Schema::connection('intranet')->drop('PORT007');
        $this->postJson(route('admin.portaria.importar.etapa'))->assertStatus(422)
            ->assertJsonPath('erro', 'Conectou na Intranet, mas não encontrou as tabelas PORT007.');
        $this->get(route('admin.portaria.importar'))->assertOk()->assertSee('Sem acesso à Intranet');
        $this->assertSame(0, ImportacaoPortaria::count());
    }

    public function test_carrega_o_de_para_da_planilha_sem_trocar_o_ajustado_e_inclui_codigo_na_mao(): void
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'depara');
        file_put_contents($arquivo, "cd_func;cd_registro;usuario_id;situacao\n2812;0;{$this->porteiro->id};ok\n2374;4449;{$this->porteiro->id};ok\n5555;1;999999;ok\n");
        config(['portaria.de_para_planilha' => $arquivo]);

        $this->actingAs($this->admin)->post(route('admin.portaria.de-para.planilha'))->assertRedirect()
            ->assertSessionHas('ok', 'De-Para carregado da planilha: 1 novos, 1 já existiam (não foram trocados), 1 ignorados porque o usuário não existe mais no portal.');
        $this->assertSame($this->admin->id, (int) DeParaUsuarioPortaria::where('cd_func', 2812)->value('usuario_id'));
        $this->assertSame($this->porteiro->id, (int) DeParaUsuarioPortaria::where('cd_func', 2374)->value('usuario_id'));

        $this->post(route('admin.portaria.de-para.salvar'), ['cd_func' => 2812, 'usuario_id' => $this->porteiro->id])->assertRedirect();
        $this->assertSame($this->porteiro->id, (int) DeParaUsuarioPortaria::where('cd_func', 2812)->value('usuario_id'));
        $this->assertSame('manual', DeParaUsuarioPortaria::where('cd_func', 2812)->value('origem'));
        $this->post(route('admin.portaria.de-para.salvar'), ['cd_func' => 7, 'usuario_id' => 999999])->assertSessionHasErrors('usuario_id');
        @unlink($arquivo);
    }

    public function test_perfil_portaria_so_registra_entrada_e_saida_e_relatorio_por_grupo(): void
    {
        $this->porteiro->definirPerfis(['portaria']);
        $p = $this->porteiro->fresh();

        foreach (['portaria_visitas', 'portaria_frotas', 'portaria_gestores', 'portaria_notas'] as $permissao) {
            $this->assertTrue($p->pode($permissao), $permissao);
        }
        $this->assertFalse($p->pode('portaria_visitas_relatorio'));
        $this->assertFalse($p->pode('timeline'));
        $this->assertSame([], $p->unidades()); // as tabelas da Portaria não têm unidade
        $this->actingAs($this->admin)->get(route('cadastros.usuarios.edit', $p))->assertOk()->assertSee('Portaria');
    }
}
