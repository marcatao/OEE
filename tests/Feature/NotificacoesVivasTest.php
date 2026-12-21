<?php

namespace Tests\Feature;

use App\Models\Sugestoes\Sugestao;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Sino e lâmpada (pedido do usuário em 21/12/2026): mais novas em cima, data e hora de cada aviso, quem gerou (foto ou
 * iniciais) e o contador de pendentes no ícone de ideias.
 */
class NotificacoesVivasTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $nome, array $perfis = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome).' Souza', 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function sugestao(Usuario $autor, string $titulo, string $quando): Sugestao
    {
        Carbon::setTestNow(Carbon::parse($quando, 'UTC'));
        $this->actingAs($autor)->post('/oee/sugestoes', ['tipo' => 'sugestao', 'titulo' => $titulo, 'descricao' => 'Detalhe.'])
            ->assertSessionHasNoErrors();

        return Sugestao::where('titulo', $titulo)->firstOrFail();
    }

    public function test_mais_novas_em_cima_com_data_hora_e_quem_gerou(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $antiga = $this->sugestao($ana, 'Ideia de ontem', '2026-12-20 13:05:00');
        $nova = $this->sugestao($ana, 'Ideia de hoje', '2026-12-21 17:42:00');

        $itens = $this->actingAs($ti)->getJson(route('notificacoes'))->assertOk()->json('itens');
        $this->assertSame(['sugestao-'.$nova->id, 'sugestao-'.$antiga->id], array_column($itens, 'id'));
        // Data e hora no fuso local (UTC-3), quem gerou e o selinho do tipo.
        $this->assertSame('21/12/2026 14:42', $itens[0]['quando_texto']);
        $this->assertSame('20/12/2026 10:05', $itens[1]['quando_texto']);
        $this->assertSame(['nome' => 'Ana Souza', 'iniciais' => $ana->iniciais(), 'foto' => null], $itens[0]['pessoa']);
        $this->assertSame('💡', $itens[0]['selo']);

        // A página mostra a mesma ordem, com a hora e as iniciais de quem gerou.
        $this->get('/oee/integra')->assertOk()->assertSeeInOrder(['Ideia de hoje', '21/12/2026 às 14:42', 'Ideia de ontem'])
            ->assertSee('notificacao-avatar', false);
    }

    public function test_lampada_conta_as_sugestoes_pendentes_mesmo_depois_de_dispensar_o_sino(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $s = $this->sugestao($ana, 'Melhorar o refeitório', '2026-12-21 12:00:00');

        $this->actingAs($ti)->get('/oee/integra')->assertOk()->assertSee('data-ideias-contador', false)
            ->assertSee('Sugestões e melhorias (1 pendente)');
        $this->postJson(route('notificacoes.dispensar'), ['id' => 'sugestao-'.$s->id])->assertOk()
            ->assertJsonPath('total', 0)->assertJsonPath('sugestoes', 1);

        // Quem não gerencia e não tem resposta pendente: lâmpada sem número.
        $this->actingAs($ana)->getJson(route('notificacoes'))->assertJsonPath('sugestoes', 0);
    }
}
