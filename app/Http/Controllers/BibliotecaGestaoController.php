<?php

namespace App\Http\Controllers;

use App\Models\Biblioteca\Configuracao;
use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use App\Models\Usuario;
use App\Services\Biblioteca\AvisosBiblioteca;
use App\Services\Biblioteca\BuscaAcervo;
use App\Services\Biblioteca\CapaLivroWeb;
use App\Services\Biblioteca\GestaoBiblioteca;
use App\Services\Biblioteca\RegrasBiblioteca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Gestão da biblioteca (permissão `biblioteca_gerenciar`, só com o perfil Gestão de RH): painel do dia (atrasados,
 * devoluções, reservas), histórico de empréstimos, cadastro de livros (com a busca da capa na web), emprestar,
 * prorrogar, devolver e os cadastros de apoio. Toda gravação pela regra única GestaoBiblioteca.
 */
class BibliotecaGestaoController extends Controller
{
    public function __construct(private readonly GestaoBiblioteca $gestao, private readonly BuscaAcervo $busca,
        private readonly RegrasBiblioteca $regras, private readonly CapaLivroWeb $web) {}

    public function painel(): View
    {
        $abertos = Emprestimo::query()->abertos()->with(['livro.autor', 'usuario'])->orderBy('devolucao_prevista')->orderBy('saida_em')->get();

        return view('biblioteca.gestao.painel', [
            'abertos' => $abertos,
            'atrasados' => $abertos->filter->atrasado()->values(),
            'reservas' => $this->gestao->reservasPendentes(),
            'devolvidos' => Emprestimo::query()->whereNotNull('devolvido_em')->with(['livro', 'usuario'])->orderByDesc('devolvido_em')->limit(8)->get(),
            'numeros' => $this->busca->numeros(),
            'disponiveis' => Livro::query()->disponiveis()->with('autor')->orderBy('titulo')->get(['id', 'codigo', 'titulo', 'autor_id']),
            'leitores' => $this->gestao->leitores(),
            'configuracao' => Configuracao::atual(),
            'gestaoRh' => app(AvisosBiblioteca::class)->gestao(),
            'regras' => $this->regras->textoRegras(),
        ]);
    }

