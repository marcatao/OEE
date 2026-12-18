<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Models\Grupo;
use App\Models\RevisaoAcesso;
use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use App\Services\Seguranca\AuditoriaAcessos;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Segurança › Auditoria de acessos (permissão RESTRITA `seguranca_auditoria`; pedido do usuário em 17/12/2026). Abas
 * "Por usuário" (lista + detalhe no quadro), "Por página" e "Matriz por módulo"; CSV da lista filtrada (registrado em
 * `acessos_auditoria_eventos`); revisão periódica dos acessos de cada usuário (`acessos_revisoes`). A tela não altera
 * acesso nenhum: "Editar usuário" leva ao cadastro (Segurança › Usuários, só o Administrador de Tecnologia) e volta
 * para cá. Dado sensível: as respostas saem com `Cache-Control: no-store` (nada fica no cache do navegador ou de proxy).
 */
class AuditoriaAcessosController extends Controller
{
    public const POR_PAGINA = 50;

    public const ABAS = ['usuarios', 'paginas', 'matriz'];

    public function index(Request $request, AuditoriaAcessos $auditoria): Response
    {
        $filtros = self::filtros($request);
        $lista = $auditoria->filtrar($filtros);

        if ($request->query('formato') === 'csv') {
            AuditoriaAcessos::registrarEvento($request->user(), 'exportar_csv',
                self::descreverFiltros($filtros).' · '.$lista->count().' usuário(s)', $request->ip());

            return self::semCache($this->csv($lista));
        }

        $catalogo = $auditoria->catalogo();
        $paginaEscolhida = array_key_exists($c = (string) $request->query('pagina'), config('oee.permissoes', [])) ? $c : array_key_first(config('oee.permissoes', []));
        $atual = max(1, (int) $request->query('page', 1));
        $usuarios = new LengthAwarePaginator($lista->forPage($atual, self::POR_PAGINA)->values(), $lista->count(), self::POR_PAGINA, $atual,
            ['path' => $request->url(), 'query' => $request->except('page')]);

        return self::semCache(response()->view('cadastros.auditoria.index', [
            'filtros' => $filtros,
            'filtrado' => array_filter($filtros) !== [],
            'aba' => in_array($request->query('aba'), self::ABAS, true) ? $request->query('aba') : 'usuarios',
            'indicadores' => $auditoria->indicadores(),
            'total' => $auditoria->usuarios()->count(),
            'lista' => $lista,
            'usuarios' => $usuarios,
            'catalogo' => $catalogo,
            'totalPaginas' => count(config('oee.permissoes', [])),
            'totaisPorPagina' => $auditoria->totaisPorPagina(),
            'paginaEscolhida' => $paginaEscolhida,
            'quemRecebe' => $auditoria->quemRecebe($paginaEscolhida, $lista),
            'perfis' => Usuario::perfisDisponiveis(),
            'grupos' => Grupo::orderBy('nome')->get(['id', 'nome', 'ativo']),
            'abrir' => (int) $request->query('abrir') ?: null,
            'eventos' => $auditoria->ultimosEventos(),
            'geradoEm' => now(),
        ]));
    }

    /** Detalhe de um usuário (HTML do quadro, carregado só ao clicar; calcula só esse usuário). */
    public function usuario(Request $request, Usuario $usuario, AuditoriaAcessos $auditoria): Response
    {
        $linha = $auditoria->usuario((int) $usuario->id) ?? abort(404);

        return self::semCache(response()->view('cadastros.auditoria._detalhe', [
            'l' => $linha,
            'catalogo' => $auditoria->catalogo(),
            'totalPaginas' => count(config('oee.permissoes', [])),
            'historico' => $auditoria->historicoRevisoes((int) $usuario->id),
            'podeRevisar' => (int) $request->user()->id !== (int) $usuario->id,
        ]));
    }

    /** Registra a revisão periódica dos acessos de um usuário e volta com o quadro dele aberto. */
    public function revisar(Request $request, Usuario $usuario, AuditoriaAcessos $auditoria): RedirectResponse
    {
        $voltar = redirect()->route('cadastros.auditoria', ['abrir' => $usuario->id]);
        try {
            $dados = $request->validate([
                'resultado' => ['required', Rule::in(array_keys(RevisaoAcesso::RESULTADOS))],
                'observacao' => ['nullable', 'string', 'max:500'],
            ], ['resultado.required' => 'Escolha o resultado da revisão.', 'observacao.max' => 'A observação vai até 500 caracteres.']);
            $auditoria->revisar($usuario, $request->user(), $dados['resultado'], $dados['observacao'] ?? null);
        } catch (ValidationException $e) {
            // O formulário fica no quadro: o erro volta no topo da tela, com o quadro da pessoa aberto de novo.
            return $voltar->with('erro', (string) collect($e->errors())->flatten()->first());
        }

        return $voltar->with('ok', "Revisão dos acessos de {$usuario->nome} registrada.");
    }

