<?php

use App\Http\Controllers\Site\FormulariosSiteController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

/*
 * Site público da Alumbra (raiz de www.alumbra.com.br): livre, sem login, sem sessão. As páginas vêm do site estático
 * (repositório Site-Novo, pasta alumbra-site) em resources/site; o portal fica em /oee (routes/web.php).
 * Endereços com barra no final, como no site original (ex.: /produtos/bliss-pro/).
 */
$slug = '[a-z0-9-]+';

Route::name('site.')->group(function () use ($slug) {
    Route::get('/', [SiteController::class, 'pagina'])->name('inicio');
    Route::get('robots.txt', [SiteController::class, 'robots'])->name('robots');

    Route::get('empresa', [SiteController::class, 'pagina'])->name('empresa');
    Route::get('eco', [SiteController::class, 'pagina'])->name('eco');
    Route::get('contato', [SiteController::class, 'pagina'])->name('contato');
    Route::get('trabalhe-conosco', [SiteController::class, 'pagina'])->name('trabalhe-conosco');

    // Linhas de produto (/produtos/bliss-pro/), representantes por estado (/representantes/sp/), manuais e documentos.
    Route::get('produtos/{linha?}', [SiteController::class, 'pagina'])->where('linha', $slug)->name('produtos');
    Route::get('representantes/{uf?}', [SiteController::class, 'pagina'])->where('uf', '[a-z]{2}')->name('representantes');
    Route::get('manuais/{manual?}', [SiteController::class, 'pagina'])->where('manual', $slug)->name('manuais');
    Route::get('documentos/{documento?}', [SiteController::class, 'pagina'])->where('documento', $slug)->name('documentos');

    // Formulário de contato (base de leads, site_contatos; atendimento no Webmaster › Contato). Regra única
    // ContatosSite::receber, com a proteção dos formulários do site (abaixo); limite site-contato por IP.
    Route::post('contato/enviar', [FormulariosSiteController::class, 'contato'])
        ->middleware('throttle:site-contato')->name('contato.enviar');

    // Políticas de privacidade (português, espanhol, inglês) e a do aplicativo Alumbra Smart XControl.
    foreach (['politica-privacidade-alumbra', 'politica-privacidad-alumbra', 'policy-privacy-alumbra',
        'politica-de-privacidade-alumbra-smart-xcontrol'] as $politica) {
        Route::get($politica, [SiteController::class, 'pagina'])->name('politica.'.$politica);
    }

    // Formulários do site tratados pelo portal (Webmaster): token do envio e currículo do Trabalhe conosco (o contato é o
    // contato/enviar acima). Sem sessão (sem CSRF): token assinado + armadilha + limite por IP (AppServiceProvider).
    Route::get('site-api/formulario', [FormulariosSiteController::class, 'token'])->middleware(['controle-api', 'throttle:site-token'])->name('api.token');
    Route::post('site-api/curriculo', [FormulariosSiteController::class, 'curriculo'])->middleware(['controle-api', 'throttle:site-curriculo'])->name('api.curriculo');

    // Tudo o que não é rota do site, em qualquer método: endereços antigos (301) e o 404 do site. Fora o /oee: lá o
    // Laravel responde como sempre (404 do portal, 405 para método errado).
    Route::any('{caminho}', [SiteController::class, 'naoEncontrada'])->where('caminho', '(?!oee(?:/|$)).*')
        ->fallback()->name('nao-encontrada');
});
