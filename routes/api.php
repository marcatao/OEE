<?php

use App\Http\Controllers\Aplicativo\ApiAplicativoController;
use App\Http\Controllers\Aplicativo\ConsumoMateriaisAplicativoController;
use App\Http\Controllers\Aplicativo\EscalonamentoAplicativoController;
use App\Http\Controllers\Aplicativo\InicioAplicativoController;
use App\Http\Controllers\Aplicativo\MaquinasAplicativoController;
use App\Http\Controllers\Aplicativo\OrdensServicoAplicativoController as OsApp;
use App\Http\Controllers\Aplicativo\PerdasAplicativoController;
use App\Http\Controllers\IntegradorIotController;
use App\Http\Controllers\MonitorApisApiController;
use App\Http\Controllers\TeamsBotController;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use Illuminate\Support\Facades\Route;

/*
 * API do aplicativo Android (app-movel/). Prefixo /api (ex.: https://www.alumbra.com.br/oee/api/app/eu).
 * Tudo, menos a troca do código de login, exige o token do app (middleware "aplicativo"), e cada consulta usa as
 * mesmas permissões e escopos de unidade das telas do portal.
 */
Route::prefix('app')->name('api.app.')->group(function () {
    Route::post('token', [ApiAplicativoController::class, 'token'])->middleware('throttle:20,1,app-token')->name('token');

    // Limite por usuário (depois do token): o app consulta a cada poucos segundos.
    Route::middleware(['aplicativo', 'throttle:300,1'])->group(function () {
        Route::get('eu', [ApiAplicativoController::class, 'eu'])->name('eu');
        Route::post('sair', [ApiAplicativoController::class, 'sair'])->name('sair');
        // Atualização do app pelo portal (qualquer usuário logado no app): versão mais nova e o APK dela.
        Route::get('versao', [ApiAplicativoController::class, 'versao'])->name('versao');
        Route::get('versao/apk', [ApiAplicativoController::class, 'apk'])->middleware('throttle:10,1,app-apk')->name('versao.apk');
        // Início e perfil (app 0.27.0+): painéis, Integra, cardápio e a foto (também no Entra ID).
        Route::get('inicio', [InicioAplicativoController::class, 'index'])->name('inicio');
        Route::get('usuarios/{usuario}/foto', [InicioAplicativoController::class, 'foto'])->whereNumber('usuario')->name('usuarios.foto');
        Route::post('perfil', [InicioAplicativoController::class, 'salvarPerfil'])->name('perfil');
        Route::post('perfil/foto', [InicioAplicativoController::class, 'salvarFoto'])->middleware('throttle:10,1,app-foto')->name('perfil.foto');
        Route::middleware('permissao:integra')->group(function () {
            Route::get('integra/{postagem}', [InicioAplicativoController::class, 'postagem'])->whereNumber('postagem')->name('integra.show');
            Route::get('integra/imagens/{imagem}', [InicioAplicativoController::class, 'imagemIntegra'])->whereNumber('imagem')->name('integra.imagem');
        });
        Route::middleware('permissao:cardapio')->group(function () {
            Route::get('cardapio/imagem', [InicioAplicativoController::class, 'imagemCardapio'])->name('cardapio.imagem');
            Route::post('cardapio/light', [InicioAplicativoController::class, 'pedirLight'])->name('cardapio.light');
            Route::post('cardapio/light/cancelar', [InicioAplicativoController::class, 'cancelarLight'])->name('cardapio.light.cancelar');
        });

        // Escalonamento da Manutenção (app 0.31.0+): alerta que toca para o Gestor de Manutenção e o Diretor Industrial
        // até "Ciente" ou o chamado ser atendido/concluído (App\Services\Manutencao\EscalonamentoManutencao).
        Route::middleware('perfil:gestor_manutencao,diretor_industrial')->group(function () {
            Route::get('escalonamentos', [EscalonamentoAplicativoController::class, 'index'])->name('escalonamentos');
            Route::post('escalonamentos/{escalonamento}/ciente', [EscalonamentoAplicativoController::class, 'ciente'])->whereNumber('escalonamento')->name('escalonamentos.ciente');
        });

        // Função "Máquinas": só quem tem o perfil OPERADOR no login (e a permissão de apontamento real).
        Route::middleware(['perfil:operador', 'permissao:apontamentos'])->group(function () {
            Route::get('maquinas', [MaquinasAplicativoController::class, 'index'])->name('maquinas');
            Route::get('maquinas/{maquina}', [MaquinasAplicativoController::class, 'show'])->whereNumber('maquina')->name('maquinas.show');
            Route::get('ops', [MaquinasAplicativoController::class, 'ops'])->name('ops');
            Route::post('maquinas/{maquina}/op', [MaquinasAplicativoController::class, 'op'])->whereNumber('maquina')->name('maquinas.op');
            Route::post('maquinas/{maquina}/dividir-parada', [MaquinasAplicativoController::class, 'dividirParada'])->whereNumber('maquina')->name('maquinas.dividir-parada');
            // Operador responsável da máquina (App\Services\OperadorResponsavel, a mesma regra da aba "Operadores" da OP).
            Route::get('maquinas/{maquina}/operadores', [MaquinasAplicativoController::class, 'operadores'])->whereNumber('maquina')->name('maquinas.operadores');
            Route::post('maquinas/{maquina}/operador', [MaquinasAplicativoController::class, 'operador'])->whereNumber('maquina')->name('maquinas.operador');
            Route::post('apontamentos/{apontamento}/motivo', [MaquinasAplicativoController::class, 'motivo'])->whereNumber('apontamento')->name('apontamentos.motivo');
            Route::get('apontamentos/{apontamento}', [MaquinasAplicativoController::class, 'apontamento'])->whereNumber('apontamento')->name('apontamentos.show');
            Route::post('apontamentos/{apontamento}/op', [MaquinasAplicativoController::class, 'opDoApontamento'])->whereNumber('apontamento')->name('apontamentos.op');
            Route::post('ferramentas/{ferramenta}/cavidades', [MaquinasAplicativoController::class, 'cavidades'])->whereNumber('ferramenta')->name('ferramentas.cavidades');
            // Detalhes da OP (kardex, empenhos, engenharia): a mesma permissão da tela da OP no portal.
            Route::get('ops/{ordem}/detalhes', [MaquinasAplicativoController::class, 'detalhesOp'])->whereNumber('ordem')
                ->middleware('permissao:ordens_producao')->name('ops.detalhes');
            // Apontamento de consumo de materiais (antes o papel "Requisição de Material"): empenho da OP atual da máquina.
            Route::get('maquinas/{maquina}/consumos', [ConsumoMateriaisAplicativoController::class, 'index'])->whereNumber('maquina')->name('maquinas.consumos');
            Route::post('maquinas/{maquina}/consumos', [ConsumoMateriaisAplicativoController::class, 'store'])->whereNumber('maquina')->name('maquinas.consumos.store');
            Route::post('consumos/{consumo}/editar', [ConsumoMateriaisAplicativoController::class, 'update'])->whereNumber('consumo')->name('consumos.update');
            Route::delete('consumos/{consumo}', [ConsumoMateriaisAplicativoController::class, 'destroy'])->whereNumber('consumo')->name('consumos.destroy');
            // Apontamento de perdas da OP (calculadora pelo PU): a mesma regra e permissão da aba da OP no portal.
            Route::middleware('permissao:perdas_op')->group(function () {
                Route::get('ops/{ordem}/perdas', [PerdasAplicativoController::class, 'index'])->whereNumber('ordem')->name('ops.perdas');
                Route::post('ops/{ordem}/perdas', [PerdasAplicativoController::class, 'store'])->whereNumber('ordem')->name('ops.perdas.store');
                Route::delete('perdas/{perda}', [PerdasAplicativoController::class, 'destroy'])->whereNumber('perda')->name('perdas.destroy');
            });
        });

        // Ordens de serviço: quem tem um perfil de MANTENEDOR (oee.mantenedores_area) ou de SOLICITANTE (perfil que
        // "solicita" em alguma unidade; 15/12/2026: vê as SS/OS dele e do centro de custo e abre SS), mais as mesmas
        // permissões das telas de OS do portal. Avaliar/assumir/apontar continuam só com os_aprovar/solicitacoes_manutencao.
        Route::prefix('os')->name('os.')->middleware('perfil:'.implode(',', OrdensServicoAplicativo::perfisComOs()))->group(function () {
            Route::middleware('permissao:os_solicitar,os_aprovar,solicitacoes_manutencao,os_almoxarifado')->group(function () {
                Route::get('resumo', [OsApp::class, 'resumo'])->name('resumo');
                // app 0.30.0+: "Meus chamados" (SS e OS que o usuário vê: as dele e as do centro de custo).
                Route::get('chamados', [OsApp::class, 'chamados'])->name('chamados');
                Route::get('solicitacoes', [OsApp::class, 'solicitacoes'])->name('solicitacoes');
                // app 0.33.0+: detalhe da SS só para leitura (a própria ou uma que o usuário vê).
                Route::get('solicitacoes/{solicitacao}', [OsApp::class, 'detalheSs'])->whereNumber('solicitacao')->name('solicitacoes.detalhe');
                Route::get('formulario', [OsApp::class, 'formulario'])->name('formulario');
                Route::post('solicitacoes', [OsApp::class, 'abrir'])->name('abrir');
                Route::get('solicitantes', [OsApp::class, 'solicitantes'])->name('solicitantes');
                Route::get('usuarios/{usuario}/foto', [OsApp::class, 'foto'])->whereNumber('usuario')->name('usuarios.foto');
                Route::get('ordens/{ordem}', [OsApp::class, 'show'])->whereNumber('ordem')->name('show');
                // Foto ou vídeo da abertura da SS (o controlador confere se o usuário vê a SS).
                Route::get('solicitacoes/anexos/{anexo}', [OsApp::class, 'anexo'])->whereNumber('anexo')->name('solicitacoes.anexo');
                // app 0.25.0+: "Ver imagens" e "Ver chat" da OS (as mesmas regras do portal: só quem vê a OS).
                Route::get('ordens/{ordem}/imagens', [OsApp::class, 'galeria'])->whereNumber('ordem')->name('galeria');
                Route::get('ordens/{ordem}/conversa', [OsApp::class, 'conversa'])->whereNumber('ordem')->name('conversa');
                Route::post('ordens/{ordem}/conversa', [OsApp::class, 'enviarMensagem'])->whereNumber('ordem')->name('conversa.enviar');
                Route::get('interacoes/anexos/{anexo}', [OsApp::class, 'anexoInteracao'])->whereNumber('anexo')->name('interacoes.anexo');
            });
            Route::middleware('permissao:os_aprovar')->group(function () {
                // "Avaliar SS" (app 0.18.0+): revisão com os campos do portal, aprovar gerando a OS ou rejeitar.
                Route::get('solicitacoes/{solicitacao}/revisao', [OsApp::class, 'revisao'])->whereNumber('solicitacao')->name('revisao');
                Route::post('solicitacoes/{solicitacao}/aprovar', [OsApp::class, 'aprovar'])->whereNumber('solicitacao')->name('aprovar');
                // "Só salvar as alterações" (app 0.32.0+): grava a revisão sem aprovar (o "Só salvar" do portal).
                Route::post('solicitacoes/{solicitacao}/salvar', [OsApp::class, 'salvarRevisao'])->whereNumber('solicitacao')->name('salvar');
                Route::post('solicitacoes/{solicitacao}/assumir', [OsApp::class, 'assumir'])->whereNumber('solicitacao')->name('assumir');
                Route::get('alerta', [OsApp::class, 'alerta'])->name('alerta');
                Route::post('solicitacoes/{solicitacao}/recusar', [OsApp::class, 'recusar'])->whereNumber('solicitacao')->name('recusar');
                Route::post('solicitacoes/{solicitacao}/rejeitar', [OsApp::class, 'rejeitar'])->whereNumber('solicitacao')->name('rejeitar');
            });
            Route::middleware('permissao:solicitacoes_manutencao,os_aprovar')->group(function () {
                Route::get('ordens', [OsApp::class, 'ordens'])->name('ordens');
                Route::get('avaliacoes', [OsApp::class, 'avaliacoes'])->name('avaliacoes');
                Route::post('ordens/{ordem}/iniciar', [OsApp::class, 'iniciar'])->whereNumber('ordem')->name('iniciar');
                Route::post('ordens/{ordem}/acao', [OsApp::class, 'acao'])->whereNumber('ordem')->name('acao');
                Route::post('ordens/{ordem}/checklist', [OsApp::class, 'checklist'])->whereNumber('ordem')->name('checklist');
                Route::post('ordens/{ordem}/mantenedores', [OsApp::class, 'adicionarMantenedor'])->whereNumber('ordem')->name('mantenedores');
                Route::post('ordens/{ordem}/mantenedores/remover', [OsApp::class, 'removerMantenedor'])->whereNumber('ordem')->name('mantenedores.remover');
                Route::post('ordens/{ordem}/avaliar', [OsApp::class, 'avaliar'])->whereNumber('ordem')->name('avaliar');
                Route::post('apontamentos/{apontamento}/encerrar', [OsApp::class, 'encerrar'])->whereNumber('apontamento')->name('encerrar');
                // app 0.25.0+: quadro Estoque da OS e "Lançar horas manualmente" (as mesmas regras do portal).
                Route::post('ordens/{ordem}/estoque', [OsApp::class, 'incluirEstoque'])->whereNumber('ordem')->name('estoque.incluir');
                Route::post('estoque/{item}/remover', [OsApp::class, 'removerEstoque'])->whereNumber('item')->name('estoque.remover');
                Route::post('ordens/{ordem}/horas', [OsApp::class, 'lancarHoras'])->whereNumber('ordem')->name('horas');
            });
        });
    });
});