    /** @return array<string, string|int> filtros da tela (só valores conhecidos) */
    private static function filtros(Request $request): array
    {
        return [
            'busca' => mb_substr(trim((string) $request->query('busca')), 0, 100),
            'situacao' => array_key_exists($s = (string) $request->query('situacao'), AuditoriaAcessos::SITUACOES) ? $s : '',
            'perfil' => array_key_exists($p = (string) $request->query('perfil'), Usuario::perfisDisponiveis()) ? $p : '',
            'grupo' => (int) $request->query('grupo') ?: '',
            'area' => in_array($a = (string) $request->query('area'), Unidades::areas(), true) ? $a : '',
            'atencao' => array_key_exists($t = (string) $request->query('atencao'), AuditoriaAcessos::ATENCAO) || $t === 'admin' ? $t : '',
            'revisao' => array_key_exists($r = (string) $request->query('revisao'), AuditoriaAcessos::SITUACOES_REVISAO) || $r === 'pendente' ? $r : '',
        ];
    }

    /** Filtros em texto curto (registro da exportação). */
    private static function descreverFiltros(array $filtros): string
    {
        $usados = array_filter($filtros, fn ($v) => $v !== '' && $v !== null);

        return $usados ? 'Filtros: '.collect($usados)->map(fn ($v, $k) => "{$k}={$v}")->implode(', ') : 'Sem filtros';
    }

    /** Dado de acesso das pessoas: nada no cache do navegador nem de proxy. */
    private static function semCache(Response $resposta): Response
    {
        $resposta->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $resposta->headers->set('Pragma', 'no-cache');

        return $resposta;
    }

    /** CSV da lista filtrada: uma linha por usuário (acessos, revisão e pontos de atenção). */
    private function csv(Collection $lista): StreamedResponse
    {
        return response()->streamDownload(function () use ($lista) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, ['Nome', 'E-mail', 'Situação', 'Perfis', 'Grupos', 'Áreas', 'Páginas que abre', 'Liberação direta',
                'Último uso', 'Revisão', 'Última revisão', 'Revisado por', 'Pontos de atenção'], ';');
            foreach ($lista as $l) {
                $ultima = $l['revisao']['ultima'];
                fputcsv($saida, array_map(self::celulaSegura(...), [
                    $l['usuario']->nome,
                    $l['usuario']->email,
                    AuditoriaAcessos::SITUACOES[$l['situacao']],
                    implode(', ', array_map(fn ($p) => $p['rotulo'].($p['grupos'] ? ' (grupo '.implode(', ', $p['grupos']).')' : ''), $l['perfis'])),
                    implode(', ', array_map(fn ($g) => $g['nome'].($g['ativo'] ? '' : ' (inativo)'), $l['grupos'])),
                    implode(', ', array_map(fn ($a) => config('oee.unidades')[$a] ?? $a, $l['areas'])),
                    implode(', ', array_map(AuditoriaAcessos::rotuloCurto(...), $l['abertas'])),
                    implode(', ', array_map(AuditoriaAcessos::rotuloCurto(...), $l['diretas'])),
                    $l['ultimo_uso'] ? AppServiceProvider::dataHora($l['ultimo_uso']) : 'nunca',
                    AuditoriaAcessos::SITUACOES_REVISAO[$l['revisao']['situacao']][0],
                    $ultima ? AppServiceProvider::dataHora($ultima->revisado_em).' ('.RevisaoAcesso::RESULTADOS[$ultima->resultado].')' : '',
                    $ultima?->revisadoPor?->nome ?? '',
                    implode(' | ', array_column($l['atencao'], 'texto')),
                ]), ';');
            }
            fclose($saida);
        }, 'auditoria-acessos-'.now(config('oee.fuso_exibicao'))->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Texto que começa com = + - @ TAB CR viraria fórmula no Excel: vai com apóstrofo na frente. */
    private static function celulaSegura(mixed $valor): mixed
    {
        return is_string($valor) && $valor !== '' && in_array($valor[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$valor : $valor;
    }
}
