<?php

use App\Http\Controllers\Admin\AplicativoController;
use App\Http\Controllers\Admin\BancoController;
use App\Http\Controllers\Admin\CalendarioController;
use App\Http\Controllers\Admin\CentroCustoController;
use App\Http\Controllers\Admin\ControleApisController;
use App\Http\Controllers\Admin\DispositivoIotController;
use App\Http\Controllers\Admin\EstruturaController;
use App\Http\Controllers\Admin\ImportacaoBibliotecaController;
use App\Http\Controllers\Admin\ImportacaoIntegraController;
use App\Http\Controllers\Admin\ImportacaoPortariaController;
use App\Http\Controllers\Admin\LegendaController;
use App\Http\Controllers\Admin\MaquinaController;
use App\Http\Controllers\Admin\MonitorApisController;
use App\Http\Controllers\Admin\SincronizacaoEntraController;
use App\Http\Controllers\Admin\SmtpController;
use App\Http\Controllers\Admin\TeamsController;
use App\Http\Controllers\AniversariantesController;
use App\Http\Controllers\Aplicativo\LoginAplicativoController;
use App\Http\Controllers\ApontamentoEstadoController;
use App\Http\Controllers\ApontamentoProducaoController;
use App\Http\Controllers\AssistenteController;
use App\Http\Controllers\AutenticacaoController;
use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\BibliotecaGestaoController;
use App\Http\Controllers\BoasVindasController;
use App\Http\Controllers\Cadastros\AcessoController;
use App\Http\Controllers\Cadastros\AcessoPaginaController;
use App\Http\Controllers\Cadastros\AuditoriaAcessosController;
use App\Http\Controllers\Cadastros\GrupoController;
use App\Http\Controllers\Cadastros\PainelAcessosController;
use App\Http\Controllers\Cadastros\SessaoController;
use App\Http\Controllers\Cadastros\UsuarioController;
use App\Http\Controllers\CardapioController;
use App\Http\Controllers\Compras\AprovadorCompraController;
use App\Http\Controllers\Compras\PedidoCompraController as PedidoCompraProtheusController;
use App\Http\Controllers\ConsumoMaterialController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmpenhoOpController;
use App\Http\Controllers\EstruturaProdutoController;
use App\Http\Controllers\FaltaProdutoController;
use App\Http\Controllers\Faturamento\EtapaPedidoController;
use App\Http\Controllers\Faturamento\PedidoVendaController;
use App\Http\Controllers\Faturamento\TipoOperacaoPedidoController;
use App\Http\Controllers\FavoritoController;
use App\Http\Controllers\FerramentaController;
use App\Http\Controllers\Ferramentaria\ComponenteKanbanController;
use App\Http\Controllers\Ferramentaria\EtapaFerramentariaController;
use App\Http\Controllers\Ferramentaria\FerramentaMoldeController;
use App\Http\Controllers\Ferramentaria\PainelFerramentariaController;
use App\Http\Controllers\IgualdadeSalarialController;
use App\Http\Controllers\IntegraController;
use App\Http\Controllers\InventarioTi\InventarioTiController;
use App\Http\Controllers\InventarioTi\TermoResponsabilidadeController;
use App\Http\Controllers\Manutencao\ApontamentoHorasController;
use App\Http\Controllers\Manutencao\AtivoManutencaoController;
use App\Http\Controllers\Manutencao\CadastroManutencaoController;
use App\Http\Controllers\Manutencao\ComponenteManutencaoController;
use App\Http\Controllers\Manutencao\ComponenteOsController;
use App\Http\Controllers\Manutencao\EscalonamentoController;
use App\Http\Controllers\Manutencao\EstoqueOsController;
use App\Http\Controllers\Manutencao\IndicadoresController;
use App\Http\Controllers\Manutencao\InteracaoController;
use App\Http\Controllers\Manutencao\LocalManutencaoController;
use App\Http\Controllers\Manutencao\MaterialController;
use App\Http\Controllers\Manutencao\OrdemServicoController;
use App\Http\Controllers\Manutencao\PainelController;
use App\Http\Controllers\Manutencao\PedidoCompraController;
use App\Http\Controllers\Manutencao\PlanoPreventivaController;
use App\Http\Controllers\Manutencao\RelatorioManutencaoController;
use App\Http\Controllers\Manutencao\SolicitacaoController;
use App\Http\Controllers\Manutencao\SolicitacaoMaterialController;
use App\Http\Controllers\Manutencao\TempoRealController;
use App\Http\Controllers\MaoDeObraController;
use App\Http\Controllers\NotificacaoController;
use App\Http\Controllers\OperadorController;
use App\Http\Controllers\OperadorResponsavelController;
use App\Http\Controllers\OrdemProducaoController;
use App\Http\Controllers\PerdaOpController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\Portaria\FornecedoresController as PortariaFornecedoresController;
use App\Http\Controllers\Portaria\FrotaController as PortariaFrotaController;
use App\Http\Controllers\Portaria\GestoresController as PortariaGestoresController;
use App\Http\Controllers\Portaria\NotasFiscaisController as PortariaNotasController;
use App\Http\Controllers\Portaria\RelatoriosPortariaController as PortariaRelatoriosController;
use App\Http\Controllers\Portaria\VisitasController as PortariaVisitasController;
use App\Http\Controllers\ProducaoPorHoraController;
use App\Http\Controllers\PublicacaoIntegraController;
use App\Http\Controllers\RoteiroOperacaoController;
use App\Http\Controllers\SugestaoController;
use App\Http\Controllers\Tecnologia\EstoqueController;
use App\Http\Controllers\Tecnologia\PainelTiController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\Webmaster\ContatoController as WebmasterContatoController;
use App\Http\Controllers\Webmaster\TrabalheConoscoController as WebmasterTrabalheController;
use App\Services\Biblioteca\GestaoBiblioteca;
use Illuminate\Support\Facades\Route;

Route::get('/', [PortalController::class, 'inicio'])->name('inicio');

// Limite por IP alto o bastante para a troca de turno (a fábrica sai por poucos IPs).
Route::controller(AutenticacaoController::class)->prefix('auth')->middleware('throttle:120,1')->group(function () {
    Route::get('login', 'login')->name('login');
    Route::get('callback', 'callback')->name('auth.callback');
    Route::post('logout', 'logout')->name('logout')->middleware('auth');
});

// Login do aplicativo Android pelo portal (o celular abre no navegador; ver LoginAplicativoController).
Route::get('app/entrar', [LoginAplicativoController::class, 'entrar'])->middleware('throttle:30,1')->name('app.entrar');
Route::get('app/entrar/concluir', [LoginAplicativoController::class, 'concluir'])->middleware('auth')->name('app.entrar.concluir');