// Integrador MQTT (marcatao/MQTT): depois de gravar os apontamentos reais do IoT no banco, pede ao portal a SS
// automática dos apontamentos novos ou com a legenda trocada. Token em IOT_TOKEN (middleware "integrador").
Route::post('iot/apontamentos/processar', [IntegradorIotController::class, 'processar'])
    // limite antes do token: tentativas com token errado também contam
    ->middleware(['throttle:120,1', 'integrador'])->name('api.iot.processar');

// Bot do Teams (avaliação da SS com botões, 18/12/2026): a Microsoft chama com o token dela (conferido no controlador).
Route::post('teams/bot', [TeamsBotController::class, 'receber'])->middleware('throttle:240,1')->name('api.teams.bot');

// Segurança › Monitoramento de APIs (21/12/2026): as APIs monitoradas enviam os seus acessos e conferem as chaves de
// consumo emitidas no portal. Sem login: chave de TELEMETRIA da própria API (Authorization: Bearer), conferida no
// controlador. /oee/api/monitor/v1/...
Route::prefix('monitor/v1')->name('api.monitor.')->middleware('throttle:120,1')->group(function () {
    Route::post('telemetria', [MonitorApisApiController::class, 'telemetria'])->name('telemetria');
    Route::post('chaves/validar', [MonitorApisApiController::class, 'validar'])->name('chaves.validar');
});