    /** Emprestar (da ficha do livro ou do painel, com o livro escolhido na lista). */
    public function emprestar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'livro_id' => ['required', 'integer'],
            'usuario_id' => ['required', 'integer'],
            'devolucao_prevista' => ['nullable', 'date'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'voltar' => ['nullable', 'in:painel,livro'],
        ], ['livro_id.required' => 'Escolha o livro.', 'usuario_id.required' => 'Escolha quem vai levar o livro.']);
        $livro = Livro::query()->findOrFail((int) $dados['livro_id']);
        $leitor = Usuario::query()->findOrFail((int) $dados['usuario_id']);
        $e = $this->gestao->emprestar($request->user(), $livro, $leitor, $dados['observacao'] ?? null,
            ! empty($dados['devolucao_prevista']) ? Carbon::parse($dados['devolucao_prevista'], $this->regras->fuso()) : null);

        return $this->voltar($dados['voltar'] ?? 'livro', $livro)
            ->with('ok', '"'.$livro->titulo.'" emprestado para '.$leitor->nome.'. Devolução até '.$e->devolucao_prevista->format('d/m/Y').'.');
    }

    public function prorrogar(Request $request, Emprestimo $emprestimo): RedirectResponse
    {
        $e = $this->gestao->prorrogar($request->user(), $emprestimo);

        return $this->voltar((string) $request->input('voltar', 'livro'), $e->livro)
            ->with('ok', 'Empréstimo prorrogado: devolução até '.$e->devolucao_prevista->format('d/m/Y').'.');
    }

    public function devolver(Request $request, Emprestimo $emprestimo): RedirectResponse
    {
        $dados = $request->validate([
            'dias_abonados' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);
        $e = $this->gestao->devolver($request->user(), $emprestimo, (int) ($dados['dias_abonados'] ?? 0), $dados['observacao'] ?? null);
        $fila = $e->livro->reservasAguardando()->with('usuario')->first();
        $msg = 'Devolução registrada.'.($e->multa > 0 ? ' Multa: R$ '.number_format((float) $e->multa, 2, ',', '.').'.' : '')
            .($fila ? ' '.$fila->usuario?->nome.' está esperando este livro e já foi avisado(a) no sino.' : '');

        return $this->voltar((string) $request->input('voltar', 'livro'), $e->livro)->with('ok', $msg);
    }

    /** Liga ou desliga TODAS as notificações da biblioteca (aviso semanal e sino), para todos. */
    public function avisos(Request $request, AvisosBiblioteca $avisos): RedirectResponse
    {
        $dados = $request->validate(['ativo' => ['required', 'boolean']]);
        $avisos->alternar($request->user(), (bool) $dados['ativo']);

        return redirect()->to(route('biblioteca.gestao.painel').'#bib-avisos')
            ->with('ok', $dados['ativo'] ? 'Notificações da biblioteca ligadas.' : 'Notificações da biblioteca desligadas para todos.');
    }

    /** "Enviar agora": o aviso semanal fora do dia (testar ou reforçar). */
    public function enviarAvisos(AvisosBiblioteca $avisos): RedirectResponse
    {
        $r = $avisos->enviarSemanal(forcar: true);

        return redirect()->to(route('biblioteca.gestao.painel').'#bib-avisos')->with($r['enviado'] ? 'ok' : 'erro', $r['motivo']);
    }

    public function emprestimos(Request $request): View
    {
        $busca = trim((string) $request->query('busca', ''));
        $situacao = (string) $request->query('situacao', 'todos');
        $consulta = Emprestimo::query()->with(['livro', 'usuario', 'emprestadoPor', 'devolvidoPor'])
            ->when($busca !== '', function ($q) use ($busca) {
                $termo = '%'.str_replace(['%', '_'], ['[%]', '[_]'], $busca).'%';
                $q->where(fn ($w) => $w->whereHas('livro', fn ($l) => $l->where('titulo', 'like', $termo)->orWhere('codigo', (int) $busca ?: -1))
                    ->orWhereHas('usuario', fn ($u) => $u->where('nome', 'like', $termo)));
            })
            ->when($situacao === 'abertos', fn ($q) => $q->whereNull('devolvido_em'))
            ->when($situacao === 'atrasados', fn ($q) => $q->whereNull('devolvido_em')->where('devolucao_prevista', '<', Emprestimo::hoje()->format('Y-m-d')))
            ->when($situacao === 'devolvidos', fn ($q) => $q->whereNotNull('devolvido_em'))
            ->when($situacao === 'com_multa', fn ($q) => $q->where('multa', '>', 0))
            ->orderByDesc('saida_em')->orderByDesc('id');

        return view('biblioteca.gestao.emprestimos', [
            'emprestimos' => $consulta->paginate(30)->withQueryString(),
            'busca' => $busca, 'situacao' => $situacao,
        ]);
    }

    public function criar(): View
    {
        return view('biblioteca.gestao.livro-form', ['livro' => new Livro(['codigo' => $this->gestao->proximoCodigo()])] + $this->listas());
    }

    public function editar(Livro $livro): View
    {
        $livro->load(['autor', 'editora', 'categoria', 'localizacao', 'doador']);

        return view('biblioteca.gestao.livro-form', ['livro' => $livro] + $this->listas());
    }

    public function store(Request $request): RedirectResponse
    {
        $livro = $this->gestao->salvarLivro($request->user(), $this->validar($request), null, $request->file('capa'),
            $request->input('capa_url') ?: null, $request->boolean('publicar_integra'), $request->ip());

        return redirect()->route('biblioteca.livro', $livro)->with('ok', 'Livro "'.$livro->titulo.'" cadastrado'
            .($livro->id_post ? ' e publicado no Integra' : '').($livro->capa ? '' : ' (sem capa: envie uma foto ou busque na web)').'.');
    }

    public function update(Request $request, Livro $livro): RedirectResponse
    {
        $livro = $this->gestao->salvarLivro($request->user(), $this->validar($request), $livro, $request->file('capa'),
            $request->input('capa_url') ?: null, false, $request->ip());

        return redirect()->route('biblioteca.livro', $livro)->with('ok', 'Livro alterado.');
    }

    public function situacao(Request $request, Livro $livro): RedirectResponse
    {
        $dados = $request->validate(['ativo' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:200']]);
        $this->gestao->alterarSituacao($request->user(), $livro, (bool) $dados['ativo'], $dados['motivo'] ?? null);

        return redirect()->route('biblioteca.livro', $livro)->with('ok', $dados['ativo'] ? 'Livro de volta ao acervo.' : 'Livro retirado do acervo (indisponível).');
    }

    /** Busca a capa sozinha (livro sem capa). */
    public function capaWeb(Livro $livro): RedirectResponse
    {
        if (! $this->web->ligada()) {
            return back()->with('erro', 'A busca de capas na web está desligada neste servidor.');
        }
        $livro->load('autor');
        $achou = $this->gestao->buscarCapaAutomatica($livro);

        return back()->with($achou ? 'ok' : 'erro', $achou ? 'Capa encontrada na web e gravada.'
            : 'Não achamos uma capa que pareça ser deste livro. Edite o livro para escolher entre as opções da web ou enviar uma foto.');
    }

    /** Opções da web para o formulário (título, autor, ISBN). */
    public function buscarNaWeb(Request $request): JsonResponse
    {
        $titulo = mb_substr(trim((string) $request->query('titulo', '')), 0, 200);
        $autor = mb_substr(trim((string) $request->query('autor', '')), 0, 200);
        $isbn = mb_substr(trim((string) $request->query('isbn', '')), 0, 20);
        if (! $this->web->ligada()) {
            return response()->json(['candidatos' => [], 'aviso' => 'A busca na web está desligada neste servidor.']);
        }
        if ($titulo === '' && $isbn === '') {
            return response()->json(['candidatos' => [], 'aviso' => 'Digite o título (ou o ISBN) para buscar.']);
        }

        return response()->json(['candidatos' => $this->web->candidatos($titulo, $autor ?: null, $isbn ?: null)]);
    }

    public function cadastros(Request $request, string $tipo): View
    {
        [$classe, $singular, $plural] = GestaoBiblioteca::APOIO[$tipo];
        $busca = trim((string) $request->query('busca', ''));
        $itens = $classe::query()->withCount('livros')
            ->when($busca !== '', fn ($q) => $q->where('nome', 'like', '%'.str_replace(['%', '_'], ['[%]', '[_]'], $busca).'%'))
            ->orderByDesc('ativo')->orderBy('nome')->paginate(50)->withQueryString();

        return view('biblioteca.gestao.cadastros', compact('tipo', 'singular', 'plural', 'itens', 'busca'));
    }

    public function salvarCadastro(Request $request, string $tipo): RedirectResponse
    {
        [$classe, $singular] = GestaoBiblioteca::APOIO[$tipo];
        $dados = $request->validate(['id' => ['nullable', 'integer'], 'nome' => ['required', 'string', 'max:200'], 'ativo' => ['nullable', 'boolean']],
            ['nome.required' => 'Informe o nome.']);
        $item = ! empty($dados['id']) ? $classe::query()->findOrFail((int) $dados['id']) : null;
        $item = $this->gestao->salvarApoio($request->user(), $tipo, $item, $dados['nome'], $request->has('ativo') ? (bool) $dados['ativo'] : true);

        return redirect()->route('biblioteca.gestao.cadastros', $tipo)->with('ok', $singular.' "'.$item->nome.'" '.($item->ativo ? 'salvo(a).' : 'desativado(a).'));
    }

    // ------------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'codigo' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'titulo' => ['required', 'string', 'max:300'],
            'subtitulo' => ['nullable', 'string', 'max:300'],
            'autor' => ['nullable', 'string', 'max:200'],
            'editora' => ['nullable', 'string', 'max:200'],
            'categoria' => ['nullable', 'string', 'max:200'],
            'localizacao' => ['nullable', 'string', 'max:200'],
            'doador' => ['nullable', 'string', 'max:200'],
            'isbn' => ['nullable', 'string', 'max:20'],
            'ano' => ['nullable', 'integer', 'min:1400', 'max:'.(now()->year + 1)],
            'paginas' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'sinopse' => ['nullable', 'string', 'max:8000'],
            'capa' => ['nullable', 'file', 'max:'.(int) config('biblioteca.capa_max_kb', 5120)],
            'capa_url' => ['nullable', 'string', 'max:1000'],
        ], ['titulo.required' => 'Informe o título do livro.', 'capa.max' => 'A imagem da capa é grande demais.']);
    }

    /** @return array<string, mixed> listas de sugestões do formulário */
    private function listas(): array
    {
        $listas = [];
        foreach (GestaoBiblioteca::APOIO as $tipo => [$classe]) {
            $listas['lista_'.$tipo] = $classe::query()->ativos()->ordenados()->pluck('nome');
        }

        return $listas + ['buscaWeb' => $this->web->ligada()];
    }

    private function voltar(string $para, Livro $livro): RedirectResponse
    {
        return $para === 'painel' ? redirect()->route('biblioteca.gestao.painel') : redirect()->route('biblioteca.livro', $livro);
    }
}
