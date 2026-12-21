<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Cliente;
use App\Models\PedidoVenda;
use App\Models\Sincronizacao;
use App\Models\Usuario;
use App\Services\Protheus\ImportadorEmpenhos;
use App\Services\Protheus\ImportadorEstruturas;
use App\Services\Protheus\ImportadorFaltasProduto;
use App\Services\Protheus\ImportadorFerramentas;
use App\Services\Protheus\ImportadorMovimentosProducao;
use App\Services\Protheus\ImportadorNotasFiscaisOp;
use App\Services\Protheus\ImportadorOrdensProducao;
use App\Services\Protheus\ImportadorProdutos;
use App\Services\Protheus\ImportadorRoteiros;
use App\Services\Protheus\SincronizadorProtheus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sincronização com o Protheus. O "Protheus" dos testes é um SQLite em memória separado, com uma tabela CTT
 * igual à do banco Compras.
 */
class SincronizacaoProtheusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.protheus' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('protheus');
        Schema::connection('protheus')->create('CTT', function (Blueprint $t) {
            foreach (['CTT_FILIAL', 'CTT_CUSTO', 'CTT_DESC01', 'CTT_CLASSE', 'CTT_BLOQ', 'CTT_CCSUP', 'CTT_DTEXIS', 'CTT_DTEXSF', 'D_E_L_E_T_'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('R_E_C_N_O_');
        });
        // SHB (máquinas) vazia: estes testes tratam dos centros de custo; as máquinas têm teste próprio.
        Schema::connection('protheus')->create('SHB', function (Blueprint $t) {
            foreach (['HB_FILIAL', 'HB_COD', 'HB_NOME', 'HB_CC', 'D_E_L_E_T_'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('R_E_C_N_O_');
        });
        // SB1, SC2, SD3, SD2, SD4 e ZB5 vazias (produtos, OPs e movimentos têm teste próprio).
        foreach (['SB1' => ImportadorProdutos::CAMPOS, 'SC2' => ImportadorOrdensProducao::CAMPOS,
            'SD3' => [...ImportadorMovimentosProducao::CAMPOS, 'D3_ORDEM'], 'SD2' => [...ImportadorNotasFiscaisOp::CAMPOS, 'D2_OP'],
            'SG1' => ImportadorEstruturas::CAMPOS, 'SG2' => ImportadorRoteiros::CAMPOS, 'SD4' => ImportadorEmpenhos::CAMPOS, 'ZB5' => ImportadorFaltasProduto::CAMPOS, 'SH4' => [...ImportadorFerramentas::CAMPOS, 'H4_QTDCAV']] as $tabela => $campos) {
            Schema::connection('protheus')->create($tabela, function (Blueprint $t) use ($campos) {
                foreach ($campos as $c) {
                    $c === 'R_E_C_N_O_' ? $t->integer($c) : $t->string($c)->default('');
                }
            });
        }
        $this->ctt('01', '1001      ', 'USINAGEM                                ', 1);
        $this->ctt('01', '1002      ', 'MONTAGEM                                ', 2);
        $this->ctt('01', '          ', 'SEM CODIGO                              ', 3);
    }

    private function ctt(string $filial, string $custo, string $desc, int $recno, string $deletado = ' '): void
    {
        DB::connection('protheus')->table('CTT')->insert([
            'CTT_FILIAL' => $filial, 'CTT_CUSTO' => $custo, 'CTT_DESC01' => $desc, 'CTT_CLASSE' => '2', 'CTT_BLOQ' => '2',
            'CTT_CCSUP' => '', 'CTT_DTEXIS' => '20200101', 'CTT_DTEXSF' => '', 'D_E_L_E_T_' => $deletado, 'R_E_C_N_O_' => $recno,
        ]);
    }

    private function admin(): Usuario
    {
        return Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin', 'email' => 'admin@empresa.com', 'perfil' => 'admin']);
    }

    public function test_botao_sincroniza_centros_de_custo_e_grava_o_historico(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/oee/admin/banco/sincronizar')
            ->assertRedirect('/oee/admin/banco')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '3 lidos no Protheus, 2 novos'));

        $this->assertSame(['1001', '1002'], CentroCusto::orderBy('ctt_custo')->pluck('ctt_custo')->all());
        $this->assertSame('USINAGEM', rtrim(CentroCusto::where('ctt_custo', '1001')->value('ctt_desc01')));

        $this->assertSame(['centros_custo', 'maquinas', 'produtos', 'grupos_produto', 'estruturas', 'ferramentas', 'roteiros', 'ordens_producao', 'empenhos_op', 'faltas_produto', 'movimentos_producao', 'clientes', 'fornecedores', 'pedidos_compra_protheus', 'notas_pedidos_compra', 'pedidos_venda', 'notas_fiscais_op'],
            Sincronizacao::orderBy('id')->pluck('chave')->all());
        $s = Sincronizacao::where('chave', 'centros_custo')->sole();
        $this->assertSame(['centros_custo', 'manual', 'sucesso', 3, 2, 0, 1, $admin->id],
            [$s->chave, $s->disparo, $s->situacao, $s->lidos, $s->novos, $s->atualizados, $s->ignorados, $s->usuario_id]);
        $this->assertNotNull($s->terminado_em);
    }

    public function test_segunda_sincronizacao_so_grava_o_que_mudou(): void
    {
        $sincronizador = app(SincronizadorProtheus::class);
        $sincronizador->sincronizar('centros_custo', 'comando');

        DB::connection('protheus')->table('CTT')->where('R_E_C_N_O_', 2)->update(['CTT_DESC01' => 'MONTAGEM FINAL']);
        $this->ctt('01', '1003', 'PINTURA', 4);

        $r = $sincronizador->sincronizar('centros_custo', 'comando');
        $this->assertSame([1, 1], [$r->novos, $r->atualizados]);
        $this->assertSame('MONTAGEM FINAL', CentroCusto::where('ctt_custo', '1002')->value('ctt_desc01'));
    }

    public function test_campos_char_com_espacos_nao_contam_como_alterados(): void
    {
        $sincronizador = app(SincronizadorProtheus::class);
        $sincronizador->sincronizar('centros_custo', 'comando');
        // No SQL Server, CHAR(8) vazio volta como 8 espaços.
        DB::table('centros_custo')->update(['ctt_dtexsf' => '        ']);

        $r = $sincronizador->sincronizar('centros_custo', 'comando');
        $this->assertSame([0, 0], [$r->novos, $r->atualizados]);
    }

    public function test_falha_no_protheus_fica_registrada_e_aparece_na_tela(): void
    {
        Schema::connection('protheus')->drop('CTT');

        $this->actingAs($this->admin())->post('/oee/admin/banco/sincronizar')
            ->assertSessionHas('erro', fn ($m) => str_contains($m, 'Centros de custo: falhou'));

        $s = Sincronizacao::where('chave', 'centros_custo')->sole();
        $this->assertSame('erro', $s->situacao);
        $this->assertNotEmpty($s->mensagem);
        $this->get('/oee/admin/banco')->assertOk()->assertSee('Erro');
    }

    public function test_tela_junta_portal_e_protheus_e_mostra_a_duracao_da_ultima(): void
    {
        $inicio = now()->subMinutes(10);
        Sincronizacao::create(['chave' => 'centros_custo', 'origem' => 'CTT', 'disparo' => 'manual', 'iniciado_em' => $inicio,
            'terminado_em' => $inicio->copy()->addSeconds(192), 'situacao' => 'sucesso', 'lidos' => 1200, 'novos' => 3, 'atualizados' => 7]);

        $this->actingAs($this->admin())->get('/oee/admin/banco')->assertOk()
            ->assertSee('class="tabela tabela-sinc"', false)
            ->assertSeeInOrder(['Portal', 'Centros de custo', 'Protheus', 'CTT'])
            ->assertSee('Duração: <strong>3 min 12 s</strong>', false)
            ->assertSee('1.200 lidos')
            ->assertDontSee('Origem no Protheus');
        $s = new Sincronizacao(['iniciado_em' => $inicio]);
        $this->assertNull($s->duracaoTexto());
        $this->assertSame(['45 s', '3 min', '1 h 05 min'], array_map(function ($seg) use ($inicio) {
            return (new Sincronizacao(['iniciado_em' => $inicio, 'terminado_em' => $inicio->copy()->addSeconds($seg)]))->duracaoTexto();
        }, [45, 180, 3900]));
    }

    public function test_nao_roda_duas_sincronizacoes_ao_mesmo_tempo(): void
    {
        // Uma em andamento, com sinal de vida recente.
        Sincronizacao::create(['chave' => 'centros_custo', 'origem' => 'Compras.CTT', 'disparo' => 'manual',
            'iniciado_em' => now()->subMinutes(5), 'sinal_em' => now()->subSeconds(20), 'situacao' => 'executando', 'lidos' => 3000]);

        $r = app(SincronizadorProtheus::class)->sincronizar('centros_custo', 'agendado');
        $this->assertSame('erro', $r->situacao);
        $this->assertStringContainsString('em andamento', $r->mensagem);
        $this->assertStringContainsString('3000 linhas lidas', $r->mensagem);
        $this->assertSame(0, CentroCusto::count());
    }

    public function test_sincronizacao_que_morreu_nao_trava_a_proxima(): void
    {
        // O processo anterior morreu (ex.: falta de memória): ficou "executando", sem sinal há 4 minutos,
        // e a trava antiga de cache ficou presa.
        $morta = Sincronizacao::create(['chave' => 'centros_custo', 'origem' => 'Compras.CTT', 'disparo' => 'manual',
            'iniciado_em' => now()->subMinutes(6), 'sinal_em' => now()->subMinutes(4), 'situacao' => 'executando']);
        Cache::lock('protheus-sincronizar-centros_custo', 600)->get();

        $r = app(SincronizadorProtheus::class)->sincronizar('centros_custo', 'manual');

        $this->assertSame('sucesso', $r->situacao);
        $this->assertSame(2, CentroCusto::count());
        $this->assertSame('erro', $morta->fresh()->situacao);
        $this->assertStringContainsString('Interrompida', $morta->fresh()->mensagem);
        $this->assertNotNull($r->sinal_em);
    }

    public function test_tela_mostra_tabelas_do_sistema_e_do_protheus(): void
    {
        config(['database.connections.protheus.database' => 'Compras']);
        app(SincronizadorProtheus::class)->sincronizar('centros_custo', 'comando');

        $this->actingAs($this->admin())->get('/oee/admin/banco')->assertOk()
            ->assertSee('Integração com o Protheus')
            ->assertSee('Sincronizar com o Protheus')
            ->assertSee('Compras.CTT')
            ->assertSee('Sistema OEE')
            ->assertSee('origem-protheus', false)
            ->assertSee('Últimas sincronizações')
            ->assertSee('PHP do servidor')->assertSee('php.ini carregado')->assertSee('max_execution_time');
    }

    public function test_tela_mostra_se_a_sincronizacao_e_por_php_ou_procedure(): void
    {
        $this->actingAs($this->admin())->get('/oee/admin/banco')->assertOk()
            ->assertSee('<th>Sincronização</th>', false)
            ->assertSee('PHP')
            // Ordens de produção estão configuradas para a procedure, mas no SQLite dos testes vale o PHP.
            ->assertSee('procedure só no SQL Server');
    }

    public function test_botao_sincroniza_ordens_de_producao_chamando_a_procedure(): void
    {
        // Simula o SQL Server: a procedure "roda" e devolve o resumo, como dbo.sp_sincronizar_ordens_producao.
        $falso = new class extends SincronizadorProtheus
        {
            public array $chamadas = [];

            public ?\Throwable $erro = null;

            protected function bancoTemProcedures(): bool
            {
                return true;
            }

            protected function executarProcedure(string $procedure): ?object
            {
                $this->chamadas[] = $procedure;
                if ($this->erro) {
                    throw $this->erro;
                }

                return (object) ['lidos' => 1500, 'novos' => 10, 'atualizados' => 25, 'excluidos' => 2, 'ignorados' => 3, 'ultimo_recno' => 98765];
            }
        };
        $this->app->instance(SincronizadorProtheus::class, $falso);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/oee/admin/banco')->assertOk()->assertSee('dbo.sp_sincronizar_ordens_producao');

        // 1ª etapa só abre a execução; a 2ª chama a procedure (uma vez, sem parâmetros) e termina.
        $r = $this->postJson('/oee/admin/banco/sincronizar/etapa', ['tabela' => 'ordens_producao'])->assertOk()->assertJson(['terminou' => false]);
        $this->assertSame([], $falso->chamadas);
        $this->postJson('/oee/admin/banco/sincronizar/etapa', ['tabela' => 'ordens_producao', 'id' => $r->json('id')])->assertOk()
            ->assertJson(['terminou' => true, 'situacao' => 'sucesso', 'lidos' => 1500, 'novos' => 10, 'atualizados' => 25, 'excluidos' => 2]);
        $this->assertSame(['dbo.sp_sincronizar_ordens_producao'], $falso->chamadas);
        $registro = Sincronizacao::find($r->json('id'));
        $this->assertSame(3, (int) $registro->ignorados);
        $this->assertSame(98765, (int) $registro->ultimo_recno);

        // Procedure que não existe no banco: erro explicado no histórico.
        $falso->erro = new \RuntimeException("SQLSTATE[42000]: Could not find stored procedure 'dbo.sp_sincronizar_ordens_producao'.");
        $erro = $falso->sincronizar('ordens_producao', 'comando');
        $this->assertSame('erro', $erro->situacao);
        $this->assertStringContainsString('php artisan migrate', $erro->mensagem);

        // As outras tabelas continuam pelo PHP.
        $this->assertSame('php', $falso->via('produtos'));
    }

    public function test_apontamentos_op_vao_pela_procedure_da_sd3010_no_periodo_aberto(): void
    {
        $this->assertSame('procedure', config('protheus.sincronizacoes.movimentos_producao.via'));
        $this->assertSame('php', app(SincronizadorProtheus::class)->via('movimentos_producao')); // SQLite: pelo PHP
        $this->assertSame('dbo.sp_sincronizar_movimentos_producao', config('protheus.sincronizacoes.movimentos_producao.procedure'));

        $sql = file_get_contents(database_path('procedures/sp_sincronizar_movimentos_producao.sql'));
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_movimentos_producao\s+AS\s+BEGIN/', $sql);
        // Origem no servidor vinculado; só o período aberto (depois do último fechamento da SB9); MERGE; apaga excluídos.
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('CMT8F4_145045_PR_PD.dbo.SD3010', $sql);
        $this->assertStringContainsString('SELECT MAX(B9_DATA) AS ULTIMO FROM CMT8F4_145045_PR_PD.dbo.SB9010', $sql);
        $this->assertStringContainsString("WHERE D3_EMISSAO > ''' + @fechamento", $sql);
        $this->assertStringContainsString('MERGE dbo.movimentos_producao', $sql);
        $this->assertStringContainsString("WHERE s.d_e_l_e_t_ = '*'", $sql);
    }

    public function test_empenhos_op_vao_pela_procedure_da_sd4010_inteira(): void
    {
        $this->assertSame('procedure', config('protheus.sincronizacoes.empenhos_op.via'));
        $this->assertSame('php', app(SincronizadorProtheus::class)->via('empenhos_op')); // SQLite: pelo PHP
        $this->assertSame('dbo.sp_sincronizar_empenhos_op', config('protheus.sincronizacoes.empenhos_op.procedure'));

        $sql = file_get_contents(database_path('procedures/sp_sincronizar_empenhos_op.sql'));
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_empenhos_op\s+AS\s+BEGIN/', $sql);
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('CMT8F4_145045_PR_PD.dbo.SD4010 WHERE LEN(D4_OP) > 0', $sql);
        $this->assertStringNotContainsString('SB9010', $sql); // sem o corte do fechamento do estoque
        $this->assertStringContainsString('MERGE dbo.empenhos_op', $sql);
        $this->assertStringContainsString("WHERE s.d_e_l_e_t_ = '*'", $sql);
    }

    public function test_pedidos_de_venda_sc5_e_sc6_numa_tabela_so_pela_procedure(): void
    {
        $this->assertSame('dbo.sp_sincronizar_pedidos_venda', config('protheus.sincronizacoes.pedidos_venda.procedure'));
        // Só pela procedure: fora do SQL Server a sincronização é pulada, sem erro.
        $r = app(SincronizadorProtheus::class)->sincronizar('pedidos_venda', 'comando');
        $this->assertSame('sucesso', $r->situacao);
        $this->assertStringContainsString('só é sincronizada pela procedure', $r->mensagem);

        $sql = file_get_contents(database_path('procedures/sp_sincronizar_pedidos_venda.sql'));
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_pedidos_venda\s+AS\s+BEGIN/', $sql);
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('FROM CMT8F4_145045_PR_PD.dbo.SC6010 C6', $sql);
        $this->assertStringContainsString('JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5', $sql);
        $this->assertStringContainsString('MERGE dbo.pedidos_venda', $sql);
        // Só os últimos 3 meses (o histórico fica) + os ainda em aberto pelo C5_XSTEX; portal vazio = carga geral.
        $this->assertStringContainsString('DATEADD(MONTH, -3', $sql);
        $this->assertStringContainsString("AND (C5.C5_EMISSAO >= ''' + @corte", $sql);
        $this->assertStringContainsString("OR C5.C5_XSTEX IN (''AX'', ''AL'', ''EX'', ''EC'', ''AT'', ''AF''))", $sql);
        $this->assertStringContainsString('WHERE (t.c5_emissao >= @corte OR EXISTS', $sql);
        $this->assertStringContainsString("IF NOT EXISTS (SELECT 1 FROM dbo.pedidos_venda) SET @corte = '00000000'", $sql);
        $this->assertStringContainsString('ON t.r_e_c_n_o_ = s.r_e_c_n_o_', $sql);
        $this->assertTrue(Schema::hasColumns('pedidos_venda', ['c5_num', 'c6_item', 'cliente_nome', 'situacao', 'c5_recno']));
    }

    public function test_clientes_da_sa1010_pela_procedure_e_ligados_aos_pedidos(): void
    {
        $this->assertSame('dbo.sp_sincronizar_clientes', config('protheus.sincronizacoes.clientes.procedure'));
        // Antes dos pedidos de venda (o pedido novo já acha o cliente).
        $chaves = array_keys(config('protheus.sincronizacoes'));
        $this->assertLessThan(array_search('pedidos_venda', $chaves), array_search('clientes', $chaves));
        // Só pela procedure: fora do SQL Server a sincronização é pulada, sem erro.
        $r = app(SincronizadorProtheus::class)->sincronizar('clientes', 'comando');
        $this->assertSame('sucesso', $r->situacao);

        $sql = file_get_contents(database_path('procedures/sp_sincronizar_clientes.sql'));
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_clientes\s+AS\s+BEGIN/', $sql);
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('FROM CMT8F4_145045_PR_PD.dbo.SA1010 WHERE D_E_L_E_T_', $sql);
        $this->assertStringContainsString('MERGE dbo.clientes', $sql);
        $this->assertStringContainsString('ON t.r_e_c_n_o_ = s.r_e_c_n_o_', $sql);
        $this->assertStringContainsString('UPDATE v SET cliente_id = novo', $sql);
        // A procedure dos pedidos liga os pedidos da janela dela.
        $this->assertStringContainsString('UPDATE v SET cliente_id = novo', file_get_contents(database_path('procedures/sp_sincronizar_pedidos_venda.sql')));

        // Modelo: pedido → cliente.
        $c = Cliente::create(['a1_cod' => '000123', 'a1_loja' => '01', 'a1_nome' => 'CLIENTE TESTE', 'r_e_c_n_o_' => 1]);
        $p = PedidoVenda::create(['c5_num' => '091587', 'c6_item' => '01', 'c5_cliente' => '000123', 'c5_lojacli' => '01',
            'cliente_id' => $c->id, 'r_e_c_n_o_' => 10]);
        $this->assertSame('CLIENTE TESTE', $p->cliente->a1_nome);
        $this->assertSame(1, $c->pedidos()->count());
    }

    public function test_ordens_de_producao_vao_pela_procedure_so_no_sql_server(): void
    {
        $sincronizador = app(SincronizadorProtheus::class);
        $this->assertSame('procedure', config('protheus.sincronizacoes.ordens_producao.via'));
        $this->assertSame('php', $sincronizador->via('ordens_producao')); // SQLite
        $this->assertSame('php', $sincronizador->via('centros_custo'));

        // A procedure instalada pela migração é a configurada e usa MERGE pelo R_E_C_N_O_.
        $sql = file_get_contents(database_path('procedures/sp_sincronizar_ordens_producao.sql'));
        $this->assertStringContainsString('ALTER PROCEDURE '.config('protheus.sincronizacoes.ordens_producao.procedure'), $sql);
        $this->assertStringContainsString('MERGE dbo.ordens_producao', $sql);
        $this->assertStringContainsString('t.r_e_c_n_o_ = s.r_e_c_n_o_', $sql);
        // Chamada sem parâmetros: leitura PARCIAL (OPs em aberto, fechadas/emitidas nos últimos @dias dias e as novas),
        // com a COMPLETA periódica; a SC2010 não tem S_T_A_M_P_/I_N_S_D_T_.
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_ordens_producao\s+@completa bit = 0,\s+@dias int = 60,\s+@dias_completa int = 7\s+AS\s+BEGIN/', $sql);
        $this->assertStringContainsString("C2_DATRF = '' '' OR C2_DATRF >= ", $sql);
        $this->assertStringContainsString("OR R_E_C_N_O_ > ' + CAST(@maiorRecno", $sql);
        $this->assertStringContainsString('dbo.sincronizacoes_completas', $sql);
        $this->assertStringNotContainsString('sp_protheus_filtro_alterados', $sql);
        $this->assertStringContainsString("IF @modo = N'completa' AND @lidos = 0", $sql);
        // Linha excluída na leitura parcial só vale para o registro do mesmo R_E_C_N_O_ (OP recriada continua viva).
        $this->assertStringContainsString("DELETE FROM #sc2 WHERE d_e_l_e_t_ = '*' AND id IS NOT NULL AND ISNULL(atual_recno, 0) <> r_e_c_n_o_", $sql);
        // Status só das não fechadas + as que mudaram; SB9 lida uma vez, só dos produtos com OP.
        $this->assertStringContainsString("WHERE status <> 'fechada'", $sql);
        $this->assertSame(1, substr_count($sql, 'FROM Compras.dbo.SB9'));
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('FROM CMT8F4_145045_PR_PD.dbo.SC2010', $sql);
        $this->assertStringNotContainsString('FROM Compras.dbo.SC2', $sql);
        $this->assertSame('[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SC2010]', config('protheus.sincronizacoes.ordens_producao.origem_procedure'));
    }

    public function test_sincroniza_so_a_tabela_escolhida_e_rejeita_tabela_desconhecida(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/oee/admin/banco/sincronizar', ['tabela' => 'centros_custo'])->assertSessionHas('ok');
        $this->actingAs($admin)->post('/oee/admin/banco/sincronizar', ['tabela' => 'usuarios'])->assertSessionHasErrors('tabela');
        $this->assertSame(1, Sincronizacao::count());
    }

    public function test_so_admin_sincroniza(): void
    {
        $op = Usuario::create(['entra_oid' => 'oid-op', 'nome' => 'Op', 'email' => 'op@empresa.com', 'perfil' => 'operador']);
        $this->actingAs($op)->post('/oee/admin/banco/sincronizar')->assertForbidden();
        $this->assertSame(0, Sincronizacao::count());
    }

    public function test_comando_sincronizar(): void
    {
        $this->artisan('protheus:sincronizar')->expectsOutputToContain('3 lidos, 2 novos')->assertSuccessful();
        $this->artisan('protheus:sincronizar centros_custo --agendado')->assertSuccessful();
        $this->artisan('protheus:sincronizar inexistente')->assertFailed();

        $this->assertSame([...array_fill(0, count(config('protheus.sincronizacoes')), 'comando'), 'agendado'], Sincronizacao::orderBy('id')->pluck('disparo')->all());
    }
}
