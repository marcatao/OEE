<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Services\Seguranca\PainelAcessos;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Segurança › Painel de logins (permissão `seguranca_painel`). */
class PainelAcessosController extends Controller
{
    public const PERIODOS = [7, 30, 90];

    public function __invoke(Request $request, PainelAcessos $painel): View
    {
        $dias = in_array((int) $request->query('dias'), self::PERIODOS, true) ? (int) $request->query('dias') : 30;
        $semUso = (int) $request->query('sem_uso', config('oee.acessos_paginas.dias_sem_uso', 60));
        $semUso = max(1, min(3650, $semUso));
        $mostrar = in_array($request->query('mostrar'), ['todos', 'nunca', 'sem_uso', 'hoje', 'recusados'], true) ? $request->query('mostrar') : null;
        // Consulta e filtro do bloco "Último uso" (nome/e-mail em todas as opções; motivo e dia só nas recusas).
        $busca = mb_substr(trim((string) $request->query('busca')), 0, 100);
        $motivo = mb_substr(trim((string) $request->query('motivo')), 0, 255);
        $dia = (string) $request->query('dia');

        $r = $painel->resumo($dias, $semUso);

        $lista = $mostrar && ! in_array($mostrar, ['todos', 'recusados'], true) ? $r['usuarios']->where('situacao', $mostrar)->values() : $r['usuarios'];
        if ($busca !== '') {
            $termo = mb_strtolower(Str::ascii($busca));
            $lista = $lista->filter(fn ($l) => str_contains(mb_strtolower(Str::ascii($l['usuario']->nome.' '.$l['usuario']->email)), $termo))->values();
        }

        [$inicioDia, $fimDia] = PainelAcessos::periodo($dia, $dia);
        if (! $inicioDia) {
            $dia = '';
        }
        $recusados = $painel->recusados($inicioDia ?? $r['inicio'], $fimDia, $busca, $motivo);

        return view('cadastros.painel-acessos', $r + [
            'dias' => $dias,
            'semUsoDias' => $semUso,
            'mostrar' => $mostrar,
            'busca' => $busca,
            'motivo' => $motivo,
            'dia' => $dia,
            'lista' => $lista,
            'recusados' => $recusados,
            'usuariosRecusados' => $mostrar === 'recusados' || ($busca === '' && $motivo === '' && $dia === '')
                ? $recusados->count() : $painel->recusados($r['inicio'])->count(),
            'blocoAberto' => $mostrar !== null || $busca !== '' || $motivo !== '' || $dia !== '',
            'periodos' => self::PERIODOS,
            'rotulosPaginas' => self::rotulosPaginas(),
        ]);
    }

    /** Nome amigável das rotas mais comuns (o resto mostra o nome da rota). */
    public static function rotulosPaginas(): array
    {
        return [
            'inicio' => 'Página inicial', 'timeline' => 'Timeline', 'dashboard.maquinas' => 'Dashboard por máquina',
            'producao-hora' => 'Produção por hora', 'perfil' => 'Meu perfil',
            'cadastros.usuarios.index' => 'Segurança › Usuários', 'cadastros.acessos' => 'Segurança › Histórico de logins',
            'cadastros.painel-acessos' => 'Segurança › Painel de logins', 'cadastros.acessos-paginas' => 'Segurança › Acesso às páginas',
            'cadastros.sessoes' => 'Segurança › Sessões ativas',
        ];
    }
}
