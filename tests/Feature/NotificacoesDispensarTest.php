<?php

namespace Tests\Feature;

use App\Models\Notificacoes\NotificacaoDispensada;
use App\Models\Sugestoes\Sugestao;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sino: "X" para excluir e abrir o item tiram a notificação da lista do usuário, gravado por pessoa (pedido do usuário
 * em 15/12/2026).
 */
class NotificacoesDispensarTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $nome, array $perfis = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome).' Silva', 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** @return list<string> */
    private function ids(Usuario $u): array
    {
        return array_column($this->actingAs($u)->getJson(route('notificacoes'))->assertOk()->json('itens'), 'id');
    }

    private function sugestao(Usuario $autor, string $titulo): Sugestao
    {
        $this->actingAs($autor)->post('/oee/sugestoes', ['tipo' => 'sugestao', 'titulo' => $titulo, 'descricao' => 'Detalhe.'])
            ->assertSessionHasNoErrors();

        return Sugestao::where('titulo', $titulo)->firstOrFail();
    }

    public function test_excluir_pelo_x_tira_so_daquele_usuario_e_nao_volta(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $tania = $this->usuario('tania', ['admin_tecnologia']);
        $a = $this->sugestao($ana, 'Primeira ideia');
        $b = $this->sugestao($ana, 'Segunda ideia');

        $this->assertEqualsCanonicalizing(['sugestao-'.$a->id, 'sugestao-'.$b->id], $this->ids($ti));

        // O "X" devolve a lista já sem o item (o contador do sino usa o total).
        $this->actingAs($ti)->postJson(route('notificacoes.dispensar'), ['id' => 'sugestao-'.$a->id, 'motivo' => 'excluida'])
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('itens.0.id', 'sugestao-'.$b->id);
        $this->assertSame(['sugestao-'.$b->id], $this->ids($ti));
        $this->assertSame('excluida', NotificacaoDispensada::firstOrFail()->motivo);

        // Repetir não duplica; a outra pessoa continua vendo as duas.
        $this->actingAs($ti)->postJson(route('notificacoes.dispensar'), ['id' => 'sugestao-'.$a->id])->assertOk();
        $this->assertSame(1, NotificacaoDispensada::count());
        $this->assertCount(2, $this->ids($tania));

        // A página também já desenha a lista sem o item, com o "X" acessível nos que ficaram.
        $this->actingAs($ti)->get('/oee/integra')->assertOk()
            ->assertSee('data-notificacao-id="sugestao-'.$b->id.'"', false)
            ->assertDontSee('data-notificacao-id="sugestao-'.$a->id.'"', false)
            ->assertSee('aria-label="Excluir a notificação: Nova sugestão"', false);
    }

    public function test_abrir_o_item_tira_da_lista_e_item_que_muda_volta(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $s = $this->sugestao($ana, 'Ideia para abrir');

        $this->actingAs($ti)->postJson(route('notificacoes.dispensar'), ['id' => 'sugestao-'.$s->id, 'motivo' => 'aberta'])
            ->assertOk()->assertExactJson(['total' => 0, 'itens' => [], 'sugestoes' => 1]);
        $this->assertSame('aberta', NotificacaoDispensada::firstOrFail()->motivo);
        $this->assertSame([], $this->ids($ti));

        // A resposta para a autora é um item NOVO (outro id): aparece mesmo com o anterior dispensado.
        $this->actingAs($ti)->patch(route('sugestoes.responder', $s), ['situacao' => 'planejada', 'resposta' => 'Vamos fazer.']);
        $aviso = 'sugestao-resp-'.$s->id.'-'.$s->fresh()->respondido_em->timestamp;
        $this->actingAs($ana)->postJson(route('notificacoes.dispensar'), ['id' => 'sugestao-'.$s->id])->assertOk();
        $this->assertContains($aviso, $this->ids($ana));
    }

    public function test_dispensar_exige_login_e_valida(): void
    {
        $this->postJson(route('notificacoes.dispensar'), ['id' => 'x'])->assertUnauthorized();

        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $this->actingAs($ti)->postJson(route('notificacoes.dispensar'), [])->assertUnprocessable()->assertJsonValidationErrors('id');
        $this->actingAs($ti)->postJson(route('notificacoes.dispensar'), ['id' => 'a', 'motivo' => 'outro'])->assertJsonValidationErrors('motivo');
    }
}
