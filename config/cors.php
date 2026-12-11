<?php

/*
 * CORS desligado de propósito: nenhuma rota do portal responde a outro site pelo navegador. O aplicativo Android e o
 * Integrador MQTT não são navegadores (não precisam de CORS) e o portal e o site público são a mesma origem.
 * Sem este arquivo valeria o padrão do Laravel ("api/*" aberto para qualquer origem) — hoje sem efeito porque a API
 * fica em oee/api, mas bastaria mudar o prefixo para abrir a API a qualquer site.
 */
return [
    'paths' => [],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
