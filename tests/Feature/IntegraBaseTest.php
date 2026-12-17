<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Integra\Comentario;
use App\Models\Integra\ComentarioPortal;
use App\Models\Integra\Curtida;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Integra\Tag;
use App\Models\Integra\TagDesativada;
use App\Models\Integra\Visualizacao;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integra (fase 1, base): tabelas REP001–REP005 e REP001_ com os mesmos campos da Intranet 4, tabelas do portal e a regra
 * única de acesso (quem vê, quem publica, quem modera).
 */
class IntegraBaseTest extends TestCase
{
    use RefreshDatabase;

    private AcessoIntegra $acesso;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00', 'UTC'));
        $this->acesso = new AcessoIntegra;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => $nome, 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    private function grupo(string $nome, array $membros, bool $ativo = true): Grupo
    {
        $g = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => $nome, 'ativo' => $ativo]);
        $g->usuarios()->attach(array_map(fn (Usuario $u) => $u->id, $membros));

        return $g;
    }

    /** @param  list<int|null>  $grupos  null = Todos */
    private function postagem(Usuario $autor, array $grupos, int $status = Postagem::PUBLICADA, ?string $publicarEm = null): Postagem
    {
        $p = Postagem::create(['AUTOR' => $autor->id, 'MENSAGEM' => '<p>Olá</p>', 'STATUS' => $status,
            'DT_POST' => now(), 'DT_DESTAQUE' => now()]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'publicar_em' => $publicarEm]);
        foreach ($grupos as $g) {
            PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => $g]);
        }

        return $p->fresh();
    }

    public function test_tabelas_tem_os_campos_da_intranet(): void
    {
        $campos = [
            'REP001' => ['ID_POST', 'AUTOR', 'MENSAGEM', 'TAG', 'ID_GRUPO', 'STATUS', 'DT_POST', 'DT_DESTAQUE'],
            'REP001_' => ['ID_POST', 'ID_GRUPO'],
            'REP002' => ['ID_TAG', 'NOME_TAG', 'DN_USUARIO'],
            'REP003' => ['ID_CURTIDA', 'ID_POST', 'ID_FUNC', 'DT_CURTIU'],
            'REP004' => ['ID_COMENTARIO', 'ID_POST', 'ID_FUNC', 'DN_COMENTARIO', 'DT_COMENTARIO'],
            'REP005' => ['ID_VISUALIZACAO', 'ID_POST', 'ID_FUNC', 'DT_VISUALIZACAO'],
        ];
        foreach ($campos as $tabela => $colunas) {
            $this->assertEqualsCanonicalizing($colunas, Schema::getColumnListing($tabela), "Campos da {$tabela}");
        }
        foreach (['integra_postagens', 'integra_publicos', 'integra_de_para_grupos', 'integra_tags_desativadas',
            'integra_comentarios', 'integra_eventos', 'integra_imagens', 'integra_importacoes'] as $tabela) {
            $this->assertTrue(Schema::hasTable($tabela), $tabela);
        }
    }

    public function test_relacoes_e_contagens(): void
    {
        $autor = $this->usuario('autor');
        $tag = Tag::create(['NOME_TAG' => 'Comunicado', 'DN_USUARIO' => $autor->id]);
        $p = $this->postagem($autor, [null]);
        $p->update(['TAG' => $tag->ID_TAG]);
        Curtida::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $autor->id, 'DT_CURTIU' => now()]);
        $c1 = Comentario::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $autor->id, 'DN_COMENTARIO' => 'Oi', 'DT_COMENTARIO' => now()]);
        Comentario::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $autor->id, 'DN_COMENTARIO' => 'Tchau', 'DT_COMENTARIO' => now()]);
        ComentarioPortal::create(['id_comentario' => $c1->ID_COMENTARIO, 'excluido_em' => now(), 'excluido_por_id' => $autor->id]);
        Visualizacao::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $autor->id, 'DT_VISUALIZACAO' => now()]);

        $p = $p->fresh();
        $this->assertSame('Comunicado', $p->tag->NOME_TAG);
        $this->assertSame($autor->id, $p->autor->id);
        $this->assertSame(1, $p->curtidas()->count());
        $this->assertSame(2, $p->comentarios()->count());
        $this->assertSame(1, $p->comentarios()->visiveis()->count(), 'Comentário excluído fica escondido, não apagado.');
        $this->assertSame(1, $p->visualizacoes()->count());

        TagDesativada::create(['id_tag' => $tag->ID_TAG, 'desativada_em' => now()]);
        $this->assertSame(0, Tag::query()->ativas()->count());
        $this->assertSame('Comunicado', $p->fresh()->tag->NOME_TAG, 'A postagem antiga continua com a tag desativada.');
    }

    public function test_todo_usuario_ativo_ve_o_mural_mesmo_sem_perfil(): void
    {
        $semPerfil = $this->usuario('semperfil');
        $this->assertTrue($semPerfil->pode('integra'));
        $this->assertFalse($semPerfil->pode('integra_publicar'));
        $this->assertFalse($semPerfil->pode('timeline'), 'O resto do portal continua fechado sem perfil.');

        $semPerfil->forceFill(['ativo' => false])->save();
        $this->assertFalse($semPerfil->fresh()->pode('integra'), 'Bloqueado não vê nada.');
    }

    public function test_moderar_e_restrita_e_publicar_vem_do_grupo_ou_direto(): void
    {
        $adminArea = $this->usuario('adminproducao', ['admin_producao']);
        // 17/12/2026 (Gestão de RH separada por tela): o "*" dos administradores não cobre publicar nem moderar; moderar
        // exige o perfil Gestão do Integra (nem o Administrador de Tecnologia modera sem ele).
        $this->assertFalse($adminArea->pode('integra_publicar'), 'Publicar é restrita: o * não cobre.');
        $this->assertFalse($adminArea->pode('integra_moderar'), 'Moderar é restrita: o * não cobre.');
        $this->assertTrue($this->usuario('ti', ['admin_tecnologia'])->pode('integra_publicar'));
        $this->assertFalse($this->usuario('ti2', ['admin_tecnologia'])->pode('integra_moderar'));
        $this->assertTrue($this->usuario('ti3', ['admin_tecnologia', 'rh_integra'])->pode('integra_moderar'));
        $this->assertFalse($this->usuario('direto', ['operador'], ['integra_moderar'])->pode('integra_moderar'), 'Direto sem o perfil não modera.');

        $rh = $this->usuario('rh', ['operador']);
        $g = $this->grupo('Comunicação', [$rh]);
        $g->definirPermissoes(['integra_publicar']);
        $this->assertTrue($rh->fresh()->pode('integra_publicar'));
    }

    public function test_mural_mostra_so_o_publico_de_cada_um(): void
    {
        $autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $ana = $this->usuario('ana');
        $beto = $this->usuario('beto');
        $producao = $this->grupo('Produção', [$ana]);
        $inativo = $this->grupo('Antigo', [$beto], ativo: false);

        $todos = $this->postagem($autor, [null]);
        $soProducao = $this->postagem($autor, [$producao->id]);
        $soInativo = $this->postagem($autor, [$inativo->id]);
        $semPublico = $this->postagem($autor, []);
        $rascunho = $this->postagem($autor, [null], Postagem::RASCUNHO);
        $agendada = $this->postagem($autor, [null], Postagem::PUBLICADA, '2026-12-05 12:00:00');
        $excluida = $this->postagem($autor, [null], Postagem::EXCLUIDA);

        $ids = fn (Usuario $u) => $this->acesso->visiveis($u)->orderBy('ID_POST')->pluck('ID_POST')->map(fn ($i) => (int) $i)->all();

        $this->assertSame([$todos->ID_POST, $soProducao->ID_POST], $ids($ana));
        $this->assertSame([$todos->ID_POST], $ids($beto), 'Grupo inativo não dá acesso.');
        $this->assertSame([$todos->ID_POST, $soProducao->ID_POST, $soInativo->ID_POST, $semPublico->ID_POST,
            $rascunho->ID_POST, $agendada->ID_POST], $ids($autor), 'O autor vê as suas (rascunho e agendada), nunca a excluída.');
        $this->assertNotContains($excluida->ID_POST, $ids($this->usuario('ti', ['admin_tecnologia'])));

        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:01', 'UTC'));
        $this->assertContains($agendada->ID_POST, $ids($beto), 'Agendada entra no ar na data marcada.');
    }

    public function test_moderador_ve_todas_as_publicadas_mas_nao_os_rascunhos_dos_outros(): void
    {
        $autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $moderador = $this->usuario('moderador', ['operador', 'rh_integra'], ['integra_moderar']);
        $semPublico = $this->postagem($autor, []);
        $rascunho = $this->postagem($autor, [null], Postagem::RASCUNHO);

        $ids = $this->acesso->visiveis($moderador)->pluck('ID_POST')->map(fn ($i) => (int) $i)->all();
        $this->assertContains($semPublico->ID_POST, $ids);
        $this->assertNotContains($rascunho->ID_POST, $ids);
    }

    public function test_quem_edita_exclui_e_fixa(): void
    {
        $autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $colega = $this->usuario('colega', ['operador'], ['integra_publicar']);
        $leitor = $this->usuario('leitor');
        $moderador = $this->usuario('moderador', ['operador', 'rh_integra'], ['integra_moderar']);
        $p = $this->postagem($autor, [null]);

        $this->assertTrue($this->acesso->podeEditar($autor, $p));
        $this->assertFalse($this->acesso->podeEditar($colega, $p), 'Publicador não mexe na postagem dos outros.');
        $this->assertFalse($this->acesso->podeExcluir($leitor, $p));
        $this->assertTrue($this->acesso->podeExcluir($moderador, $p));
        $this->assertFalse($this->acesso->podeFixar($autor, $p));
        $this->assertTrue($this->acesso->podeFixar($moderador, $p));
        $this->assertTrue($this->acesso->podeInteragir($leitor, $p));

        // Autor que perdeu a permissão de publicar não edita mais.
        $autor->definirPermissoesDiretas([]);
        $this->assertFalse($this->acesso->podeEditar($autor->fresh(), $p));

        $p->update(['STATUS' => Postagem::EXCLUIDA]);
        $this->assertFalse($this->acesso->podeEditar($moderador, $p->fresh()));
        $this->assertFalse($this->acesso->podeVer($moderador, $p->fresh()));
    }

    public function test_comentario_so_quem_escreveu_ou_o_moderador_exclui(): void
    {
        $autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $ana = $this->usuario('ana');
        $beto = $this->usuario('beto');
        $moderador = $this->usuario('moderador', ['operador', 'rh_integra'], ['integra_moderar']);
        $p = $this->postagem($autor, [null]);
        $c = Comentario::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $ana->id, 'DN_COMENTARIO' => 'Legal', 'DT_COMENTARIO' => now()]);

        $this->assertTrue($this->acesso->podeExcluirComentario($ana, $c));
        $this->assertFalse($this->acesso->podeExcluirComentario($beto, $c));
        $this->assertTrue($this->acesso->podeExcluirComentario($moderador, $c));
    }
}
