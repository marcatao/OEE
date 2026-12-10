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

    // Tabelas na ORDEM da importação (App\Services\Integra\ImportadorIntegra). "chave" = ID da Intranet mantido no
    // portal (REP001_ não tem: casa por ID_POST + ID_GRUPO); "pessoas" = CD_FUNC → usuarios.id pelo De-Para (sem De-Para
    // = vazio); "datas" = horário local → UTC (data inválida = vazia, contada); "inteiros" = texto que não é número vira
    // vazio (nunca 0 inventado); "lote" = registros lidos por vez (postagens com HTML grande, menos).
    'tabelas' => [
        'REP002' => [
            'descricao' => 'Tags',
            'chave' => 'ID_TAG',
            'colunas' => ['ID_TAG', 'NOME_TAG', 'DN_USUARIO'],
            'pessoas' => ['DN_USUARIO'],
            'datas' => [],
            'lote' => 1000,
        ],
        'REP001' => [
            'descricao' => 'Postagens',
            'chave' => 'ID_POST',
            'colunas' => ['ID_POST', 'AUTOR', 'MENSAGEM', 'TAG', 'ID_GRUPO', 'STATUS', 'DT_POST', 'DT_DESTAQUE'],
            'pessoas' => ['AUTOR'],
            'datas' => ['DT_POST', 'DT_DESTAQUE'],
            'inteiros' => ['TAG', 'STATUS'],
            'lote' => 20, // HTML pode trazer imagens coladas no texto (vários MB): poucas por vez
        ],
        'REP001_' => [
            'descricao' => 'Grupos das postagens',
            'chave' => null,
            'colunas' => ['ID_POST', 'ID_GRUPO'],
            'pessoas' => [],
            'datas' => [],
            'lote' => 500, // postagens por lote (todas as linhas de cada uma)
        ],
        'REP003' => [
            'descricao' => 'Curtidas',
            'chave' => 'ID_CURTIDA',
            'colunas' => ['ID_CURTIDA', 'ID_POST', 'ID_FUNC', 'DT_CURTIU'],
            'pessoas' => ['ID_FUNC'],
            'datas' => ['DT_CURTIU'],
            'inteiros' => ['ID_POST'],
            'lote' => 2000,
        ],
        'REP004' => [
            'descricao' => 'Comentários',
            'chave' => 'ID_COMENTARIO',
            'colunas' => ['ID_COMENTARIO', 'ID_POST', 'ID_FUNC', 'DN_COMENTARIO', 'DT_COMENTARIO'],
            'pessoas' => ['ID_FUNC'],
            'datas' => ['DT_COMENTARIO'],
            'inteiros' => ['ID_POST'],
            'lote' => 1000,
        ],
        'REP005' => [
            'descricao' => 'Visualizações',
            'chave' => 'ID_VISUALIZACAO',
            'colunas' => ['ID_VISUALIZACAO', 'ID_POST', 'ID_FUNC', 'DT_VISUALIZACAO'],
            'pessoas' => ['ID_FUNC'],
            'datas' => ['DT_VISUALIZACAO'],
            'inteiros' => ['ID_POST'],
            'lote' => 2000,
        ],
    ],

    // Tabela de grupos da Intranet (lida só para o nome no De-Para dos grupos).
    'tabela_grupos_origem' => 'PRT016',

    // Grupo da Intranet que valia para TODOS (o código da Intranet 4 trata o 33 assim).
    'grupo_todos_intranet' => (int) env('INTEGRA_GRUPO_TODOS_INTRANET', 33),

    // Pastas das imagens das postagens, na ordem em que são procuradas (só as imagens citadas pelas postagens são
    // copiadas): a Intranet 4 (public/images; o HTML cita .../intranet4/images/arquivo) e o Integra antigo de 2015–2019
    // (INTRANET\INTEGRA\VIEWS\images; o HTML cita images/arquivo ou .../INTRANET/INTEGRA/VIEWS/images/arquivo).
    'pastas_imagens_origem' => array_values(array_filter([
        env('INTEGRA_PASTA_IMAGENS_ORIGEM', '\\\\192.168.100.7\\c$\\INTRANET4\\public\\images'),
        env('INTEGRA_PASTA_IMAGENS_ANTIGAS', '\\\\192.168.100.7\\c$\\INTRANET\\INTEGRA\\VIEWS\\images'),
    ])),

    // Imagens no disco privado do portal (servidas só para quem vê a postagem).
    'disco' => env('INTEGRA_DISCO', 'local'),
    'pasta' => 'integra',

    // Envio de imagem no editor: tamanho máximo (KB) e lado maior depois de recompactar (px).
    'imagem_max_kb' => (int) env('INTEGRA_IMAGEM_MAX_KB', 10240),
    'imagem_lado_max' => 1920,

    // Postagens por página do mural ("Carregar mais").
    'por_pagina' => 10,
];
