<?php

/*
 * Integra (mural da empresa). As tabelas têm os MESMOS nomes e campos do Integra da Intranet 4 (REP001–REP005 e REP001_),
 * porque o histórico é importado de lá. Toda pessoa gravada nelas é o id de `usuarios` (De-Para da Intranet:
 * `portaria_de_para_usuarios`, o mesmo CD_FUNC); grupos da Intranet (PRT016) → grupos do portal em
 * `integra_de_para_grupos`. Regra de acesso: App\Services\Integra\AcessoIntegra.
 */
return [

    // Conexão de onde vem o histórico (config/database.php, banco INTRANET; só leitura).
    'conexao_origem' => env('INTEGRA_CONEXAO_ORIGEM', 'intranet'),

    // As datas da Intranet foram gravadas no horário LOCAL: na importação viram UTC.
    'fuso_origem' => env('INTEGRA_FUSO_ORIGEM', 'America/Sao_Paulo'),

    // Tempo de trabalho de cada etapa da importação (nunca a importação inteira numa requisição: tempo limite do IIS).
    'segundos_por_etapa' => (int) env('INTEGRA_SEGUNDOS_POR_ETAPA', 20),

    // Grupo da Intranet que valia para TODOS (o código da Intranet 4 trata o 33 assim).
    'grupo_todos_intranet' => (int) env('INTEGRA_GRUPO_TODOS_INTRANET', 33),

    // Pasta das imagens das postagens na Intranet 4 (public/images; o HTML cita .../intranet4/images/arquivo). Só as
    // imagens citadas pelas postagens são copiadas.
    'pasta_imagens_origem' => env('INTEGRA_PASTA_IMAGENS_ORIGEM', '\\\\192.168.100.7\\c$\\INTRANET4\\public\\images'),

    // Endereços das imagens dentro do HTML antigo (trocados pelo endereço do portal na exibição).
    'enderecos_imagens_origem' => ['https://www.alumbra.com.br/intranet4/images/', 'http://www.alumbra.com.br/intranet4/images/'],

    // Imagens no disco privado do portal (servidas só para quem vê a postagem).
    'disco' => env('INTEGRA_DISCO', 'local'),
    'pasta' => 'integra',

    // Envio de imagem no editor: tamanho máximo (KB) e lado maior depois de recompactar (px).
    'imagem_max_kb' => (int) env('INTEGRA_IMAGEM_MAX_KB', 10240),
    'imagem_lado_max' => 1920,

    // Postagens por página do mural ("Carregar mais").
    'por_pagina' => 10,
];
