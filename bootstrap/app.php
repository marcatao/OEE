<?php

use App\Http\Middleware\AutenticaAplicativo;
use App\Http\Middleware\AutenticaIntegradorIot;
use App\Http\Middleware\CabecalhosSeguranca;
use App\Http\Middleware\ControleApi;
use App\Http\Middleware\ExigePerfil;
use App\Http\Middleware\ExigePermissao;
use App\Http\Middleware\RaizDaSubpasta;
use App\Http\Middleware\RegistrarAcessoPagina;
use App\Http\Middleware\SitePublico;
use App\Http\Middleware\UsuarioAtivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    // Raiz de www.alumbra.com.br = site público (routes/site.php, sem login); o portal fica todo em /oee
    // (rotas web em /oee/..., API do app e do integrador em /oee/api/...).
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'oee/api',
        commands: __DIR__.'/../routes/console.php',
        health: '/oee/up',
        then: function () {
            Route::middleware('web')->prefix('oee')->group(base_path('routes/web.php'));
            // Por último: o site tem a rota "/" e a página 404 (fallback) de tudo o que não é do portal.
            Route::middleware(SitePublico::class)->group(base_path('routes/site.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Antes do roteamento: "/OEE/..." (outra grafia) vira "/oee/..." (as rotas e o cookie diferenciam maiúsculas).
        $middleware->prepend(RaizDaSubpasta::class);
        $middleware->append(CabecalhosSeguranca::class);
        // UsuarioAtivo derruba quem foi desativado; depois, cada página aberta vai para acessos_paginas (Segurança).
        $middleware->web(append: [UsuarioAtivo::class, RegistrarAcessoPagina::class]);
        // Controle de APIs (Segurança): suspensão e contagem de cada chamada às APIs do catálogo (config/apis.php).
        $middleware->api(prepend: [ControleApi::class]);
        $middleware->alias([
            'controle-api' => ControleApi::class,
            'perfil' => ExigePerfil::class,
            'permissao' => ExigePermissao::class,
            'aplicativo' => AutenticaAplicativo::class,
            'integrador' => AutenticaIntegradorIot::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        // Proxies confiáveis (TRUSTED_PROXIES no .env) ficam em config/trustedproxy.php: aqui o .env ainda não foi lido.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('oee/api/*') || $request->expectsJson(),
        );
    })->create();
