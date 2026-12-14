<?php

namespace App\Http\Controllers;

use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use App\Models\Biblioteca\Reserva;
use App\Services\Biblioteca\BuscaAcervo;
use App\Services\Biblioteca\GestaoBiblioteca;
use App\Services\Biblioteca\RegrasBiblioteca;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Biblioteca (permissão `biblioteca`, de todo usuário ativo): acervo com a busca, a ficha de cada livro, a capa, as
 * reservas e "Meus livros". A gestão (perfil Gestão de RH) vê, na mesma ficha, os botões de emprestar, prorrogar e
 * devolver. Regras em App\Services\Biblioteca\GestaoBiblioteca.
 */
class BibliotecaController extends Controller
{
    public function __construct(private readonly GestaoBiblioteca $gestao, private readonly BuscaAcervo $busca,
        private readonly RegrasBiblioteca $regras) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $gerencia = $this->gestao->podeGerenciar($u);
        $filtros = $this->filtros($request, $gerencia);
        $resultado = $this->busca->buscar($filtros + ['gestao' => $gerencia]);

        if ($request->boolean('parcial')) {
            return view('biblioteca._resultados', ['resultado' => $resultado, 'filtros' => $filtros, 'gerencia' => $gerencia]);
        }

        return view('biblioteca.index', [
            'resultado' => $resultado,
            'filtros' => $filtros,
            'gerencia' => $gerencia,
            'categorias' => $this->busca->categorias(),
            'numeros' => $this->busca->numeros(),
            'meusEmprestimos' => Emprestimo::query()->abertos()->with('livro')->where('usuario_id', $u->id)->orderBy('devolucao_prevista')->get(),
            'minhasReservas' => Reserva::query()->aguardando()->with('livro.emprestimoAberto')->where('usuario_id', $u->id)->orderBy('criado_em')->get(),
            'lidos' => Emprestimo::query()->whereNotNull('devolvido_em')->where('usuario_id', $u->id)->count(),
            'regras' => $this->regras->textoRegras(),
            'novidades' => $filtros['busca'] === '' && ! $filtros['categoria'] && $filtros['situacao'] === 'todos'
                ? Livro::query()->noAcervo()->whereNotNull('capa')->with(['autor', 'emprestimoAberto'])->orderByDesc('cadastrado_em')->orderByDesc('id')->limit(10)->get()
                : collect(),
        ]);
    }

    public function livro(Request $request, Livro $livro): View
    {
        $u = $request->user();
        $gerencia = $this->gestao->podeGerenciar($u);
        abort_unless($livro->ativo || $gerencia, 404);
        $livro->load(['autor', 'editora', 'categoria', 'localizacao', 'doador', 'emprestimoAberto.usuario', 'criadoPor']);

        $minhaReserva = Reserva::query()->aguardando()->where('livro_id', $livro->id)->where('usuario_id', $u->id)->first();
        $dados = [
            'livro' => $livro,
            'gerencia' => $gerencia,
            'minhaReserva' => $minhaReserva,
            'posicao' => $minhaReserva ? $this->gestao->posicaoNaFila($livro, $u) : null,
            'tamanhoFila' => Reserva::query()->aguardando()->where('livro_id', $livro->id)->count(),
            'comigo' => $livro->emprestimoAberto && (int) $livro->emprestimoAberto->usuario_id === (int) $u->id ? $livro->emprestimoAberto : null,
            'regras' => $this->regras->textoRegras(),
            'doMesmoAutor' => $livro->autor_id ? Livro::query()->noAcervo()->with(['autor', 'emprestimoAberto'])->where('autor_id', $livro->autor_id)
                ->whereKeyNot($livro->id)->orderBy('titulo')->limit(6)->get() : collect(),
        ];
        if ($gerencia) {
            $aberto = $livro->emprestimoAberto;
            $dados += [
                'fila' => $livro->reservasAguardando()->with('usuario')->get(),
                'historico' => $livro->emprestimos()->with(['usuario', 'emprestadoPor', 'devolvidoPor'])->orderByDesc('saida_em')->limit(30)->get(),
                'leitores' => $this->gestao->leitores(),
                'previstaPadrao' => $this->regras->devolucaoPrevista(Emprestimo::hoje()),
                'previa' => $aberto ? $this->gestao->previaDevolucao($aberto) : null,
                'impedimentoProrrogar' => $aberto ? $this->gestao->impedimentoProrrogar($aberto) : null,
                'prorrogada' => $aberto ? $this->regras->devolucaoProrrogada($aberto->devolucao_prevista) : null,
            ];
        }

        return view('biblioteca.livro', $dados);
    }

    /** Capa (disco privado): qualquer usuário com o módulo; livro fora do acervo só a gestão. */
    public function capa(Request $request, Livro $livro): StreamedResponse
    {
        abort_unless($livro->ativo || $this->gestao->podeGerenciar($request->user()), 404);
        $disco = Storage::disk($this->gestao->disco());
        abort_unless($livro->capa && $disco->exists($livro->capa), 404);
        $tipo = match (strtolower(pathinfo($livro->capa, PATHINFO_EXTENSION))) {
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', default => 'image/jpeg',
        };

        return $disco->response($livro->capa, 'capa-'.$livro->codigo.'.'.pathinfo($livro->capa, PATHINFO_EXTENSION),
            ['Content-Type' => $tipo, 'Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    public function reservar(Request $request, Livro $livro): RedirectResponse
    {
        abort_unless($livro->ativo, 404);
        $dados = $request->validate(['observacao' => ['nullable', 'string', 'max:300']]);
        $this->gestao->reservar($request->user(), $livro, $dados['observacao'] ?? null);
        $posicao = $this->gestao->posicaoNaFila($livro, $request->user());
        $livro->load('emprestimoAberto');
        $msg = $livro->disponivel() && $posicao === 1
            ? 'Reserva feita! O livro está disponível: retire com a Gestão de RH.'
            : 'Reserva feita! Você é o '.$posicao.'º da fila e recebe um aviso no sino quando o livro estiver disponível para você.';

        return redirect()->route('biblioteca.livro', $livro)->with('ok', $msg);
    }

    public function cancelarReserva(Request $request, Reserva $reserva): RedirectResponse
    {
        $this->gestao->cancelarReserva($request->user(), $reserva);

        return back()->with('ok', 'Reserva cancelada.');
    }

    /** @return array{busca: string, situacao: string, categoria: ?int, ordem: ?string, pagina: int} */
    private function filtros(Request $request, bool $gerencia): array
    {
        $situacoes = array_keys(BuscaAcervo::FILTROS_SITUACAO);
        if ($gerencia) {
            $situacoes[] = 'indisponiveis';
        }
        $situacao = (string) $request->query('situacao', 'todos');
        $ordem = (string) $request->query('ordem', '');

        return [
            'busca' => mb_substr(trim((string) $request->query('busca', '')), 0, 120),
            'situacao' => in_array($situacao, $situacoes, true) ? $situacao : 'todos',
            'categoria' => (int) $request->query('categoria') ?: null,
            'ordem' => isset(BuscaAcervo::ORDENS[$ordem]) ? $ordem : null,
            'pagina' => max(1, (int) $request->query('page', 1)),
        ];
    }
}
