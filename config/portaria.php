<?php

/*
 * Portaria (Frotas, Gestores, Visitas e Notas fiscais). As tabelas têm os MESMOS nomes, campos e estrutura do sistema
 * antigo da Intranet (PORT001–PORT007), porque o histórico é importado de lá (Segurança › Importar Portaria,
 * App\Services\Portaria\ImportadorPortaria). Toda pessoa gravada nelas é o id de `usuarios` do portal: o código da
 * Intranet (CD_FUNC) é trocado pelo De-Para (`portaria_de_para_usuarios`); a GER001 da Intranet nunca é usada.
 */
return [

    // Conexão de onde vem o histórico (config/database.php, banco INTRANET; só leitura).
    'conexao_origem' => env('PORTARIA_CONEXAO_ORIGEM', 'intranet'),

    // As datas da Intranet foram gravadas no horário LOCAL (CURRENT_TIMESTAMP do servidor): na importação viram UTC,
    // como todas as datas do portal. A data "vazia" da Intranet (1900-01-01) fica como está.
    'fuso_origem' => env('PORTARIA_FUSO_ORIGEM', 'America/Sao_Paulo'),

    // Tempo de trabalho de cada etapa do botão (a tela chama de novo até terminar; nunca a importação inteira numa
    // requisição, por causa do tempo limite do IIS).
    'segundos_por_etapa' => (int) env('PORTARIA_SEGUNDOS_POR_ETAPA', 20),

    // De-Para da Intranet para o portal entregue ao usuário (CD_FUNC → usuarios.id), carregado pelo botão da tela.
    'de_para_planilha' => database_path('dados/portaria_de_para_usuarios.csv'),

    // Tabelas na ORDEM da importação (cadastros antes dos movimentos). "pessoas" = campos com o código da pessoa
    // (CD_FUNC na Intranet, usuarios.id no portal); "obrigatorias" = os NOT NULL (sem De-Para ficam com 0); "datas" =
    // campos convertidos para UTC; "fim" = campo de saída/retorno => campo de
    // início (saída vazia no histórico = igual ao início); "lote" = registros lidos por vez (as tabelas com FOTO, menos).
    'tabelas' => [
        'PORT002' => [
            'descricao' => 'Empresas dos visitantes',
            'colunas' => ['ID', 'NOME', 'RESP', 'DT_ULT_ALT'],
            'pessoas' => ['RESP'],
            'datas' => ['DT_ULT_ALT'],
            'lote' => 1000,
        ],
        'PORT001' => [
            'descricao' => 'Visitantes',
            'colunas' => ['ID', 'RG', 'NOME', 'ID_EMPRESA', 'FOTO', 'TELEFONE', 'EMAIL', 'RESP', 'DT_ULT_ATUIALIZAO'],
            'pessoas' => ['RESP'],
            'datas' => ['DT_ULT_ATUIALIZAO'],
            'lote' => 200,
        ],
        'PORT004' => [
            'descricao' => 'Veículos da frota',
            'colunas' => ['ID', 'NOME', 'PLACA', 'STATUS', 'RESPONSAVEL', 'DT_ULT_ALT', 'FOTO'],
            'pessoas' => ['RESPONSAVEL'],
            'datas' => ['DT_ULT_ALT'],
            'lote' => 50,
        ],
        'PORT003' => [
            'descricao' => 'Visitas',
            'colunas' => ['ID', 'ID_VISITANTE', 'ID_EMPRESA', 'ID_RESPONSAVEL', 'DT_IN', 'DT_OUT', 'STATUS', 'RESPONSAVEL', 'DT_ULT_ALTERACAO', 'MOTIVO'],
            'pessoas' => ['ID_RESPONSAVEL', 'RESPONSAVEL'],
            'datas' => ['DT_IN', 'DT_OUT', 'DT_ULT_ALTERACAO'],
            'fim' => ['DT_OUT' => 'DT_IN'],
            'lote' => 1000,
        ],
        'PORT005' => [
            'descricao' => 'Saídas da frota',
            'colunas' => ['ID', 'ID_VEICULO', 'ID_FUNCIONARIO', 'DT_OUT', 'DT_IN', 'STATUS', 'RESPONSAVEL', 'DT_ULT_ALTERACAO'],
            'pessoas' => ['ID_FUNCIONARIO', 'RESPONSAVEL'],
            'obrigatorias' => ['ID_FUNCIONARIO'],
            'datas' => ['DT_OUT', 'DT_IN', 'DT_ULT_ALTERACAO'],
            'fim' => ['DT_IN' => 'DT_OUT'],
            'lote' => 1000,
        ],
        'PORT006' => [
            'descricao' => 'Gestores',
            'colunas' => ['ID', 'ID_FUNC', 'VEICULO_IN', 'PLACA_IN', 'DT_IN', 'VEICULO_OUT', 'PLACA_OUT', 'DT_OUT', 'RESPONSAVEL', 'DT_ULT_ALT', 'STATUS'],
            'pessoas' => ['ID_FUNC', 'RESPONSAVEL'],
            'obrigatorias' => ['ID_FUNC'],
            'datas' => ['DT_IN', 'DT_OUT', 'DT_ULT_ALT'],
            'fim' => ['DT_OUT' => 'DT_IN'],
            'lote' => 1000,
        ],
        'PORT007' => [
            'descricao' => 'Notas fiscais',
            'colunas' => ['ID', 'DATA_IN', 'USER_IN', 'DATA_OUT', 'USER_ALT', 'RG_MOTO', 'NOME_MOTORISTA', 'VEICULO', 'PLACA_VEICULO',
                'FORNECEDOR', 'RESPONSAVEL', 'NR_NF', 'CHAVE_NFE', 'MATERIAL_DEVOLVIDO', 'STATUS', 'CNPJ', 'CD_FORNECEDOR'],
            'pessoas' => ['USER_IN', 'USER_ALT'],
            'datas' => ['DATA_IN', 'DATA_OUT'],
            'fim' => ['DATA_OUT' => 'DATA_IN'],
            'lote' => 1000,
        ],
    ],
];
