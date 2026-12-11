<?php

/*
 * Site público da Alumbra (raiz de www.alumbra.com.br, sem login). Origem: repositório Site-Novo, pasta alumbra-site.
 * Páginas em resources/site (uma pasta com index.html por endereço); css, js, img, fonts, dados e sitemap.xml em
 * public/. O portal fica em /oee.
 */
return [
    // Pasta com as páginas (index.html por endereço, 404.html e rewritemaps.config dos endereços antigos).
    'pasta' => env('SITE_PASTA', resource_path('site')),

    // true = o Google pode indexar (robots.txt aberto, sem "noindex"). false = cópia de teste, fechada para buscadores.
    'indexavel' => (bool) env('SITE_INDEXAVEL', true),

    // Endereço público do site (sitemap e robots.txt).
    'url' => rtrim((string) env('SITE_URL', 'https://www.alumbra.com.br'), '/'),

    // Cabeçalhos do web.config de produção do site original. challenges.cloudflare.com = verificação anti-robô do
    // formulário de contato; gerenciador.alumbra.com.br = gerenciador de conteúdo (formulário e representantes).
    'csp' => env('SITE_CSP', "default-src 'self'; img-src 'self' data: https://www.alumbra.com.br; font-src 'self' data:; "
        ."style-src 'self' 'unsafe-inline'; script-src 'self' https://challenges.cloudflare.com; "
        ."connect-src 'self' https://www.alumbra.com.br https://gerenciador.alumbra.com.br; "
        ."frame-src https://challenges.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"),

    // Cache no navegador das páginas (segundos): 5 minutos, como no site original.
    'cache_segundos' => 300,
];