Route::middleware('auth')->group(function () {
    Route::get('aguardando-liberacao', [PortalController::class, 'aguardando'])->name('aguardando');

    // Meu perfil (qualquer usuário logado, mesmo aguardando liberação)
    Route::get('perfil', [PerfilController::class, 'show'])->name('perfil');
    Route::put('perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::post('perfil/entra', [PerfilController::class, 'sincronizar'])->name('perfil.entra');
    Route::get('usuarios/{usuario}/foto', [PerfilController::class, 'foto'])->name('usuarios.foto');
    // Tour de boas-vindas (12/12/2026): concluir ou pular grava usuarios.boas_vindas_em (qualquer usuário logado).
    Route::post('boas-vindas', [BoasVindasController::class, 'concluir'])->middleware('throttle:20,1')->name('boas-vindas.concluir');

    // Notificações do sino do topo (qualquer usuário logado: quem só tem termo para assinar também recebe).
    Route::get('notificacoes', [NotificacaoController::class, 'index'])->middleware('throttle:30,1')->name('notificacoes');
    // "X" do item ou abrir o lugar dele: tira a notificação do sino só deste usuário (15/12/2026).
    Route::post('notificacoes/dispensar', [NotificacaoController::class, 'dispensar'])->middleware('throttle:60,1')->name('notificacoes.dispensar');

    // Estrela do menu lateral: liga/desliga a tela em "Meus favoritos" (16/12/2026; regra em FavoritosMenu).
    Route::post('favoritos', [FavoritoController::class, 'alternar'])->middleware('throttle:60,1')->name('favoritos.alternar');

    // Produção › Início (o antigo painel da página inicial; a página inicial do portal é o Integra desde 10/12/2026).
    Route::get('producao/inicio', [PortalController::class, 'producao'])
        ->middleware('permissao:'.implode(',', config('oee.permissoes_inicio_producao')))->name('producao.inicio');

    // Integra › Mural (permissão `integra`: todo usuário ATIVO, mesmo sem perfil — oee.permissoes_todos_ativos).
    Route::middleware('permissao:integra')->prefix('integra')->name('integra.')->group(function () {
        Route::get('/', [IntegraController::class, 'index'])->name('index');
        Route::get('postagens/{postagem}', [IntegraController::class, 'show'])->whereNumber('postagem')->name('show');
        Route::post('postagens/{postagem}/curtir', [IntegraController::class, 'curtir'])->whereNumber('postagem')
            ->middleware('throttle:60,1')->name('curtir');
        Route::get('postagens/{postagem}/comentarios', [IntegraController::class, 'comentarios'])->whereNumber('postagem')->name('comentarios');
        Route::post('postagens/{postagem}/comentarios', [IntegraController::class, 'comentar'])->whereNumber('postagem')
            ->middleware('throttle:30,1')->name('comentar');
        Route::delete('comentarios/{comentario}', [IntegraController::class, 'excluirComentario'])->whereNumber('comentario')->name('comentarios.excluir');
        Route::post('visualizacoes', [IntegraController::class, 'visualizacoes'])->middleware('throttle:60,1')->name('visualizacoes');
        Route::get('imagens/{imagem}', [IntegraController::class, 'imagem'])->whereNumber('imagem')->name('imagem');
        // Quem curtiu e quem viu: o autor e os moderadores (conferido no controlador).
        Route::get('postagens/{postagem}/audiencia', [PublicacaoIntegraController::class, 'audiencia'])->whereNumber('postagem')->name('audiencia');

        // Publicação (fase 4): quem publica mexe nas suas; o moderador, em todas as publicadas (AcessoIntegra).
        Route::middleware('permissao:integra_publicar,integra_moderar')->group(function () {
            Route::get('minhas', [PublicacaoIntegraController::class, 'minhas'])->name('minhas');
            Route::post('postagens', [PublicacaoIntegraController::class, 'criar'])->name('criar');
            Route::get('postagens/{postagem}/editar', [PublicacaoIntegraController::class, 'editar'])->whereNumber('postagem')->name('editar');
            Route::post('postagens/{postagem}', [PublicacaoIntegraController::class, 'salvar'])->whereNumber('postagem')
                ->middleware('throttle:120,1')->name('salvar');
            Route::post('postagens/{postagem}/publicar', [PublicacaoIntegraController::class, 'publicar'])->whereNumber('postagem')->name('publicar');
            Route::post('postagens/{postagem}/rascunho', [PublicacaoIntegraController::class, 'voltarParaRascunho'])->whereNumber('postagem')->name('rascunho');
            Route::delete('postagens/{postagem}', [PublicacaoIntegraController::class, 'excluir'])->whereNumber('postagem')->name('excluir');
            Route::post('postagens/{postagem}/imagens', [PublicacaoIntegraController::class, 'imagem'])->whereNumber('postagem')
                ->middleware('throttle:60,1')->name('imagens.enviar');
            Route::post('postagens/{postagem}/previa', [PublicacaoIntegraController::class, 'previa'])->whereNumber('postagem')->name('previa');
            Route::get('publico', [PublicacaoIntegraController::class, 'publico'])->name('publico');
            Route::post('tags', [PublicacaoIntegraController::class, 'criarTag'])->name('tags.criar');
        });
        // Moderação: fixar no topo e manter os assuntos (tags).
        Route::middleware('permissao:integra_moderar')->group(function () {
            Route::post('postagens/{postagem}/fixar', [PublicacaoIntegraController::class, 'fixar'])->whereNumber('postagem')->name('fixar');
            Route::get('tags', [PublicacaoIntegraController::class, 'tags'])->name('tags');
            Route::put('tags/{tag}', [PublicacaoIntegraController::class, 'renomearTag'])->whereNumber('tag')->name('tags.renomear');
            Route::patch('tags/{tag}', [PublicacaoIntegraController::class, 'alternarTag'])->whereNumber('tag')->name('tags.alternar');
        });
    });

    // Cardápio (12/12/2026; permissão `cardapio`: todo usuário ATIVO, mesmo sem perfil). Trocar a imagem, a lista de
    // pedidos e as opções do prato light: Gestão de RH (`cardapio_gerenciar`) ou quem publica no Integra
    // (CardapioSemanal::podeGerenciar).
    Route::middleware('permissao:cardapio')->prefix('cardapio')->name('cardapio.')->group(function () {
        Route::get('/', [CardapioController::class, 'index'])->name('index');
        Route::get('imagens/{cardapio}', [CardapioController::class, 'imagem'])->whereNumber('cardapio')->name('imagem');
        Route::post('light', [CardapioController::class, 'pedir'])->middleware('throttle:30,1')->name('light.pedir');
        Route::delete('light', [CardapioController::class, 'cancelar'])->middleware('throttle:30,1')->name('light.cancelar');
        // Quem gerencia: conferido SÓ no CardapioSemanal::podeGerenciar (403 com o motivo), a mesma regra da tela.
        Route::post('/', [CardapioController::class, 'trocar'])->middleware('throttle:20,1')->name('trocar');
        Route::post('opcoes', [CardapioController::class, 'criarOpcao'])->name('opcoes.criar');
        Route::patch('opcoes/{opcao}', [CardapioController::class, 'alternarOpcao'])->whereNumber('opcao')->name('opcoes.alternar');
        Route::patch('opcoes/{opcao}/dias', [CardapioController::class, 'diasOpcao'])->whereNumber('opcao')->name('opcoes.dias');
        Route::delete('opcoes/{opcao}', [CardapioController::class, 'excluirOpcao'])->whereNumber('opcao')->name('opcoes.excluir');
    });

    // Igualdade salarial (14/12/2026; permissão `igualdade_salarial`: todo usuário ATIVO, mesmo sem perfil): o PDF do
    // Relatório de Transparência e Igualdade Salarial do site, aberto dentro do portal.
    // Recursos humanos › Aniversariantes (16/12/2026): todos veem o mês; a Gestão de RH (conferida no serviço
    // Aniversariantes, `aniversariantes_gerenciar`) envia a planilha e liga as pessoas aos logins.
    Route::middleware('permissao:aniversariantes')->prefix('aniversariantes')->name('aniversariantes.')->group(function () {
        Route::get('/', [AniversariantesController::class, 'index'])->name('index');
        Route::get('foto/{aniversariante}', [AniversariantesController::class, 'foto'])->name('foto');
        Route::post('planilha', [AniversariantesController::class, 'importar'])->name('importar');
        Route::post('publicar-hoje', [AniversariantesController::class, 'publicarHoje'])->name('publicar-hoje');
        Route::post('assinar-conta-intranet', [AniversariantesController::class, 'assinarComContaIntranet'])->name('assinar-conta');
        Route::post('vincular', [AniversariantesController::class, 'vincular'])->name('vincular');
        Route::post('revincular/{lista}', [AniversariantesController::class, 'revincular'])->name('revincular');
    });
    Route::get('igualdade-salarial', IgualdadeSalarialController::class)->middleware('permissao:igualdade_salarial')->name('igualdade-salarial');

    // Biblioteca (14/12/2026; permissão `biblioteca`: todo usuário ATIVO, mesmo sem perfil): acervo com busca, situação
    // de cada livro, reservas ("Quero ler") e os empréstimos de cada um. Gestão (cadastrar, emprestar, prorrogar,
    // devolver, cadastros de apoio): `biblioteca_gerenciar`, que EXIGE o perfil Gestão de RH. Regras em
    // App\Services\Biblioteca\GestaoBiblioteca.
    Route::middleware('permissao:biblioteca')->prefix('biblioteca')->name('biblioteca.')->group(function () {
        Route::get('/', [BibliotecaController::class, 'index'])->name('index');
        Route::get('livros/{livro}', [BibliotecaController::class, 'livro'])->whereNumber('livro')->name('livro');
        Route::get('capas/{livro}', [BibliotecaController::class, 'capa'])->whereNumber('livro')->name('capa');
        Route::post('livros/{livro}/reservar', [BibliotecaController::class, 'reservar'])->whereNumber('livro')->middleware('throttle:30,1')->name('reservar');
        Route::delete('reservas/{reserva}', [BibliotecaController::class, 'cancelarReserva'])->whereNumber('reserva')->name('reservas.cancelar');
    });
    Route::middleware('permissao:biblioteca_gerenciar')->prefix('biblioteca/gestao')->name('biblioteca.gestao.')->group(function () {
        Route::get('/', [BibliotecaGestaoController::class, 'painel'])->name('painel');
        Route::get('emprestimos', [BibliotecaGestaoController::class, 'emprestimos'])->name('emprestimos');
        Route::get('livros/novo', [BibliotecaGestaoController::class, 'criar'])->name('livros.criar');
        Route::post('livros', [BibliotecaGestaoController::class, 'store'])->name('livros.store');
        Route::get('livros/{livro}/editar', [BibliotecaGestaoController::class, 'editar'])->whereNumber('livro')->name('livros.editar');
        Route::put('livros/{livro}', [BibliotecaGestaoController::class, 'update'])->whereNumber('livro')->name('livros.update');
        Route::post('livros/{livro}/situacao', [BibliotecaGestaoController::class, 'situacao'])->whereNumber('livro')->name('livros.situacao');
        Route::post('livros/{livro}/capa-web', [BibliotecaGestaoController::class, 'capaWeb'])->whereNumber('livro')->middleware('throttle:30,1')->name('livros.capa-web');
        Route::get('web', [BibliotecaGestaoController::class, 'buscarNaWeb'])->middleware('throttle:30,1')->name('web');
        Route::post('emprestimos', [BibliotecaGestaoController::class, 'emprestar'])->name('emprestar');
        Route::post('emprestimos/{emprestimo}/prorrogar', [BibliotecaGestaoController::class, 'prorrogar'])->whereNumber('emprestimo')->name('prorrogar');
        Route::post('emprestimos/{emprestimo}/devolver', [BibliotecaGestaoController::class, 'devolver'])->whereNumber('emprestimo')->name('devolver');
        Route::post('atrasos/enviar', [BibliotecaGestaoController::class, 'enviarAtrasos'])->middleware('throttle:5,1')->name('atrasos.enviar');
        Route::get('cadastros/{tipo}', [BibliotecaGestaoController::class, 'cadastros'])->whereIn('tipo', array_keys(GestaoBiblioteca::APOIO))->name('cadastros');
        Route::post('cadastros/{tipo}', [BibliotecaGestaoController::class, 'salvarCadastro'])->whereIn('tipo', array_keys(GestaoBiblioteca::APOIO))->name('cadastros.salvar');
    });

    // Sugestões e melhorias (12/12/2026; permissão `sugestoes`: todo usuário ATIVO, mesmo sem perfil). Responder =
    // `sugestoes_gerenciar` (restrita). Regras em SugestoesMelhorias.
    Route::middleware('permissao:sugestoes')->prefix('sugestoes')->name('sugestoes.')->group(function () {
        Route::get('/', [SugestaoController::class, 'index'])->name('index');
        Route::post('/', [SugestaoController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('{sugestao}', [SugestaoController::class, 'show'])->whereNumber('sugestao')->name('show');
        Route::get('{sugestao}/imagem', [SugestaoController::class, 'imagem'])->whereNumber('sugestao')->name('imagem');
        Route::patch('{sugestao}', [SugestaoController::class, 'responder'])->whereNumber('sugestao')
            ->middleware('permissao:sugestoes_gerenciar')->name('responder');
    });

    // Webmaster (14/12/2026): partes do site público editadas pelo portal, um menu por página do site. Perfil Webmaster
    // (ou grupo/direto; permissões restritas: contatos e currículos são dados pessoais).
    Route::prefix('webmaster')->name('webmaster.')->group(function () {
        Route::middleware('permissao:webmaster_contato')->prefix('contato')->name('contato.')->group(function () {
            Route::get('/', [WebmasterContatoController::class, 'mensagens'])->name('mensagens');
            Route::get('mensagens/{contato}', [WebmasterContatoController::class, 'mensagem'])->whereNumber('contato')->name('mensagens.show');
            Route::patch('mensagens/{contato}', [WebmasterContatoController::class, 'atualizarMensagem'])->whereNumber('contato')->name('mensagens.atualizar');
            Route::post('mensagens/{contato}/notas', [WebmasterContatoController::class, 'anotar'])->whereNumber('contato')->name('mensagens.anotar');
            Route::post('mensagens/{contato}/responder', [WebmasterContatoController::class, 'responder'])->whereNumber('contato')
                ->middleware('throttle:20,1')->name('mensagens.responder');
            Route::get('assuntos', [WebmasterContatoController::class, 'assuntos'])->name('assuntos');
            Route::post('assuntos', [WebmasterContatoController::class, 'salvarAssunto'])->name('assuntos.store');
            Route::post('assuntos/ordem', [WebmasterContatoController::class, 'ordenarAssuntos'])->name('assuntos.ordem');
            Route::put('assuntos/{assunto}', [WebmasterContatoController::class, 'salvarAssunto'])->whereNumber('assunto')->name('assuntos.update');
            Route::patch('assuntos/{assunto}/alternar', [WebmasterContatoController::class, 'alternarAssunto'])->whereNumber('assunto')->name('assuntos.alternar');
            Route::delete('assuntos/{assunto}', [WebmasterContatoController::class, 'excluirAssunto'])->whereNumber('assunto')->name('assuntos.excluir');
        });
        Route::middleware('permissao:webmaster_trabalhe')->prefix('trabalhe-conosco')->name('trabalhe.')->group(function () {
            Route::get('/', [WebmasterTrabalheController::class, 'curriculos'])->name('curriculos');
            Route::get('curriculos/{curriculo}', [WebmasterTrabalheController::class, 'curriculo'])->whereNumber('curriculo')->name('curriculos.show');
            Route::get('curriculos/{curriculo}/arquivo', [WebmasterTrabalheController::class, 'arquivo'])->whereNumber('curriculo')->name('curriculos.arquivo');
            Route::patch('curriculos/{curriculo}', [WebmasterTrabalheController::class, 'atualizarCurriculo'])->whereNumber('curriculo')->name('curriculos.atualizar');
            Route::post('curriculos/{curriculo}/notas', [WebmasterTrabalheController::class, 'anotarCurriculo'])->whereNumber('curriculo')->name('curriculos.anotar');
            Route::get('oportunidades', [WebmasterTrabalheController::class, 'oportunidades'])->name('oportunidades');
            Route::get('oportunidades/nova', [WebmasterTrabalheController::class, 'criar'])->name('oportunidades.create');
            Route::post('oportunidades', [WebmasterTrabalheController::class, 'salvar'])->name('oportunidades.store');
            Route::get('oportunidades/{oportunidade}/editar', [WebmasterTrabalheController::class, 'editar'])->whereNumber('oportunidade')->name('oportunidades.edit');
            Route::put('oportunidades/{oportunidade}', [WebmasterTrabalheController::class, 'salvar'])->whereNumber('oportunidade')->name('oportunidades.update');
            Route::patch('oportunidades/{oportunidade}/situacao', [WebmasterTrabalheController::class, 'situacao'])->whereNumber('oportunidade')->name('oportunidades.situacao');
            Route::delete('oportunidades/{oportunidade}', [WebmasterTrabalheController::class, 'excluir'])->whereNumber('oportunidade')->name('oportunidades.excluir');
            Route::put('banco-de-talentos', [WebmasterTrabalheController::class, 'bancoTalentos'])->name('banco');
        });
    });

    // Produção (cada tela exige a permissão dada pelos grupos; admin pode tudo)
    Route::middleware('permissao:dashboard_maquina')->prefix('producao/dashboard')->name('dashboard.')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('maquinas');
        Route::get('{maquina}', [DashboardController::class, 'maquina'])->name('maquina');
    });
    // "Como chegamos neste número" (Dashboard por máquina e gráfico da Produção por hora): calculado só ao clicar.
    Route::get('producao/dashboard/{maquina}/detalhe', [DashboardController::class, 'detalhe'])
        ->middleware('permissao:dashboard_maquina,producao_hora')->name('dashboard.maquina.detalhe');
    // Conferência ciclo a ciclo de um apontamento real (IOT001): edição do apontamento e "como chegamos neste número".
    Route::get('producao/dashboard/apontamentos/{apontamento}/ciclos', [DashboardController::class, 'ciclosApontamento'])
        ->whereNumber('apontamento')->middleware('permissao:dashboard_maquina,producao_hora,apontamentos')->name('dashboard.apontamento.ciclos');
    // Dashboards › Produção por hora: peças por hora do turno, máquina a máquina (com OP, produto e meta).
    Route::middleware('permissao:producao_hora')->group(function () {
        Route::get('dashboards/producao-por-hora', ProducaoPorHoraController::class)->name('producao-hora');
        Route::post('dashboards/producao-por-hora/filtros', [ProducaoPorHoraController::class, 'salvarFiltro'])->name('producao-hora.filtros.salvar');
        Route::delete('dashboards/producao-por-hora/filtros/{filtro}', [ProducaoPorHoraController::class, 'excluirFiltro'])->name('producao-hora.filtros.excluir');
    });
    Route::middleware('permissao:timeline')->group(function () {
        Route::get('dashboards/timeline', TimelineController::class)->name('timeline');
        // Filtros salvos pelo usuário na Timeline (tabela filtros_usuarios)
        Route::post('dashboards/timeline/filtros', [TimelineController::class, 'salvarFiltro'])->name('timeline.filtros.salvar');
        Route::delete('dashboards/timeline/filtros/{filtro}', [TimelineController::class, 'excluirFiltro'])->name('timeline.filtros.excluir');
    });
    Route::middleware('permissao:apontamentos')->prefix('producao/apontamentos')->name('apontamentos.')->group(function () {
        Route::get('/', [ApontamentoEstadoController::class, 'index'])->name('index');
        Route::get('novo', [ApontamentoEstadoController::class, 'create'])->name('create');
        Route::get('proximo-inicio', [ApontamentoEstadoController::class, 'proximoInicio'])->name('proximo-inicio');
        Route::post('/', [ApontamentoEstadoController::class, 'store'])->name('store');
        Route::get('{apontamento}/editar', [ApontamentoEstadoController::class, 'edit'])->name('edit');
        Route::put('{apontamento}', [ApontamentoEstadoController::class, 'update'])->name('update');
        Route::delete('{apontamento}', [ApontamentoEstadoController::class, 'destroy'])->name('destroy');
        // Timeline: informar a OP num apontamento cuja legenda exige OP (JSON)
        Route::post('{apontamento}/informar-op', [ApontamentoEstadoController::class, 'informarOp'])->name('informar-op');
        // Timeline › parada sem motivo (98): troca a legenda daquele apontamento por uma de parada (JSON).
        Route::post('{apontamento}/informar-motivo', [ApontamentoEstadoController::class, 'informarMotivo'])->name('informar-motivo');
        // Timeline › "Trocar OP" da máquina (JSON): no apontamento atual ou num novo apontamento a partir de agora.
        Route::post('maquinas/{maquina}/trocar-op', [ApontamentoEstadoController::class, 'trocarOp'])->whereNumber('maquina')->name('trocar-op');
    });
    Route::get('producao/apontamentos-de-producao', [ApontamentoProducaoController::class, 'index'])
        ->middleware('permissao:apontamentos_producao')->name('apontamentos-producao.index');
    Route::get('producao/empenhos-op', [EmpenhoOpController::class, 'index'])
        ->middleware('permissao:empenhos_op')->name('empenhos-op.index');
    // Falta de produtos (ZB5): lista cruzada com a produção, painéis e filtros salvos.
    Route::middleware('permissao:falta_produtos')->prefix('producao/falta-de-produtos')->name('falta-produtos.')->group(function () {
        Route::get('/', [FaltaProdutoController::class, 'index'])->name('index');
        // Relatório gerencial de um mês (abre pelo gráfico mês a mês; fora do menu).
        Route::get('relatorio', [FaltaProdutoController::class, 'relatorio'])->name('relatorio');
        Route::post('filtros', [FaltaProdutoController::class, 'salvarFiltro'])->name('filtros.salvar');
        Route::delete('filtros/{filtro}', [FaltaProdutoController::class, 'excluirFiltro'])->name('filtros.excluir');
    });
    // Faturamento: pedidos de venda do Protheus por etapa (SC5/SC6/SC9 + WMS D12/DCU + SD2), página do pedido, regras e tipos de operação.
    Route::middleware('permissao:faturamento_pedidos')->prefix('faturamento/pedidos-de-venda')->name('faturamento.pedidos.')->group(function () {
        Route::get('/', [PedidoVendaController::class, 'index'])->name('index');
        Route::get('pedido/{numero}', [PedidoVendaController::class, 'show'])->where('numero', '[A-Za-z0-9]{1,10}')->name('show');
        Route::post('filtros', [PedidoVendaController::class, 'salvarFiltro'])->name('filtros.salvar');
        Route::delete('filtros/{filtro}', [PedidoVendaController::class, 'excluirFiltro'])->name('filtros.excluir');
    });
    Route::middleware('permissao:faturamento_etapas')->prefix('faturamento/etapas')->name('faturamento.etapas.')->group(function () {
        Route::get('/', [EtapaPedidoController::class, 'index'])->name('index');
        Route::post('recalcular', [EtapaPedidoController::class, 'recalcular'])->name('recalcular');
        // Tipos de operação (C6_OPER) dos pedidos de venda que a procedure sincroniza.
        Route::post('tipos-operacao', [TipoOperacaoPedidoController::class, 'store'])->name('tipos.store');
        Route::delete('tipos-operacao/{tipo}', [TipoOperacaoPedidoController::class, 'destroy'])->whereNumber('tipo')->name('tipos.destroy');
    });
    // Compras (18/12/2026): pedidos de compra do Protheus (SC7 + aprovações da SCR), só o Administrador de Tecnologia.
    Route::middleware('permissao:compras_pedidos')->prefix('compras/pedidos-de-compra')->name('compras.pedidos.')->group(function () {
        Route::get('/', [PedidoCompraProtheusController::class, 'index'])->name('index');
        Route::get('pedido/{numero}', [PedidoCompraProtheusController::class, 'show'])->where('numero', '[A-Za-z0-9]{1,10}')->name('show');
    });
    Route::get('compras/centro-de-custo', [PedidoCompraProtheusController::class, 'centroCusto'])
        ->middleware('permissao:compras_pedidos')->name('compras.centro-custo');
    Route::post('compras/apelidos', [PedidoCompraProtheusController::class, 'salvarApelidos'])
        ->middleware('permissao:compras_pedidos')->name('compras.apelidos.salvar');
    Route::get('compras/aprovadores', [AprovadorCompraController::class, 'index'])
        ->middleware('permissao:compras_pedidos')->name('compras.aprovadores');
    Route::post('compras/aprovadores/vincular', [AprovadorCompraController::class, 'vincular'])
        ->middleware('permissao:compras_pedidos')->name('compras.aprovadores.vincular');
    Route::post('compras/aprovadores/comprador', [AprovadorCompraController::class, 'vincularComprador'])
        ->middleware('permissao:compras_pedidos')->name('compras.aprovadores.comprador');
    Route::post('compras/tags', [PedidoCompraProtheusController::class, 'incluirTag'])
        ->middleware('permissao:compras_pedidos')->name('compras.tags.incluir');
    Route::post('compras/tags/{tag}/remover', [PedidoCompraProtheusController::class, 'removerTag'])->whereNumber('tag')
        ->middleware('permissao:compras_pedidos')->name('compras.tags.remover');
    // Portaria (perfil Portaria: só entrada e saída). Relatórios por permissão própria; excluir NF só o Adm. de Tecnologia.
    Route::prefix('portaria')->name('portaria.')->group(function () {
        Route::middleware('permissao:portaria_visitas')->group(function () {
            Route::get('visitas', [PortariaVisitasController::class, 'index'])->name('visitas');
            Route::post('visitas/empresas', [PortariaVisitasController::class, 'cadastrarEmpresa'])->name('visitas.empresas');
            Route::post('visitas/visitantes', [PortariaVisitasController::class, 'cadastrarVisitante'])->name('visitas.visitantes');
            Route::get('visitas/visitantes/buscar', [PortariaVisitasController::class, 'buscar'])->name('visitas.visitantes.buscar');
            Route::post('visitas/entrada', [PortariaVisitasController::class, 'entrada'])->name('visitas.entrada');
            Route::post('visitas/{visita}/saida', [PortariaVisitasController::class, 'saida'])->whereNumber('visita')->name('visitas.saida');
        });
        Route::get('visitantes/{visitante}/foto', [PortariaVisitasController::class, 'foto'])->whereNumber('visitante')
            ->middleware('permissao:portaria_visitas,portaria_visitas_relatorio')->name('visitantes.foto');
        Route::middleware('permissao:portaria_frotas')->group(function () {
            Route::get('frotas', [PortariaFrotaController::class, 'index'])->name('frotas');
            Route::post('frotas/{veiculo}/saida', [PortariaFrotaController::class, 'saida'])->whereNumber('veiculo')->name('frotas.saida');
            Route::post('frotas/{veiculo}/retorno', [PortariaFrotaController::class, 'retorno'])->whereNumber('veiculo')->name('frotas.retorno');
            Route::get('frotas/{veiculo}/foto', [PortariaFrotaController::class, 'foto'])->whereNumber('veiculo')->name('frotas.foto');
        });
        // Veículo novo na frota: só os administradores.
        Route::post('frotas/veiculos', [PortariaFrotaController::class, 'cadastrar'])
            ->middleware(['permissao:portaria_frotas', 'perfil:admin_producao,admin_tecnologia,admin_ferramentaria'])->name('frotas.veiculos');
        Route::post('frotas/{veiculo}/editar', [PortariaFrotaController::class, 'editar'])->whereNumber('veiculo')
            ->middleware(['permissao:portaria_frotas', 'perfil:admin_producao,admin_tecnologia,admin_ferramentaria'])->name('frotas.editar');
        // Remoções (desativar/reativar, tirar da lista, excluir NF): só com 'portaria_remover' (Administrador de Tecnologia).
        Route::post('frotas/{veiculo}/situacao', [PortariaFrotaController::class, 'alternar'])->whereNumber('veiculo')
            ->middleware(['permissao:portaria_frotas', 'permissao:portaria_remover'])->name('frotas.situacao');
        Route::middleware('permissao:portaria_gestores')->group(function () {
            Route::get('gestores', [PortariaGestoresController::class, 'index'])->name('gestores');
            Route::post('gestores', [PortariaGestoresController::class, 'registrar'])->name('gestores.registrar');
            Route::post('gestores/veiculos', [PortariaGestoresController::class, 'cadastrarVeiculo'])->name('gestores.veiculos');
        });
        Route::post('gestores/veiculos/desativar', [PortariaGestoresController::class, 'desativarVeiculo'])
            ->middleware(['permissao:portaria_gestores', 'permissao:portaria_remover'])->name('gestores.veiculos.desativar');
        Route::middleware('permissao:portaria_notas')->group(function () {
            Route::get('notas-fiscais', [PortariaNotasController::class, 'index'])->name('notas');
            Route::post('notas-fiscais/motoristas', [PortariaNotasController::class, 'cadastrarMotorista'])->name('notas.motoristas');
            Route::post('notas-fiscais/motoristas/{motorista}/veiculos', [PortariaNotasController::class, 'adicionarVeiculo'])->whereNumber('motorista')->name('notas.motoristas.veiculos');
            Route::get('notas-fiscais/chave', [PortariaNotasController::class, 'chave'])->name('notas.chave');
            Route::get('notas-fiscais/motoristas/buscar', [PortariaNotasController::class, 'buscarMotoristas'])->name('notas.motoristas.buscar');
            Route::post('notas-fiscais/entrada', [PortariaNotasController::class, 'entrada'])->name('notas.entrada');
            Route::post('notas-fiscais/{nota}/saida', [PortariaNotasController::class, 'saida'])->whereNumber('nota')->name('notas.saida');
        });
        Route::post('notas-fiscais/{nota}/excluir', [PortariaNotasController::class, 'excluir'])->whereNumber('nota')
            ->middleware('permissao:portaria_remover')->name('notas.excluir');
        // Fornecedores das notas (16/12/2026): o Administrador de Tecnologia corrige o nome sem dar entrada numa nota.
        Route::middleware('permissao:portaria_remover')->group(function () {
            Route::get('fornecedores', [PortariaFornecedoresController::class, 'index'])->name('fornecedores');
            Route::post('fornecedores/corrigir', [PortariaFornecedoresController::class, 'corrigir'])->name('fornecedores.corrigir');
        });
        Route::get('relatorios/visitas', [PortariaRelatoriosController::class, 'visitas'])->middleware('permissao:portaria_visitas_relatorio')->name('relatorios.visitas');
        Route::get('relatorios/frotas', [PortariaRelatoriosController::class, 'frotas'])->middleware('permissao:portaria_frotas_relatorio')->name('relatorios.frotas');
        Route::get('relatorios/gestores', [PortariaRelatoriosController::class, 'gestores'])->middleware('permissao:portaria_gestores_relatorio')->name('relatorios.gestores');
        Route::get('relatorios/notas-fiscais', [PortariaRelatoriosController::class, 'notas'])->middleware('permissao:portaria_notas_relatorio')->name('relatorios.notas');
    });
    // Estruturas (SG1) e roteiros (SG2): consulta. Ferramentas (SH4): consulta; administradores editam cavidades ativas.
    Route::get('producao/estruturas', [EstruturaProdutoController::class, 'index'])
        ->middleware('permissao:estruturas')->name('estruturas.index');
    Route::get('producao/roteiros', [RoteiroOperacaoController::class, 'index'])
        ->middleware('permissao:roteiros')->name('roteiros.index');
    Route::middleware('permissao:ferramentas')->prefix('producao/ferramentas')->name('ferramentas.')->group(function () {
        Route::get('/', [FerramentaController::class, 'index'])->name('index');
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->group(function () {
            Route::get('{ferramenta}/editar', [FerramentaController::class, 'edit'])->name('edit');
            Route::put('{ferramenta}', [FerramentaController::class, 'update'])->name('update');
        });
    });
    // Operadores (12/12/2026): cadastro como o dos mantenedores (calendário e turnos); consulta pela permissão,
    // incluir e editar só os administradores.
    Route::middleware('permissao:operadores')->prefix('producao/operadores')->name('operadores.')->group(function () {
        Route::get('/', [OperadorController::class, 'index'])->name('index');
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->group(function () {
            Route::get('novo', [OperadorController::class, 'form'])->name('create');
            Route::post('/', [OperadorController::class, 'salvar'])->name('store');
            Route::get('{operador}/editar', [OperadorController::class, 'form'])->whereNumber('operador')->name('edit');
            Route::put('{operador}', [OperadorController::class, 'salvar'])->whereNumber('operador')->name('update');
        });
    });
    // Mão de obra (SB1 tipo MO): consulta; administradores editam o fator de serviço (entra na meta de produção).
    Route::middleware('permissao:mao_obra')->prefix('producao/mao-de-obra')->name('mao-de-obra.')->group(function () {
        Route::get('/', [MaoDeObraController::class, 'index'])->name('index');
        Route::put('{maoDeObra}', [MaoDeObraController::class, 'update'])->whereNumber('maoDeObra')
            ->middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->name('update');
    });
    // Busca de OP dos campos de seleção (apontamento real, cadastro de máquinas): JSON, quem aponta ou administra.
    Route::get('producao/ordens-de-producao/busca', [OrdemProducaoController::class, 'busca'])->name('ordens-producao.busca');
    Route::middleware('permissao:ordens_producao')->prefix('producao/ordens-de-producao')->name('ordens-producao.')->group(function () {
        Route::get('/', [OrdemProducaoController::class, 'index'])->name('index');
        Route::get('{ordem}', [OrdemProducaoController::class, 'show'])->whereNumber('ordem')->name('show'); // kardex da OP
    });
    // Operador responsável da máquina com a OP (aba "Operadores" da OP; o aplicativo usa a mesma regra pela API)
    Route::post('producao/ordens-de-producao/{ordem}/operador', [OperadorResponsavelController::class, 'store'])->whereNumber('ordem')
        ->middleware('permissao:apontamentos')->name('ordens-producao.operador');
    // Apontamento de perdas da OP (aba da tela da OP; o aplicativo usa a mesma regra pela API)
    Route::middleware('permissao:perdas_op')->group(function () {
        Route::post('producao/ordens-de-producao/{ordem}/perdas', [PerdaOpController::class, 'store'])->whereNumber('ordem')->name('perdas-op.store');
        Route::delete('producao/perdas-op/{perda}', [PerdaOpController::class, 'destroy'])->whereNumber('perda')->name('perdas-op.destroy');
    });
    // Consumo manual (aba da tela da OP): o consumo de materiais apontado no aplicativo. Editar/excluir = quem aponta
    // (a mesma permissão do app); aprovar o envio ao Protheus = permissão própria (o envio em si vem depois).
    Route::middleware('permissao:apontamentos')->group(function () {
        Route::put('producao/consumos-materiais/{consumo}', [ConsumoMaterialController::class, 'update'])->whereNumber('consumo')->name('consumos-materiais.update');
        Route::delete('producao/consumos-materiais/{consumo}', [ConsumoMaterialController::class, 'destroy'])->whereNumber('consumo')->name('consumos-materiais.destroy');
    });
    Route::middleware('permissao:consumo_materiais_aprovar')->group(function () {
        Route::post('producao/ordens-de-producao/{ordem}/consumos/aprovar', [ConsumoMaterialController::class, 'aprovar'])->whereNumber('ordem')->name('consumos-materiais.aprovar');
        Route::post('producao/consumos-materiais/{consumo}/desfazer-aprovacao', [ConsumoMaterialController::class, 'desfazerAprovacao'])->whereNumber('consumo')->name('consumos-materiais.desfazer');
    });
    // Pergunte para Alumbra (assistente de IA da página inicial; JSON, em etapas curtas)
    Route::middleware('permissao:assistente')->prefix('assistente')->name('assistente.')->controller(AssistenteController::class)->group(function () {
        Route::get('conversa', 'conversa')->name('conversa');
        Route::post('perguntas', 'perguntar')->middleware('throttle:10,1')->name('perguntar'); // custo da API da Claude
        Route::post('perguntas/{pergunta}/etapa', 'etapa')->middleware('throttle:60,1')->name('etapa');
    });
    Route::match(['get', 'post'], 'calculadora', [PortalController::class, 'calculadora'])
        ->middleware('permissao:calculadora')->name('calculadora');

    // Ordens de serviço (Manutenção, Tecnologia e Ferramentaria). SS → aprovação → OS → horas, materiais → conclusão →
    // aceite; preventivas (PAMP) e relatórios de horas. Cada um vê a fila da sua unidade; o solicitante vê as suas.
    Route::prefix('ordens-de-servico')->name('os.')->group(function () {
        $todos = 'permissao:os_solicitar,os_aprovar,solicitacoes_manutencao,os_almoxarifado';
        $executa = 'permissao:solicitacoes_manutencao,os_aprovar';

        Route::middleware('permissao:os_material')->prefix('solicitacoes-de-material')->name('materiais-solicitacao.')->group(function () {
            Route::get('/', [SolicitacaoMaterialController::class, 'index'])->name('index');
            Route::get('nova', [SolicitacaoMaterialController::class, 'create'])->name('create');
            Route::post('/', [SolicitacaoMaterialController::class, 'store'])->name('store');
            Route::get('produtos', [SolicitacaoMaterialController::class, 'buscarProdutos'])->name('produtos'); // JSON da busca
            Route::get('{solicitacao}', [SolicitacaoMaterialController::class, 'show'])->whereNumber('solicitacao')->name('show');
            Route::post('{solicitacao}/analisar', [SolicitacaoMaterialController::class, 'analisar'])->whereNumber('solicitacao')->name('analisar');
            Route::post('{solicitacao}/cancelar', [SolicitacaoMaterialController::class, 'cancelar'])->whereNumber('solicitacao')->name('cancelar');
        });
        // Pedido de compra pelo Protheus (tabela muro): só o administrador da unidade (conferido no controlador).
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->prefix('pedidos-de-compra')->name('pedidos-compra.')->group(function () {
            Route::get('produtos', [SolicitacaoMaterialController::class, 'buscarProdutos'])->name('produtos'); // JSON da busca
            Route::post('da-solicitacao/{solicitacao}', [PedidoCompraController::class, 'daSolicitacao'])->whereNumber('solicitacao')->name('da-solicitacao');
            Route::post('da-ordem/{ordem}', [PedidoCompraController::class, 'daOrdem'])->whereNumber('ordem')->name('da-ordem');
            Route::post('{pedido}/cancelar', [PedidoCompraController::class, 'cancelar'])->whereNumber('pedido')->name('cancelar');
            Route::post('{pedido}/reenviar', [PedidoCompraController::class, 'reenviar'])->whereNumber('pedido')->name('reenviar');
        });
        // Indicadores da manutenção (reunião setorial): horas por setor, tempos de atendimento/reparo e distribuição.
        Route::middleware('permissao:os_indicadores')->group(function () {
            Route::get('indicadores', [IndicadoresController::class, 'index'])->name('indicadores');
            Route::post('indicadores/unidade-padrao', [IndicadoresController::class, 'salvarPadrao'])->name('indicadores.padrao');
        });
        // Escalonamento da Manutenção (18/12/2026): alerta fixo do Gestor de Manutenção e do Diretor Industrial + "Ciente".
        Route::middleware('perfil:gestor_manutencao,diretor_industrial')->group(function () {
            Route::get('escalonamentos', [EscalonamentoController::class, 'index'])->name('escalonamentos');
            Route::post('escalonamentos/{escalonamento}/ciente', [EscalonamentoController::class, 'ciente'])->whereNumber('escalonamento')->name('escalonamentos.ciente');
        });
        // Apontamentos em tempo real (18/12/2026): quem está apontando agora e os apontamentos do período.
        Route::get('apontamentos-em-tempo-real', [TempoRealController::class, 'index'])->middleware('permissao:os_tempo_real')->name('tempo-real');
        Route::post('apontamentos-em-tempo-real/unidade-padrao', [TempoRealController::class, 'salvarPadrao'])->middleware('permissao:os_tempo_real')->name('tempo-real.padrao');
        Route::middleware('permissao:os_painel')->group(function () {
            Route::get('painel', [PainelController::class, 'index'])->name('painel');
            Route::post('painel/area-padrao', [PainelController::class, 'salvarPadrao'])->name('painel.padrao');
        });
        Route::middleware($todos)->group(function () {
            Route::get('solicitacoes', [SolicitacaoController::class, 'index'])->name('solicitacoes.index');
            // Unidade padrão das listas de SS e de OS (aba que abre primeiro, como no Painel).
            Route::post('solicitacoes/unidade-padrao', [SolicitacaoController::class, 'salvarPadrao'])->name('solicitacoes.padrao');
            Route::post('ordens/unidade-padrao', [OrdemServicoController::class, 'salvarPadrao'])->name('ordens.padrao');
            Route::get('solicitacoes/{solicitacao}', [SolicitacaoController::class, 'show'])->whereNumber('solicitacao')->name('solicitacoes.show');
            // Foto ou vídeo da abertura da SS (só para quem vê a SS; o controlador confere).
            Route::get('solicitacoes/anexos/{anexo}', [SolicitacaoController::class, 'anexo'])->whereNumber('anexo')->name('solicitacoes.anexo');
            Route::get('ordens', [OrdemServicoController::class, 'index'])->name('ordens.index');
            Route::get('ordens/{ordem}', [OrdemServicoController::class, 'show'])->whereNumber('ordem')->name('ordens.show');
            Route::get('ordens/{ordem}/imprimir', [OrdemServicoController::class, 'imprimir'])->whereNumber('ordem')->name('ordens.imprimir');
            Route::post('ordens/{ordem}/avaliar', [OrdemServicoController::class, 'avaliar'])->whereNumber('ordem')->name('ordens.avaliar');
            // Interações (conversa da OS, com anexos): todos que veem a OS.
            Route::post('ordens/{ordem}/interacoes', [InteracaoController::class, 'store'])->whereNumber('ordem')->name('interacoes.store');
            Route::get('anexos/{anexo}', [InteracaoController::class, 'anexo'])->whereNumber('anexo')->name('interacoes.anexo');
            // Abrir SS: só com o perfil Solicitante (conferido no controlador). Cancelar/reabrir: autor ou administrador da área.
            Route::get('solicitacoes/nova', [SolicitacaoController::class, 'create'])->name('solicitacoes.create');
            Route::post('solicitacoes', [SolicitacaoController::class, 'store'])->name('solicitacoes.store');
            Route::get('solicitacoes/{solicitacao}/editar', [SolicitacaoController::class, 'edit'])->whereNumber('solicitacao')->name('solicitacoes.edit');
            Route::put('solicitacoes/{solicitacao}', [SolicitacaoController::class, 'update'])->whereNumber('solicitacao')->name('solicitacoes.update');
            Route::post('solicitacoes/{solicitacao}/cancelar', [SolicitacaoController::class, 'cancelar'])->whereNumber('solicitacao')->name('solicitacoes.cancelar');
            Route::post('ordens/{ordem}/acao', [OrdemServicoController::class, 'acao'])->whereNumber('ordem')->name('ordens.acao');
        });
        // Aprovar/rejeitar SS: "Aprovar OS"; na Ferramentaria, só os Gestores de Projetos e da Ferramentaria (o controlador
        // confere o nível pelo AcessoOs::podeAprovar).
        Route::middleware('permissao:os_aprovar,ferr_aprovar_projetos,ferr_aprovar_ferramentaria')->group(function () {
            Route::post('solicitacoes/{solicitacao}/aprovar', [SolicitacaoController::class, 'aprovar'])->whereNumber('solicitacao')->name('solicitacoes.aprovar');
            Route::post('solicitacoes/{solicitacao}/rejeitar', [SolicitacaoController::class, 'rejeitar'])->whereNumber('solicitacao')->name('solicitacoes.rejeitar');
        });
        Route::middleware('permissao:os_aprovar')->group(function () {
            Route::post('ordens/{ordem}/distribuir', [OrdemServicoController::class, 'distribuir'])->whereNumber('ordem')->name('ordens.distribuir');
            Route::delete('apontamentos/{apontamento}', [ApontamentoHorasController::class, 'destroy'])->whereNumber('apontamento')->name('apontamentos.destroy');
        });
        Route::middleware($executa)->group(function () {
            Route::get('minhas', [ApontamentoHorasController::class, 'minhas'])->name('minhas');
            // Quadro "Estoque" da OS (consumíveis; regra única EstoqueOrdemServico — confere a OS aberta e quem executa).
            Route::post('ordens/{ordem}/estoque', [EstoqueOsController::class, 'store'])->whereNumber('ordem')->name('estoque-os.store');
            Route::delete('estoque-os/{item}', [EstoqueOsController::class, 'destroy'])->whereNumber('item')->name('estoque-os.destroy');
            Route::post('ordens/{ordem}/mantenedores/{mantenedor}/remover', [OrdemServicoController::class, 'removerMantenedor'])->whereNumber(['ordem', 'mantenedor'])->name('ordens.mantenedores.remover');
            Route::post('ordens/{ordem}/maquina-parada', [OrdemServicoController::class, 'maquinaParada'])->whereNumber('ordem')->name('ordens.maquina-parada');
            Route::put('ordens/{ordem}/checklist', [OrdemServicoController::class, 'checklist'])->whereNumber('ordem')->name('ordens.checklist');
            Route::post('ordens/{ordem}/apontamentos/iniciar', [ApontamentoHorasController::class, 'iniciar'])->whereNumber('ordem')->name('apontamentos.iniciar');
            Route::post('ordens/{ordem}/apontamentos', [ApontamentoHorasController::class, 'store'])->whereNumber('ordem')->name('apontamentos.store');
            Route::post('apontamentos/{apontamento}/encerrar', [ApontamentoHorasController::class, 'encerrar'])->whereNumber('apontamento')->name('apontamentos.encerrar');
            Route::put('apontamentos/{apontamento}', [ApontamentoHorasController::class, 'update'])->whereNumber('apontamento')->name('apontamentos.update');
            Route::post('ordens/{ordem}/materiais', [MaterialController::class, 'store'])->whereNumber('ordem')->name('materiais.store');
            // Componentes da OS (box da tela da OS; só no portal): regras em ComponentesOrdemServico.
            Route::post('ordens/{ordem}/componentes', [ComponenteOsController::class, 'store'])->whereNumber('ordem')->name('componentes-os.store');
            Route::put('componentes-os/{componente}', [ComponenteOsController::class, 'update'])->whereNumber('componente')->name('componentes-os.update');
            Route::post('componentes-os/{componente}/cancelar', [ComponenteOsController::class, 'cancelar'])->whereNumber('componente')->name('componentes-os.cancelar');
            Route::post('componentes-os/{componente}/reativar', [ComponenteOsController::class, 'reativar'])->whereNumber('componente')->name('componentes-os.reativar');
            Route::delete('componentes-os/{componente}', [ComponenteOsController::class, 'destroy'])->whereNumber('componente')->name('componentes-os.destroy');
            Route::post('componentes-os/{componente}/horas', [ComponenteOsController::class, 'horas'])->whereNumber('componente')->name('componentes-os.horas');
        });
        Route::middleware('permissao:os_almoxarifado,solicitacoes_manutencao,os_aprovar')->group(function () {
            Route::get('materiais', [MaterialController::class, 'index'])->name('materiais.index');
            Route::put('materiais/{material}', [MaterialController::class, 'update'])->whereNumber('material')->name('materiais.update');
        });
        Route::middleware('permissao:os_preventivas')->group(function () {
            Route::get('preventivas', [PlanoPreventivaController::class, 'index'])->name('preventivas.index');
            Route::get('preventivas/nova', [PlanoPreventivaController::class, 'create'])->name('preventivas.create');
            Route::post('preventivas', [PlanoPreventivaController::class, 'store'])->name('preventivas.store');
            Route::get('preventivas/{preventiva}/editar', [PlanoPreventivaController::class, 'edit'])->whereNumber('preventiva')->name('preventivas.edit');
            Route::put('preventivas/{preventiva}', [PlanoPreventivaController::class, 'update'])->whereNumber('preventiva')->name('preventivas.update');
            Route::delete('preventivas/{preventiva}', [PlanoPreventivaController::class, 'destroy'])->whereNumber('preventiva')->name('preventivas.destroy');
            Route::post('preventivas/unidade-padrao', [PlanoPreventivaController::class, 'salvarPadrao'])->name('preventivas.padrao');
            Route::post('preventivas/gerar', [PlanoPreventivaController::class, 'gerar'])->name('preventivas.gerar');
        });
        Route::middleware('permissao:os_relatorios')->group(function () {
            Route::get('relatorios/horas', [RelatorioManutencaoController::class, 'horas'])->name('relatorios.horas');
            Route::get('relatorios/setores', [RelatorioManutencaoController::class, 'setores'])->name('relatorios.setores');
            Route::get('relatorios/setores/planilha', [RelatorioManutencaoController::class, 'setoresPlanilha'])->name('relatorios.setores.planilha');
            Route::post('relatorios/setores/justificativa', [RelatorioManutencaoController::class, 'justificar'])->name('relatorios.justificar');
        });
        // Cadastros só da manutenção (os comuns — máquinas, usuários, centros de custo — ficam em Administração).
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->prefix('cadastros')->name('cadastros.')->group(function () {
            Route::get('areas', [CadastroManutencaoController::class, 'areas'])->name('areas');
            Route::post('areas', [CadastroManutencaoController::class, 'salvarArea'])->name('areas.store');
            Route::put('areas/{area}', [CadastroManutencaoController::class, 'salvarArea'])->whereNumber('area')->name('areas.update');
            Route::post('areas/{area}/tocar-so-maquina-parada', [CadastroManutencaoController::class, 'tocarSoMaquinaParada'])->whereNumber('area')->name('areas.tocar');
            Route::get('mantenedores', [CadastroManutencaoController::class, 'mantenedores'])->name('mantenedores');
            Route::get('mantenedores/novo', [CadastroManutencaoController::class, 'mantenedor'])->name('mantenedores.create');
            Route::post('mantenedores', [CadastroManutencaoController::class, 'salvarMantenedor'])->name('mantenedores.store');
            Route::get('mantenedores/{mantenedor}/editar', [CadastroManutencaoController::class, 'mantenedor'])->whereNumber('mantenedor')->name('mantenedores.edit');
            Route::put('mantenedores/{mantenedor}', [CadastroManutencaoController::class, 'salvarMantenedor'])->whereNumber('mantenedor')->name('mantenedores.update');
            // Equipamentos dos mantenedores (tabela os_ferramentas; os nomes internos seguem "ferramentas").
            Route::get('equipamentos', [CadastroManutencaoController::class, 'ferramentas'])->name('ferramentas');
            Route::get('equipamentos/novo', [CadastroManutencaoController::class, 'ferramenta'])->name('ferramentas.create');
            Route::post('equipamentos', [CadastroManutencaoController::class, 'salvarFerramenta'])->name('ferramentas.store');
            Route::get('equipamentos/{ferramenta}/editar', [CadastroManutencaoController::class, 'ferramenta'])->whereNumber('ferramenta')->name('ferramentas.edit');
            Route::put('equipamentos/{ferramenta}', [CadastroManutencaoController::class, 'salvarFerramenta'])->whereNumber('ferramenta')->name('ferramentas.update');
            // Ativos não produtivos (ar-condicionado, compressor…): chamado na SS da Manutenção no lugar da máquina.
            Route::get('ativos', [AtivoManutencaoController::class, 'index'])->name('ativos');
            Route::get('ativos/novo', [AtivoManutencaoController::class, 'form'])->name('ativos.create');
            Route::post('ativos', [AtivoManutencaoController::class, 'salvar'])->name('ativos.store');
            Route::get('ativos/{ativo}/editar', [AtivoManutencaoController::class, 'form'])->whereNumber('ativo')->name('ativos.edit');
            Route::put('ativos/{ativo}', [AtivoManutencaoController::class, 'salvar'])->whereNumber('ativo')->name('ativos.update');
            // Locais (salas, banheiros, escritórios…): onde é o serviço na SS, sozinho ou junto do recurso (09/12/2026).
            Route::get('locais', [LocalManutencaoController::class, 'index'])->name('locais');
            Route::get('locais/novo', [LocalManutencaoController::class, 'form'])->name('locais.create');
            Route::post('locais', [LocalManutencaoController::class, 'salvar'])->name('locais.store');
            Route::get('locais/{local}/editar', [LocalManutencaoController::class, 'form'])->whereNumber('local')->name('locais.edit');
            Route::put('locais/{local}', [LocalManutencaoController::class, 'salvar'])->whereNumber('local')->name('locais.update');
            // Componentes ("submáquinas") que entram nas OS (box Componentes da OS).
            Route::get('componentes', [ComponenteManutencaoController::class, 'index'])->name('componentes');
            Route::get('componentes/novo', [ComponenteManutencaoController::class, 'form'])->name('componentes.create');
            Route::post('componentes', [ComponenteManutencaoController::class, 'salvar'])->name('componentes.store');
            Route::get('componentes/{componente}/editar', [ComponenteManutencaoController::class, 'form'])->whereNumber('componente')->name('componentes.edit');
            Route::put('componentes/{componente}', [ComponenteManutencaoController::class, 'salvar'])->whereNumber('componente')->name('componentes.update');
            Route::get('sugestoes', [CadastroManutencaoController::class, 'sugestoes'])->name('sugestoes');
            Route::post('sugestoes', [CadastroManutencaoController::class, 'salvarSugestao'])->name('sugestoes.store');
            Route::put('sugestoes/{sugestao}', [CadastroManutencaoController::class, 'salvarSugestao'])->whereNumber('sugestao')->name('sugestoes.update');
        });
    });

    // Tecnologia › Inventário de TI: consulta com a permissão; cadastro e movimentação só pelo administrador da unidade
    // do item (o controlador confere a unidade). "Meus equipamentos" e o termo de responsabilidade: só login (quem
    // recebe o equipamento pode não ter perfil; o termo só abre para o responsável ou quem vê o inventário da unidade).
    // Tecnologia › Estoque (10/12/2026): estoque simples de consumíveis, com histórico de movimentações. A quantidade
    // só muda pela regra única App\Services\Estoque\MovimentacaoEstoque (o controlador confere a unidade do produto).
    // Tecnologia › Painel de TI (11/12/2026): tela cheia para a TV da TI (SS abertas, OS em andamento, indicadores e IoT).
    Route::get('tecnologia/painel', PainelTiController::class)->middleware('permissao:painel_ti')->name('painel-ti');

    // Ferramentaria (pedido do usuário em 17/12/2026): Painel TV (Kanban), Ferramentas / moldes, Componentes (o mesmo
    // cadastro de Ordens de serviço › Componentes, na unidade Ferramentaria) e Etapas. Consulta para os perfis da
    // Ferramentaria; incluir/editar só o Administrador de Ferramentaria. Prioridade do componente e lotes de peças da OS
    // (estado, dividir, OK): ComponentesFerramentaria / LotesFerramentaria (o controlador confere quem pode).
    Route::prefix('ferramentaria')->name('ferramentaria.')->group(function () {
        Route::get('painel', PainelFerramentariaController::class)->middleware('permissao:ferr_painel')->name('painel');
        Route::middleware('permissao:ferr_ferramentas')->group(function () {
            Route::get('ferramentas', [FerramentaMoldeController::class, 'index'])->name('ferramentas');
            Route::middleware('perfil:admin_ferramentaria')->group(function () {
                Route::get('ferramentas/nova', [FerramentaMoldeController::class, 'form'])->name('ferramentas.create');
                Route::post('ferramentas', [FerramentaMoldeController::class, 'salvar'])->name('ferramentas.store');
                Route::get('ferramentas/{ferramenta}/editar', [FerramentaMoldeController::class, 'form'])->whereNumber('ferramenta')->name('ferramentas.edit');
                Route::put('ferramentas/{ferramenta}', [FerramentaMoldeController::class, 'salvar'])->whereNumber('ferramenta')->name('ferramentas.update');
            });
        });
        Route::middleware('permissao:ferr_componentes')->group(function () {
            Route::get('componentes', [ComponenteManutencaoController::class, 'index'])->name('componentes');
            Route::middleware('perfil:admin_ferramentaria')->group(function () {
                Route::get('componentes/novo', [ComponenteManutencaoController::class, 'form'])->name('componentes.create');
                Route::post('componentes', [ComponenteManutencaoController::class, 'salvar'])->name('componentes.store');
                Route::get('componentes/{componente}/editar', [ComponenteManutencaoController::class, 'form'])->whereNumber('componente')->name('componentes.edit');
                Route::put('componentes/{componente}', [ComponenteManutencaoController::class, 'salvar'])->whereNumber('componente')->name('componentes.update');
            });
        });
        Route::middleware('permissao:ferr_etapas')->group(function () {
            Route::get('etapas', [EtapaFerramentariaController::class, 'index'])->name('etapas');
            Route::middleware('perfil:admin_ferramentaria')->group(function () {
                Route::post('etapas', [EtapaFerramentariaController::class, 'salvar'])->name('etapas.store');
                Route::put('etapas/{etapa}', [EtapaFerramentariaController::class, 'salvar'])->whereNumber('etapa')->name('etapas.update');
            });
        });
        // Imagem do componente: quem vê a SS/OS ou o painel (o controlador confere).
        Route::get('componentes-os/{item}/imagem', [ComponenteKanbanController::class, 'imagem'])->whereNumber('item')
            ->middleware('permissao:os_solicitar,os_aprovar,solicitacoes_manutencao,os_almoxarifado,ferr_painel')->name('componentes.imagem');
        Route::middleware('permissao:solicitacoes_manutencao,os_aprovar,ferr_aprovar_projetos,ferr_aprovar_ferramentaria')->group(function () {
            Route::post('componentes-os/{item}/prioridade', [ComponenteKanbanController::class, 'prioridade'])->whereNumber('item')->name('componentes.prioridade');
            // Lotes de peças (17/12/2026): estado, dividir e OK — regra única LotesFerramentaria.
            Route::post('lotes/{lote}/estado', [ComponenteKanbanController::class, 'loteEstado'])->whereNumber('lote')->name('lotes.estado');
            Route::post('lotes/{lote}/dividir', [ComponenteKanbanController::class, 'dividir'])->whereNumber('lote')->name('lotes.dividir');
            Route::post('lotes/{lote}/ok', [ComponenteKanbanController::class, 'ok'])->whereNumber('lote')->name('lotes.ok');
            // "Passar peças para outra etapa" (encerramento no Painel TV, 18/12/2026): o OK com a quantidade.
            Route::post('lotes/{lote}/passar', [ComponenteKanbanController::class, 'passar'])->whereNumber('lote')->name('lotes.passar');
        });
    });
    Route::middleware('permissao:estoque')->prefix('tecnologia/estoque')->name('estoque.')->group(function () {
        Route::get('/', [EstoqueController::class, 'index'])->name('index');
        Route::get('relatorio', [EstoqueController::class, 'relatorio'])->name('relatorio');
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->group(function () {
            Route::get('novo', [EstoqueController::class, 'form'])->name('create');
            Route::post('/', [EstoqueController::class, 'salvar'])->name('store');
            Route::get('{produto}', [EstoqueController::class, 'form'])->whereNumber('produto')->name('edit');
            Route::put('{produto}', [EstoqueController::class, 'salvar'])->whereNumber('produto')->name('update');
            Route::post('{produto}/movimentar', [EstoqueController::class, 'movimentar'])->whereNumber('produto')->name('movimentar');
        });
    });
    Route::middleware('permissao:inventario_ti')->prefix('tecnologia/inventario')->name('inventario-ti.')->group(function () {
        Route::get('/', [InventarioTiController::class, 'index'])->name('index');
        Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->group(function () {
            Route::get('novo', [InventarioTiController::class, 'create'])->name('create');
            Route::post('/', [InventarioTiController::class, 'store'])->name('store');
            Route::get('{item}/editar', [InventarioTiController::class, 'edit'])->whereNumber('item')->name('edit');
            Route::put('{item}', [InventarioTiController::class, 'update'])->whereNumber('item')->name('update');
            Route::post('{item}/termo', [InventarioTiController::class, 'gerarTermo'])->whereNumber('item')
                ->middleware('perfil:admin_tecnologia')->name('gerar-termo');
            Route::post('{item}/licencas', [InventarioTiController::class, 'atribuirLicenca'])->whereNumber('item')->name('licencas.store');
            Route::post('{item}/licencas/{atribuicao}/remover', [InventarioTiController::class, 'removerAtribuicao'])->whereNumber(['item', 'atribuicao'])->name('licencas.remover');
            Route::get('tipos', [InventarioTiController::class, 'tipos'])->name('tipos');
            Route::post('tipos', [InventarioTiController::class, 'salvarTipo'])->name('tipos.store');
            Route::put('tipos/{tipo}', [InventarioTiController::class, 'salvarTipo'])->whereNumber('tipo')->name('tipos.update');
            Route::get('descricoes', [InventarioTiController::class, 'descricoes'])->name('descricoes');
            Route::post('descricoes', [InventarioTiController::class, 'salvarDescricao'])->name('descricoes.store');
            Route::put('descricoes/{descricao}', [InventarioTiController::class, 'salvarDescricao'])->whereNumber('descricao')->name('descricoes.update');
            // Termo de responsabilidade: só o Administrador de TI gera (com as testemunhas) e anula.
            Route::post('termos/{termo}/anular', [TermoResponsabilidadeController::class, 'anular'])->whereNumber('termo')
                ->middleware('perfil:admin_tecnologia')->name('termos.anular');
        });
        Route::get('{item}', [InventarioTiController::class, 'show'])->whereNumber('item')->name('show');
    });
    Route::get('tecnologia/meus-equipamentos', [TermoResponsabilidadeController::class, 'meus'])->name('inventario-ti.meus');
    Route::get('tecnologia/termos/{termo}', [TermoResponsabilidadeController::class, 'show'])->whereNumber('termo')->name('inventario-ti.termos.show');
    Route::post('tecnologia/termos/{termo}/assinar', [TermoResponsabilidadeController::class, 'assinar'])->whereNumber('termo')
        ->middleware('throttle:30,1')->name('inventario-ti.termos.assinar');
    Route::post('tecnologia/termos/{termo}/testemunhas/{ordem}/assinar', [TermoResponsabilidadeController::class, 'assinarTestemunha'])
        ->whereNumber(['termo', 'ordem'])->middleware('throttle:30,1')->name('inventario-ti.termos.testemunha.assinar');

    // Administração > Logins (só administradores; as URLs antigas "cadastros/logins" foram mantidas)
    // Segurança (só Administrador de Tecnologia): usuários, grupos, histórico de acessos e banco de dados.
    // As URLs antigas ("cadastros/logins" e "admin/banco") foram mantidas.
    Route::middleware('perfil:admin_tecnologia')->prefix('cadastros/logins')->name('cadastros.')->group(function () {
        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::post('usuarios/importar-entra', [UsuarioController::class, 'importarEntra'])->name('usuarios.importar-entra');
        Route::get('usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::post('usuarios/{usuario}/celulares/{token}/revogar', [UsuarioController::class, 'revogarCelular'])->whereNumber('token')->name('usuarios.revogar-celular');

        Route::get('grupos', [GrupoController::class, 'index'])->name('grupos.index');
        // Grupos de segurança do Entra ID (membros mantidos no Entra).
        Route::post('grupos/importar-entra', [GrupoController::class, 'importarEntra'])->name('grupos.importar-entra');
        Route::get('grupos/novo', [GrupoController::class, 'create'])->name('grupos.create');
        Route::post('grupos', [GrupoController::class, 'store'])->name('grupos.store');
        Route::get('grupos/{grupo}/editar', [GrupoController::class, 'edit'])->name('grupos.edit');
        Route::put('grupos/{grupo}', [GrupoController::class, 'update'])->name('grupos.update');

    });

    // Segurança › controle de acessos (dados pessoais): o Administrador de Tecnologia sempre; os outros só com a
    // permissão RESTRITA marcada num grupo ou direto no usuário (oee.permissoes_restritas; o "*" não cobre).
    Route::prefix('cadastros/logins')->name('cadastros.')->group(function () {
        Route::get('acessos', AcessoController::class)->middleware('permissao:seguranca_historico')->name('acessos');
        Route::get('painel', PainelAcessosController::class)->middleware('permissao:seguranca_painel')->name('painel-acessos');
        Route::get('paginas', AcessoPaginaController::class)->middleware('permissao:seguranca_paginas')->name('acessos-paginas');
        // Auditoria de acessos (17/12/2026): o que cada usuário abre e por quê (só leitura).
        Route::middleware('permissao:seguranca_auditoria')->group(function () {
            Route::get('auditoria', [AuditoriaAcessosController::class, 'index'])->name('auditoria');
            Route::get('auditoria/usuarios/{usuario}', [AuditoriaAcessosController::class, 'usuario'])->name('auditoria.usuario');
            Route::post('auditoria/usuarios/{usuario}/revisar', [AuditoriaAcessosController::class, 'revisar'])->name('auditoria.revisar');
        });
        Route::middleware('permissao:seguranca_sessoes')->group(function () {
            Route::get('sessoes', [SessaoController::class, 'index'])->name('sessoes');
            Route::post('sessoes/{chave}/encerrar', [SessaoController::class, 'encerrar'])->where('chave', '[0-9a-f]{64}')->name('sessoes.encerrar');
            Route::post('sessoes/celulares/{token}/revogar', [SessaoController::class, 'revogarCelular'])->whereNumber('token')->name('sessoes.revogar-celular');
        });
    });

    // Segurança › Controle de APIs (21/12/2026): catálogo, uso, erros e suspender/reativar (permissão restrita).
    Route::middleware('permissao:seguranca_apis')->prefix('admin/apis')->name('admin.apis')->group(function () {
        Route::get('/', [ControleApisController::class, 'index']);
        Route::post('situacao', [ControleApisController::class, 'situacao'])->name('.situacao');
    });

    // Segurança › Monitoramento de APIs (21/12/2026): APIs externas — verificação, incidentes, consumidores e chaves.
    // Emitir/revogar chave: só o Administrador de Tecnologia (conferido no controlador).
    Route::middleware('permissao:seguranca_apis')->prefix('admin/monitor-apis')->name('admin.monitor-apis')->group(function () {
        Route::get('/', [MonitorApisController::class, 'index']);
        Route::get('nova', [MonitorApisController::class, 'criar'])->name('.criar');
        Route::post('/', [MonitorApisController::class, 'salvar'])->name('.salvar');
        Route::get('{api}', [MonitorApisController::class, 'ver'])->whereNumber('api')->name('.ver');
        Route::get('{api}/editar', [MonitorApisController::class, 'editar'])->whereNumber('api')->name('.editar');
        Route::put('{api}', [MonitorApisController::class, 'atualizar'])->whereNumber('api')->name('.atualizar');
        Route::post('{api}/verificar', [MonitorApisController::class, 'verificar'])->whereNumber('api')->name('.verificar');
        Route::post('{api}/endpoints', [MonitorApisController::class, 'salvarEndpoint'])->whereNumber('api')->name('.endpoints.salvar');
        Route::put('{api}/endpoints/{endpoint}', [MonitorApisController::class, 'atualizarEndpoint'])->whereNumber(['api', 'endpoint'])->name('.endpoints.atualizar');
        Route::post('{api}/endpoints/{endpoint}/remover', [MonitorApisController::class, 'removerEndpoint'])->whereNumber(['api', 'endpoint'])->name('.endpoints.remover');
        Route::post('incidentes/{incidente}/reconhecer', [MonitorApisController::class, 'reconhecer'])->whereNumber('incidente')->name('.incidentes.reconhecer');
        Route::post('incidentes/{incidente}/encerrar', [MonitorApisController::class, 'encerrar'])->whereNumber('incidente')->name('.incidentes.encerrar');
        Route::post('consumidores', [MonitorApisController::class, 'incluirConsumidor'])->name('.consumidores.incluir');
        Route::put('consumidores/{consumidor}', [MonitorApisController::class, 'atualizarConsumidor'])->whereNumber('consumidor')->name('.consumidores.atualizar');
        Route::post('chaves', [MonitorApisController::class, 'emitirChave'])->name('.chaves.emitir');
        Route::post('chaves/{chave}/revogar', [MonitorApisController::class, 'revogarChave'])->whereNumber('chave')->name('.chaves.revogar');
    });

    Route::middleware('perfil:admin_tecnologia')->prefix('admin')->name('admin.')->group(function () {
        Route::get('banco', BancoController::class)->name('banco');
        Route::post('banco/sincronizar', [BancoController::class, 'sincronizar'])->name('banco.sincronizar');
        // Periodicidade da sincronização de cada tabela (agendador do Laravel).
        Route::put('banco/agendas/{chave}', [BancoController::class, 'salvarAgenda'])->name('banco.agenda');
        // Botão da tela: sincroniza em etapas curtas (JSON), sem estourar o tempo limite do IIS.
        Route::post('banco/sincronizar/etapa', [BancoController::class, 'etapa'])->name('banco.sincronizar.etapa');
        // Aplicativo Android: publicar o APK (os celulares se atualizam pelo portal).
        Route::get('aplicativo', [AplicativoController::class, 'index'])->name('aplicativo');
        Route::post('aplicativo', [AplicativoController::class, 'store'])->name('aplicativo.store');
        Route::put('aplicativo/{versao}', [AplicativoController::class, 'update'])->whereNumber('versao')->name('aplicativo.update');
        Route::get('aplicativo/{versao}/apk', [AplicativoController::class, 'baixar'])->whereNumber('versao')->name('aplicativo.baixar');
        // Excluir versão DESATIVADA: apaga o .apk do servidor; a linha fica como histórico.
        Route::delete('aplicativo/{versao}', [AplicativoController::class, 'destroy'])->whereNumber('versao')->name('aplicativo.destroy');
        // Portaria: importação do histórico da Intranet antiga (em etapas, JSON) e De-Para das pessoas.
        Route::get('portaria/importar', [ImportacaoPortariaController::class, 'index'])->name('portaria.importar');
        Route::post('portaria/importar/etapa', [ImportacaoPortariaController::class, 'etapa'])->name('portaria.importar.etapa');
        Route::post('portaria/de-para/planilha', [ImportacaoPortariaController::class, 'carregarPlanilha'])->name('portaria.de-para.planilha');
        Route::post('portaria/de-para', [ImportacaoPortariaController::class, 'salvarDePara'])->name('portaria.de-para.salvar');
        // Biblioteca: importação da Intranet antiga (INF_BIBLI_*, em etapas, JSON) e das capas.
        Route::get('biblioteca/importar', [ImportacaoBibliotecaController::class, 'index'])->name('biblioteca.importar');
        Route::post('biblioteca/importar/etapa', [ImportacaoBibliotecaController::class, 'etapa'])->name('biblioteca.importar.etapa');
        // Integra: importação do histórico da Intranet 4 (em etapas, JSON) e De-Para dos grupos (público das postagens).
        Route::get('integra/importar', [ImportacaoIntegraController::class, 'index'])->name('integra.importar');
        Route::post('integra/importar/etapa', [ImportacaoIntegraController::class, 'etapa'])->name('integra.importar.etapa');
        Route::post('integra/de-para-grupos', [ImportacaoIntegraController::class, 'salvarDeParaGrupo'])->name('integra.de-para-grupos.salvar');
        // De-Para pela planilha: baixar (grupos, usuários, grupos do Entra ID), enviar preenchida e aplicar nas postagens.
        Route::get('integra/de-para/planilha', [ImportacaoIntegraController::class, 'planilha'])->name('integra.de-para.planilha');
        Route::post('integra/de-para/planilha', [ImportacaoIntegraController::class, 'importarPlanilha'])->name('integra.de-para.importar');
        Route::post('integra/de-para/aplicar', [ImportacaoIntegraController::class, 'aplicar'])->name('integra.de-para.aplicar');
        // Conferência antes da produção: o que um usuário vê na Intranet × no portal, com o motivo de cada diferença.
        Route::get('integra/visibilidade', [ImportacaoIntegraController::class, 'conferirVisibilidade'])->name('integra.visibilidade');
        // Parâmetros do Teams (09/12/2026): conta remetente, envio de mensagem e histórico. O retorno precisa estar nos
        // URIs de redirecionamento do registro do app no Entra ID.
        Route::get('teams', [TeamsController::class, 'index'])->name('teams');
        Route::post('teams/conectar', [TeamsController::class, 'conectar'])->name('teams.conectar');
        Route::get('teams/retorno', [TeamsController::class, 'retorno'])->name('teams.retorno');
        Route::post('teams/desconectar', [TeamsController::class, 'desconectar'])->name('teams.desconectar');
        Route::get('teams/grupos', [TeamsController::class, 'grupos'])->name('teams.grupos');
        Route::post('teams/enviar', [TeamsController::class, 'enviar'])->middleware('throttle:30,1')->name('teams.enviar');
        Route::put('teams/gatilhos/{gatilho}', [TeamsController::class, 'salvarGatilho'])->whereNumber('gatilho')->name('teams.gatilhos.salvar');
        // Bot do Teams (18/12/2026): pacote do app (manifest + ícones) para o Centro de administração do Teams.
        Route::get('teams/bot/pacote', [TeamsController::class, 'pacoteBot'])->name('teams.bot.pacote');
        // Servidor de e-mail (SMTP) do portal (14/12/2026): só o Administrador de Tecnologia.
        Route::get('smtp', [SmtpController::class, 'index'])->name('smtp');
        // Sincronização com o Entra ID (18/12/2026): agenda, espelho da situação, execuções e histórico.
        Route::get('entra-id', [SincronizacaoEntraController::class, 'index'])->name('entra');
        Route::put('entra-id', [SincronizacaoEntraController::class, 'salvar'])->name('entra.salvar');
        Route::post('entra-id/executar', [SincronizacaoEntraController::class, 'executar'])->name('entra.executar');
        Route::put('smtp', [SmtpController::class, 'salvar'])->name('smtp.salvar');
        Route::post('smtp/testar', [SmtpController::class, 'testar'])->middleware('throttle:10,1')->name('smtp.testar');
        // Dispositivos IoT e Centros de custo: na aba Segurança, só o Administrador de Tecnologia (pedido do usuário em 04/12/2026).
        Route::get('dispositivos-iot', [DispositivoIotController::class, 'index'])->name('iot.index');
        Route::get('dispositivos-iot/novo', [DispositivoIotController::class, 'create'])->name('iot.create');
        Route::post('dispositivos-iot', [DispositivoIotController::class, 'store'])->name('iot.store');
        Route::get('dispositivos-iot/{dispositivo}/editar', [DispositivoIotController::class, 'edit'])->name('iot.edit');
        Route::put('dispositivos-iot/{dispositivo}', [DispositivoIotController::class, 'update'])->name('iot.update');
        Route::get('centros-de-custo', [CentroCustoController::class, 'index'])->name('centros-custo.index');
        Route::get('centros-de-custo/novo', [CentroCustoController::class, 'create'])->name('centros-custo.create');
        Route::post('centros-de-custo', [CentroCustoController::class, 'store'])->name('centros-custo.store');
        Route::get('centros-de-custo/{centro}/editar', [CentroCustoController::class, 'edit'])->name('centros-custo.edit');
        Route::put('centros-de-custo/{centro}', [CentroCustoController::class, 'update'])->name('centros-custo.update');
    });

    // Administração / cadastros (Administrador de Produção ou de Tecnologia; cada um vê as unidades dele)
    Route::middleware('perfil:admin_producao,admin_tecnologia,admin_ferramentaria')->prefix('admin')->name('admin.')->group(function () {
        // Calendários de dias úteis (anuais, por unidade).
        Route::get('calendarios', [CalendarioController::class, 'index'])->name('calendarios.index');
        Route::post('calendarios', [CalendarioController::class, 'store'])->name('calendarios.store');
        Route::get('calendarios/{calendario}', [CalendarioController::class, 'show'])->whereNumber('calendario')->name('calendarios.show');
        Route::put('calendarios/{calendario}', [CalendarioController::class, 'update'])->whereNumber('calendario')->name('calendarios.update');
        Route::post('calendarios/{calendario}/dia', [CalendarioController::class, 'salvarDia'])->whereNumber('calendario')->name('calendarios.dia');
        Route::post('calendarios/{calendario}/proximo-ano', [CalendarioController::class, 'proximoAno'])->whereNumber('calendario')->name('calendarios.proximo-ano');

        Route::get('maquinas', [MaquinaController::class, 'index'])->name('maquinas.index');
        Route::get('maquinas/nova', [MaquinaController::class, 'create'])->name('maquinas.create');
        Route::post('maquinas', [MaquinaController::class, 'store'])->name('maquinas.store');
        Route::get('maquinas/{maquina}/editar', [MaquinaController::class, 'edit'])->name('maquinas.edit');
        Route::put('maquinas/{maquina}', [MaquinaController::class, 'update'])->name('maquinas.update');

        Route::get('plantas-e-linhas', [EstruturaController::class, 'index'])->name('estrutura');
        Route::post('plantas', [EstruturaController::class, 'salvarPlanta'])->name('estrutura.plantas.store');
        Route::put('plantas/{planta}', [EstruturaController::class, 'atualizarPlanta'])->name('estrutura.plantas.update');
        Route::post('edificacoes', [EstruturaController::class, 'salvarEdificacao'])->name('estrutura.edificacoes.store');
        Route::put('edificacoes/{edificacao}', [EstruturaController::class, 'atualizarEdificacao'])->name('estrutura.edificacoes.update');
        Route::post('linhas', [EstruturaController::class, 'salvarLinha'])->name('estrutura.linhas.store');
        Route::put('linhas/{linha}', [EstruturaController::class, 'atualizarLinha'])->name('estrutura.linhas.update');

        Route::get('legendas', [LegendaController::class, 'index'])->name('legendas.index');
        Route::get('legendas/nova', [LegendaController::class, 'create'])->name('legendas.create');
        Route::post('legendas', [LegendaController::class, 'store'])->name('legendas.store');
        Route::get('legendas/{legenda}/editar', [LegendaController::class, 'edit'])->name('legendas.edit');
        Route::put('legendas/{legenda}', [LegendaController::class, 'update'])->name('legendas.update');
    });
});
