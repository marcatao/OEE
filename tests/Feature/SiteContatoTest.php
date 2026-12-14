<?php

namespace Tests\Feature;

use App\Models\Site\ContatoSite;
use App\Services\Site\ProtecaoFormulario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Site público › formulário de contato (dez/2026): perfil de quem escreve e base de leads (site_contatos).
 */
class SiteContatoTest extends TestCase
{
    use RefreshDatabase;

    private function dados(array $extra = []): array
    {
        return array_merge([
            'perfil' => 'lojista', 'nome' => 'Maria Teste', 'email' => 'Maria@Exemplo.com', 'telefone' => '11 99999-0000',
            'cidade' => 'São Bernardo do Campo', 'assunto' => 'Especificações do produto / Onde comprar',
            'mensagem' => 'Quero revender a linha Murano.', 'lgpd' => '1', 'pagina' => '/contato/', 'website' => '',
            // Token do envio (ProtecaoFormulario): começou a preencher há 10 s.
            'token' => app(ProtecaoFormulario::class)->token(time() - 10),
        ], $extra);
    }

    public function test_mensagem_vai_para_a_base_de_leads(): void
    {
        $this->post('/contato/enviar', $this->dados())->assertOk()->assertJson(['ok' => true]);

        $c = ContatoSite::sole();
        $this->assertSame('lojista', $c->perfil);
        $this->assertSame('maria@exemplo.com', $c->email);
        $this->assertSame('/contato/', $c->pagina);
        $this->assertNotNull($c->criado_em);
        // O assunto escolhido (texto) é ligado ao cadastro do Webmaster e a mensagem entra no atendimento.
        $this->assertNotNull($c->assunto_id);
        $this->assertSame('novo', $c->situacao);
    }

    public function test_campos_obrigatorios_e_perfil_valido(): void
    {
        $r = $this->post('/contato/enviar', $this->dados(['perfil' => 'outro', 'nome' => '', 'lgpd' => '']))
            ->assertStatus(422);
        $this->assertContains('Escolha o seu perfil.', $r->json('itens'));
        $this->assertContains('Informe o seu nome.', $r->json('itens'));
        $this->assertContains('Aceite a política de privacidade.', $r->json('itens'));
        $this->assertSame(0, ContatoSite::count());
    }

    public function test_robo_no_campo_escondido_nao_grava(): void
    {
        $this->post('/contato/enviar', $this->dados(['website' => 'http://spam']))->assertOk();
        $this->assertSame(0, ContatoSite::count());
    }

    public function test_pagina_de_fora_nao_e_gravada_e_limite_por_ip(): void
    {
        $this->post('/contato/enviar', $this->dados(['pagina' => 'https://golpe.example/']))->assertOk();
        $this->assertNull(ContatoSite::sole()->pagina);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/contato/enviar', $this->dados())->assertOk();
        }
        $this->post('/contato/enviar', $this->dados())->assertStatus(429);
    }

    public function test_formulario_tem_o_perfil_em_todas_as_paginas(): void
    {
        $html = (string) file_get_contents(resource_path('site/contato/index.html'));
        foreach (ContatoSite::PERFIS as $valor => $texto) {
            $this->assertStringContainsString('<option value="'.$valor.'">'.$texto.'</option>', $html);
        }
    }
}
