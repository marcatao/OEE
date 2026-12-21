<?php

/*
 * Segurança › Controle de APIs: as APIs que o portal OFERECE (chamadas por outros sistemas). Cada uma é o conjunto de
 * rotas cujo NOME começa com `rotas`; os endpoints são lidos das rotas (sempre atualizados). Ao criar uma API nova,
 * acrescente aqui e ponha o middleware `controle-api` nas rotas que não estão no grupo `api` (o grupo `api` já tem).
 */
return [
    'catalogo' => [
        'app' => [
            'nome' => 'Aplicativo Android',
            'descricao' => 'API do app OEE Alumbra (máquinas, ordens de serviço, perdas, início, atualização do app).',
            'rotas' => 'api.app.',
            'autenticacao' => 'Token do celular (login pelo Entra ID no app), no cabeçalho Authorization: Bearer ou X-Token-App.',
            'consumidor' => 'Celulares com o aplicativo',
        ],
        'iot' => [
            'nome' => 'Integrador IoT (MQTT)',
            'descricao' => 'O Integrador MQTT avisa o portal dos apontamentos gravados (SS automática, peças, metas).',
            'rotas' => 'api.iot.',
            'autenticacao' => 'Token fixo IOT_TOKEN do .env (Authorization: Bearer), mínimo 32 caracteres.',
            'consumidor' => 'Serviço do Integrador MQTT',
        ],
        'teams' => [
            'nome' => 'Bot do Teams',
            'descricao' => 'A Microsoft entrega aqui os cliques nos botões dos cartões do Teams (avaliação da SS).',
            'rotas' => 'api.teams.',
            'autenticacao' => 'Token JWT da Microsoft (Bot Framework), conferido no controlador.',
            'consumidor' => 'Microsoft Teams',
        ],
        'site' => [
            'nome' => 'Formulários do site',
            'descricao' => 'Token do formulário e envio de currículo (Trabalhe conosco) do site público.',
            'rotas' => 'site.api.',
            'autenticacao' => 'Pública: token assinado do formulário, armadilha contra robôs e limite por IP.',
            'consumidor' => 'Visitantes do site',
        ],
    ],

    // Retenção (dias; 0 = guarda para sempre) do detalhe dos erros e dos contadores por hora. Comando apis:limpar (diário).
    'dias_erros' => (int) env('APIS_DIAS_ERROS', 30),
    'dias_uso' => (int) env('APIS_DIAS_USO', 400),
    // Segundos que a lista de APIs/endpoints suspensos fica em cache (a suspensão vale em até esse tempo).
    'segundos_cache' => 30,
];
