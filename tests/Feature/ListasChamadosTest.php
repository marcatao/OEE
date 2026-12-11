<?php

namespace Tests\Feature;

use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Listas de OS e SS em painel (pedido do usuário em 04/12/2026): colunas compactas (Nº, título, solicitante com foto e
 * cartão, máquina, área, há quanto tempo, prioridade, situação abreviada), linha clicável, ordenação pelos títulos e
 * abas de unidade com a padrão gravada.
 */
class ListasChamadosTest extends TestCase
{
    use RefreshDatabase;

    private AreaExecutante $mecanica;

    private AreaExecutante $ti;

    protected function setUp(): void
    {
        parent::setUp();
        AcessoOs::limparCache();
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
    }

    private function usuario(array $perfis, string $email, array $extra = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email] + $extra);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    public function test_lista_de_os_em_painel(): void
    {
        $ana = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com', ['departamento' => 'Injeção', 'cargo' => 'Supervisora']);
        $base = ['tipo' => 'corretiva', 'solicitante_id' => $ana->id, 'area_executante_id' => $this->mecanica->id, 'unidade' => 'manutencao'];
        $alta = OrdemServico::create($base + ['prioridade' => 'alta', 'status' => 'concluida', 'titulo' => 'Bomba vazando', 'descricao' => 'x']);
        $baixa = OrdemServico::create($base + ['prioridade' => 'baixa', 'status' => 'aberta', 'titulo' => 'Aperto de parafuso', 'descricao' => 'y']);
        $baixa->forceFill(['criado_em' => now()->subDays(3)])->saveQuietly();
        $ti = OrdemServico::create(['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'tipo' => 'corretiva', 'prioridade' => 'baixa',
            'status' => 'aberta', 'titulo' => 'Servidor lento', 'descricao' => 'z']);

        $adm = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm@empresa.com');
        $html = $this->actingAs($adm)->get('/oee/ordens-de-servico/ordens')->assertOk();
        // Sem Tipo e Horas; situação abreviada; linha clicável; solicitante com setor e cartão; tempo relativo.
        $html->assertDontSee('<th>Tipo</th>', false)->assertDontSee('>Horas<', false)
            ->assertSee('Ag. avaliação')->assertSee('data-href="'.route('os.ordens.show', $alta).'"', false)
            ->assertSee('popovertarget="os-sol-'.$alta->id.'"', false)->assertSee('Injeção')->assertSee('Supervisora')
            ->assertSee('há 3 d')->assertSeeInOrder(['Bomba vazando', 'Aperto de parafuso']); // fila: alta primeiro

        // Ordenar pelos títulos.
        $this->get('/oee/ordens-de-servico/ordens?ordenar=titulo&direcao=asc')->assertSeeInOrder(['Aperto de parafuso', 'Bomba vazando', 'Servidor lento']);
        $this->get('/oee/ordens-de-servico/ordens?ordenar=titulo&direcao=desc')->assertSeeInOrder(['Servidor lento', 'Bomba vazando', 'Aperto de parafuso']);
        $this->get('/oee/ordens-de-servico/ordens?ordenar=emitida&direcao=asc')->assertSeeInOrder(['Aperto de parafuso', 'Bomba vazando']);
        foreach (['numero', 'solicitante', 'maquina', 'area', 'prioridade', 'situacao', 'xyz'] as $col) {
            $this->get("/oee/ordens-de-servico/ordens?ordenar={$col}&direcao=desc")->assertOk();
        }

        // Unidade padrão: grava e passa a abrir nela; "todas" volta a mostrar tudo.
        $this->get('/oee/ordens-de-servico/ordens')->assertSee('Servidor lento');
        $this->post('/oee/ordens-de-servico/ordens/unidade-padrao', ['unidade' => 'tecnologia'])->assertRedirect();
        $this->get('/oee/ordens-de-servico/ordens')->assertSee('Servidor lento')->assertDontSee('Bomba vazando')->assertSee('(padrão)');
        $this->get('/oee/ordens-de-servico/ordens?unidade=todas')->assertSee('Bomba vazando')->assertSee('Usar Todas como padrão');
        $this->post('/oee/ordens-de-servico/ordens/unidade-padrao', ['unidade' => 'ferramentaria'])->assertSessionHasErrors('unidade'); // não é dele
    }

    public function test_lista_de_ss_em_painel(): void
    {
        $ana = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'ana@empresa.com', ['departamento' => 'Injeção']);
        $base = ['tipo' => 'corretiva', 'prioridade' => 'baixa', 'status' => 'pendente', 'solicitante_id' => $ana->id, 'descricao' => 'x'];
        $s1 = SolicitacaoServico::create($base + ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'titulo' => 'Ar não gela']);
        $s2 = SolicitacaoServico::create($base + ['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'titulo' => 'Impressora']);

        $adm = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee('Ag. análise')
            ->assertSee('data-href="'.route('os.solicitacoes.show', $s1).'"', false)->assertSee('popovertarget="ss-sol-'.$s1->id.'"', false)
            ->assertSee('Ar não gela')->assertSee('Impressora');
        $linha = fn ($ss) => 'popovertarget="ss-sol-'.$ss->id.'"'; // o sino do topo também lista as SS pendentes
        $this->get('/oee/ordens-de-servico/solicitacoes?ordenar=titulo&direcao=asc')->assertSeeInOrder([$linha($s1), $linha($s2)], false);
        $this->get('/oee/ordens-de-servico/solicitacoes?ordenar=titulo&direcao=desc')->assertSeeInOrder([$linha($s2), $linha($s1)], false);
        $this->get('/oee/ordens-de-servico/solicitacoes?busca=impress')->assertSee($linha($s2), false)->assertDontSee($linha($s1), false);
        $this->post('/oee/ordens-de-servico/solicitacoes/unidade-padrao', ['unidade' => 'manutencao'])->assertRedirect();
        $this->get('/oee/ordens-de-servico/solicitacoes')->assertSee($linha($s1), false)->assertDontSee($linha($s2), false);
    }
}
