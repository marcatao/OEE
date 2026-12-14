<?php

/*
 * Biblioteca (pedido do usuário em 14/12/2026). Regras de prazo e multa ficam no código
 * (App\Services\Biblioteca\RegrasBiblioteca), como as do sistema antigo; aqui só o que muda por ambiente.
 */
return [
    'nome' => 'Biblioteca Claudio Barberini', // nome da biblioteca na Intranet antiga

    // Disco privado das capas (pasta biblioteca/capas/).
    'disco' => env('BIBLIOTECA_DISCO', 'local'),

    // Importação do histórico (Segurança › Importar Biblioteca): banco da Intranet (só leitura) e a pasta das capas
    // antigas (`{CD_LIVRO}.jpg`); o usuário do IIS precisa LER a pasta.
    'conexao_origem' => env('BIBLIOTECA_CONEXAO_ORIGEM', 'intranet'),
    'pasta_capas_origem' => env('BIBLIOTECA_PASTA_CAPAS', 'C:\\INTRANET\\BIBLIOTECA\\Uploads\\CAPADELIVRO'),
    'segundos_por_etapa' => (int) env('BIBLIOTECA_SEGUNDOS_POR_ETAPA', 20),

    // Busca de capa e dados do livro na web (Google Books e Open Library) para o livro sem capa. Só o título, o autor
    // e o ISBN saem do portal. false = desliga (testes).
    'busca_web' => (bool) env('BIBLIOTECA_BUSCA_WEB', true),
    'google_books_chave' => env('BIBLIOTECA_GOOGLE_BOOKS_CHAVE'), // opcional (sem chave o Google limita as consultas)
    'busca_web_timeout' => (int) env('BIBLIOTECA_BUSCA_WEB_TIMEOUT', 6),
    // Só baixa capa destes endereços (nada de URL livre vinda do navegador).
    'hosts_capas' => ['books.google.com', 'books.googleusercontent.com', 'covers.openlibrary.org', 'archive.org'],
    'capa_max_kb' => 5120,
];
