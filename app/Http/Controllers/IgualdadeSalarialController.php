<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Igualdade salarial (pedido do usuário em 14/12/2026; permissão `igualdade_salarial`, de todo usuário ativo): mostra
 * dentro do portal o PDF do Relatório de Transparência e Igualdade Salarial publicado no site (diretório virtual
 * `/arquivos` do IIS, mesmo endereço do portal). Novo relatório = trocar o arquivo no site (mesmo nome) ou o PDF abaixo.
 */
class IgualdadeSalarialController extends Controller
{
    public const PDF = '/arquivos/documentos/relatorio-de-transparencia-e-igualdade-salarial.pdf';

    public function __invoke(): View
    {
        return view('igualdade-salarial.index', ['pdf' => self::PDF]);
    }
}
