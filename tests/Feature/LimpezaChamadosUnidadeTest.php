<?php

namespace Tests\Feature;

use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Manutencao\LimpezaChamadosUnidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * `os:limpar-unidade` (pedido do usuário em 11/12/2026): apaga todas as SS e OS da Tecnologia com o que depende delas
 * e não toca em Manutenção nem Ferramentaria.
 */
class LimpezaChamadosUnidadeTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->usuario = Usuario::create(['entra_oid' => 'oid-ana', 'nome' => 'Ana', 'email' => 'ana@empresa.com']);
    }

    /** SS + OS da unidade com interação, anexos, histórico, assinatura e recusa. */
    private function chamado(string $unidade): array
    {
        $area = AreaExecutante::create(['codigo' => strtoupper(substr($unidade, 0, 3)), 'nome' => "Área {$unidade}", 'unidade' => $unidade]);
        $base = ['tipo' => 'corretiva', 'prioridade' => 'baixa', 'solicitante_id' => $this->usuario->id, 'descricao' => 'x',
            'unidade' => $unidade, 'area_executante_id' => $area->id, 'titulo' => "Chamado {$unidade}"];
        $ss = SolicitacaoServico::create($base + ['status' => 'aprovada']);
        $os = OrdemServico::create($base + ['status' => 'concluida', 'solicitacao_id' => $ss->id]);
        $interacao = DB::table('os_interacoes')->insertGetId(['ordem_servico_id' => $os->id, 'usuario_id' => $this->usuario->id, 'texto' => 'oi']);
        Storage::disk('local')->put("ss-anexos/{$ss->id}/foto.jpg", 'jpg');
        Storage::disk('local')->put("os-anexos/{$os->id}/doc.pdf", 'pdf');
        DB::table('os_interacao_anexos')->insert(['interacao_id' => $interacao, 'nome' => 'doc.pdf', 'caminho' => "os-anexos/{$os->id}/doc.pdf", 'tamanho' => 3]);
        DB::table('ss_anexos')->insert(['solicitacao_id' => $ss->id, 'nome' => 'foto.jpg', 'caminho' => "ss-anexos/{$ss->id}/foto.jpg", 'tamanho' => 3]);
        DB::table('os_historico')->insert(['ordem_servico_id' => $os->id, 'acao' => 'concluida']);
        DB::table('os_historico')->insert(['solicitacao_id' => $ss->id, 'acao' => 'aberta']);
        DB::table('os_assinaturas')->insert(['ordem_servico_id' => $os->id, 'avaliacao' => 'boa', 'imagem_png' => 'x']);
        DB::table('os_recusas_aplicativo')->insert(['solicitacao_id' => $ss->id, 'usuario_id' => $this->usuario->id]);
        $sm = DB::table('solicitacoes_material')->insertGetId(['unidade' => $unidade, 'solicitante_id' => $this->usuario->id, 'status' => 'pendente']);
        DB::table('pedidos_compra')->insert(['unidade' => $unidade, 'centro_custo_origem' => '1', 'centro_custo_destino' => '1', 'ordem_servico_id' => $os->id]);
        DB::table('pedidos_compra')->insert(['unidade' => $unidade, 'centro_custo_origem' => '1', 'centro_custo_destino' => '1', 'solicitacao_material_id' => $sm]);

        return [$ss, $os];
    }

    public function test_apaga_so_a_tecnologia_e_mantem_as_outras_unidades(): void
    {
        [$ssTi, $osTi] = $this->chamado('tecnologia');
        [$ssMan, $osMan] = $this->chamado('manutencao');
        [$ssFer, $osFer] = $this->chamado('ferramentaria');
        $ssTiPendente = SolicitacaoServico::create(['tipo' => 'corretiva', 'prioridade' => 'alta', 'status' => 'pendente', 'unidade' => 'tecnologia',
            'solicitante_id' => $this->usuario->id, 'descricao' => 'y', 'titulo' => 'Pendente TI', 'area_executante_id' => $osTi->area_executante_id]);

        // Simulação: conta e não apaga nada.
        $this->artisan('os:limpar-unidade')->expectsOutputToContain('Nada foi apagado')->assertExitCode(0);
        $this->assertSame(4, DB::table('solicitacoes_servico')->count());
        $plano = collect((new LimpezaChamadosUnidade)->plano())->keyBy(fn ($l) => $l['tabela'].'|'.$l['rotulo']);
        $this->assertSame(2, $plano->first(fn ($l) => $l['tabela'] === 'solicitacoes_servico')['quantidade']);
        $this->assertSame(1, $plano->first(fn ($l) => $l['tabela'] === 'ordens_servico')['quantidade']);

        // Recusa outra unidade.
        $this->artisan('os:limpar-unidade manutencao --confirmar')->assertExitCode(1);

        $this->artisan('os:limpar-unidade --confirmar')
            ->expectsConfirmation('Apagar DEFINITIVAMENTE todas as SS e OS da unidade tecnologia? Não dá para desfazer.', 'yes')
            ->expectsOutputToContain('Arquivos de anexos apagados: 2')->assertExitCode(0);

        // Tecnologia: nada sobrou.
        $this->assertDatabaseMissing('solicitacoes_servico', ['id' => $ssTi->id]);
        $this->assertDatabaseMissing('solicitacoes_servico', ['id' => $ssTiPendente->id]);
        $this->assertDatabaseMissing('ordens_servico', ['id' => $osTi->id]);
        $this->assertSame(0, DB::table('os_interacoes')->where('ordem_servico_id', $osTi->id)->count());
        $this->assertSame(0, DB::table('os_historico')->where('ordem_servico_id', $osTi->id)->orWhere('solicitacao_id', $ssTi->id)->count());
        $this->assertSame(0, DB::table('solicitacoes_material')->where('unidade', 'tecnologia')->count());
        $this->assertSame(0, DB::table('pedidos_compra')->where('unidade', 'tecnologia')->count());
        Storage::disk('local')->assertMissing("ss-anexos/{$ssTi->id}/foto.jpg");
        Storage::disk('local')->assertMissing("os-anexos/{$osTi->id}/doc.pdf");

        // Manutenção e Ferramentaria: intactas.
        foreach ([[$ssMan, $osMan], [$ssFer, $osFer]] as [$ss, $os]) {
            $this->assertDatabaseHas('solicitacoes_servico', ['id' => $ss->id]);
            $this->assertDatabaseHas('ordens_servico', ['id' => $os->id]);
            $this->assertSame(1, DB::table('os_interacoes')->where('ordem_servico_id', $os->id)->count());
            $this->assertSame(1, DB::table('os_interacao_anexos')->where('caminho', "os-anexos/{$os->id}/doc.pdf")->count());
            $this->assertSame(1, DB::table('ss_anexos')->where('solicitacao_id', $ss->id)->count());
            $this->assertSame(2, DB::table('os_historico')->where('ordem_servico_id', $os->id)->orWhere('solicitacao_id', $ss->id)->count());
            $this->assertSame(1, DB::table('os_assinaturas')->where('ordem_servico_id', $os->id)->count());
            $this->assertSame(1, DB::table('os_recusas_aplicativo')->where('solicitacao_id', $ss->id)->count());
            Storage::disk('local')->assertExists("ss-anexos/{$ss->id}/foto.jpg");
            Storage::disk('local')->assertExists("os-anexos/{$os->id}/doc.pdf");
        }
        $this->assertSame(2, DB::table('solicitacoes_material')->count());
        $this->assertSame(4, DB::table('pedidos_compra')->count());
        $this->assertSame(1, AreaExecutante::where('unidade', 'tecnologia')->count()); // cadastro fica
    }

    public function test_ss_de_ti_com_os_de_outra_unidade_fica(): void
    {
        [$ssTi] = $this->chamado('tecnologia');
        $os = OrdemServico::where('solicitacao_id', $ssTi->id)->first();
        $os->forceFill(['unidade' => 'manutencao'])->saveQuietly();

        $limpeza = new LimpezaChamadosUnidade;
        $this->assertSame(1, $limpeza->ssMantidas());
        $limpeza->executar();

        $this->assertDatabaseHas('solicitacoes_servico', ['id' => $ssTi->id]);
        $this->assertDatabaseHas('ordens_servico', ['id' => $os->id]);
    }

    public function test_so_aceita_tecnologia(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LimpezaChamadosUnidade('manutencao');
    }
}
