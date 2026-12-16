<?php

namespace App\Http\Controllers;

use App\Models\RecursosHumanos\Aniversariante;
use App\Models\RecursosHumanos\ListaAniversariantes;
use App\Models\Usuario;
use App\Services\RecursosHumanos\Aniversariantes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Recursos humanos › Aniversariantes (permissão `aniversariantes`, de todo usuário ativo): os aniversariantes do mês
 * por dia, com o setor, em página que também sai bonita no papel (mural). A Gestão de RH envia a planilha do mês e
 * corrige o vínculo com o login. Regras em App\Services\RecursosHumanos\Aniversariantes.
 */
class AniversariantesController extends Controller
{
    public function __construct(private readonly Aniversariantes $aniversariantes) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $hoje = $this->aniversariantes->agora();
        $mes = $this->mes($request->query('mes')) ?? $hoje->copy()->startOfMonth();
        $lista = $this->aniversariantes->listaDoMes($mes->year, $mes->month);
        $pessoas = $this->aniversariantes->pessoasDoMes($mes->year, $mes->month);
        $gerencia = $this->aniversariantes->podeGerenciar($u);
        $this->aniversariantes->garantirPostagemDeHoje();
        $dados = [
            'mes' => $mes, 'lista' => $lista, 'pessoas' => $pessoas, 'porDia' => $this->aniversariantes->porDia($pessoas),
            'hoje' => $hoje, 'ehMesAtual' => $mes->isSameMonth($hoje), 'gerencia' => $gerencia,
            'titulo' => $this->aniversariantes->nomeMes($mes->month, $mes->year),
            'anterior' => $mes->copy()->subMonthNoOverflow(), 'proximo' => $mes->copy()->addMonthNoOverflow(),
        ];
        if ($gerencia) {
            $dados['situacaoHoje'] = $this->aniversariantes->situacaoDeHoje();
            $dados['usuarios'] = Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'setor', 'departamento']);
            $dados['envios'] = ListaAniversariantes::query()->with('criadoPor')->where('ano', $mes->year)->where('mes', $mes->month)
                ->orderByDesc('id')->limit(10)->get();
        }

        return view('aniversariantes.index', $dados);
    }

    /** Foto do usuário ligado à pessoa (qualquer usuário com o módulo: a mesma foto do Integra). */
    public function foto(Aniversariante $aniversariante): StreamedResponse
    {
        $usuario = $aniversariante->usuario;
        abort_unless($usuario && $usuario->foto && Storage::disk('local')->exists($usuario->foto), 404);

        return Storage::disk('local')->response($usuario->foto, 'foto.jpg', [
            'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function importar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'planilha' => ['required', 'file'],
            'mes' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ], ['planilha.required' => 'Escolha a planilha do mês.', 'mes.required' => 'Escolha o mês da lista.', 'mes.regex' => 'Escolha o mês da lista.']);
        [$ano, $mes] = array_map('intval', explode('-', $dados['mes']));
        $lista = $this->aniversariantes->importar($request->user(), $request->file('planilha'), $ano, $mes);
        $ligados = $lista->pessoas()->whereNotNull('usuario_id')->count();
        $this->aniversariantes->garantirPostagemDeHoje();

        return redirect()->route('aniversariantes.index', ['mes' => $dados['mes']])
            ->with('ok', 'Lista de '.$this->aniversariantes->nomeMes($mes, $ano).' atualizada: '.$lista->total.' aniversariante(s), '
                .$ligados.' ligado(s) ao login do portal.');
    }

    /** "Publicar agora" (Gestão de RH): tenta a postagem de hoje e mostra o motivo se não sair. */
    public function publicarHoje(Request $request): RedirectResponse
    {
        abort_unless($this->aniversariantes->podeGerenciar($request->user()), 403, 'Só a Gestão de RH publica os aniversariantes.');
        try {
            $registro = $this->aniversariantes->garantirPostagemDeHoje(forcar: true);
        } catch (\Throwable $e) {
            return redirect()->route('aniversariantes.index')->with('erro', 'A postagem não saiu: '.$e->getMessage());
        }
        $situacao = $this->aniversariantes->situacaoDeHoje();

        return redirect()->route('aniversariantes.index')->with($situacao['situacao'] === 'publicada' ? 'ok' : 'erro',
            $registro ? 'Postagem dos aniversariantes de hoje publicada no Integra.' : $situacao['texto']);
    }

    /** Passa a postagem de hoje para a conta da intranet (a mesma do Teams), quando saiu com outro autor. */
    public function assinarComContaIntranet(Request $request): RedirectResponse
    {
        $conta = $this->aniversariantes->assinarComContaIntranet($request->user());

        return redirect()->route('aniversariantes.index')->with('ok', 'A postagem de hoje passou a ser assinada por '.$conta->nome.'.');
    }

    public function vincular(Request $request): RedirectResponse
    {
        $dados = $request->validate(['aniversariante_id' => ['required', 'integer'], 'usuario_id' => ['nullable', 'integer']],
            ['aniversariante_id.required' => 'Escolha o aniversariante.']);
        $aniversariante = Aniversariante::query()->findOrFail((int) $dados['aniversariante_id']);
        $a = $this->aniversariantes->vincular($request->user(), $aniversariante, ($dados['usuario_id'] ?? null) ? (int) $dados['usuario_id'] : null);
        $lista = $a->lista;

        return redirect()->to(route('aniversariantes.index', ['mes' => sprintf('%04d-%02d', $lista->ano, $lista->mes)]).'#vinculos')
            ->with('ok', $a->usuario ? $a->nomeExibicao().' ligado(a) a '.$a->usuario->nome.'.' : $a->nomeExibicao().' ficou sem login ligado.');
    }

    public function revincular(Request $request, ListaAniversariantes $lista): RedirectResponse
    {
        $ligados = $this->aniversariantes->revincular($request->user(), $lista);

        return redirect()->to(route('aniversariantes.index', ['mes' => sprintf('%04d-%02d', $lista->ano, $lista->mes)]).'#vinculos')
            ->with('ok', 'Vínculos refeitos: '.$ligados.' de '.$lista->total.' ligados ao login do portal.');
    }

    private function mes(mixed $valor): ?Carbon
    {
        if (is_string($valor) && preg_match('/^(\d{4})-(\d{2})$/', $valor, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12
            && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return Carbon::create((int) $m[1], (int) $m[2], 1, 0, 0, 0, config('oee.fuso_exibicao'));
        }

        return null;
    }
}
