<?php

namespace App\Http\Controllers\Webmaster;

use App\Http\Controllers\Controller;
use App\Models\Site\Curriculo;
use App\Models\Site\Destinatario;
use App\Models\Site\Oportunidade;
use App\Models\Usuario;
use App\Services\Site\DestinatariosSite;
use App\Services\Site\TrabalheConosco;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Webmaster › Trabalhe conosco (permissão `webmaster_trabalhe`): currículos recebidos pelo site e oportunidades (vagas)
 * mostradas na página Trabalhe conosco. Regras em App\Services\Site\TrabalheConosco.
 */
class TrabalheConoscoController extends Controller
{
    public function __construct(private readonly TrabalheConosco $trabalhe, private readonly DestinatariosSite $destinatarios) {}

    // ---------------------------------------------------------------- currículos

    public function curriculos(Request $request): View
    {
        $filtros = $request->only(['situacao', 'vaga', 'de', 'ate', 'busca']);

        return view('webmaster.trabalhe.curriculos', [
            'filtros' => $filtros,
            'lista' => $this->trabalhe->consulta($filtros)->paginate(25)->withQueryString(),
            'contagens' => $this->trabalhe->contagens(),
            'vagas' => Oportunidade::query()->orderByDesc('id')->get(['id', 'titulo', 'excluido_em']),
        ]);
    }

    public function curriculo(Curriculo $curriculo): View
    {
        $this->trabalhe->marcarLido($curriculo);

        return view('webmaster.trabalhe.curriculo', [
            'c' => $curriculo->load(['responsavel', 'eventos.usuario', 'oportunidade']),
            'usuarios' => Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'arquivoExiste' => $this->trabalhe->arquivoExiste($curriculo),
        ]);
    }

    public function arquivo(Request $request, Curriculo $curriculo): StreamedResponse
    {
        abort_unless($this->trabalhe->arquivoExiste($curriculo), 404);
        // Ver no navegador só o PDF; Word sempre baixa.
        $embutido = $request->boolean('ver') && $curriculo->arquivo_tipo === 'application/pdf';

        return Storage::disk('local')->response($curriculo->arquivo, $curriculo->arquivo_nome, [
            'Content-Type' => $curriculo->arquivo_tipo,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $embutido ? 'inline' : 'attachment');
    }

    public function atualizarCurriculo(Request $request, Curriculo $curriculo): RedirectResponse
    {
        $dados = $request->validate(['situacao' => ['required', 'string'], 'responsavel_id' => ['nullable', 'integer']]);
        $mudou = $this->trabalhe->atualizar($curriculo, $request->user(), $dados['situacao'],
            isset($dados['responsavel_id']) ? (int) $dados['responsavel_id'] : null);

        return back()->with('ok', $mudou ? 'Análise atualizada.' : 'Nada mudou.');
    }

    public function anotarCurriculo(Request $request, Curriculo $curriculo): RedirectResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000']], [], ['texto' => 'anotação']);
        $this->trabalhe->anotar($curriculo, $request->user(), $dados['texto']);

        return redirect()->to(route('webmaster.trabalhe.curriculos.show', $curriculo).'#historico')->with('ok', 'Anotação gravada.');
    }

    // ---------------------------------------------------------------- oportunidades

    public function oportunidades(Request $request): View
    {
        $situacao = $request->query('situacao');
        $lista = Oportunidade::query()->naoExcluidas()->withCount([
            'curriculos',
            'curriculos as novos_count' => fn ($q) => $q->where('situacao', 'novo'),
        ])->with('destinatarios.usuario')
            ->when(isset(Oportunidade::SITUACOES[$situacao]), fn ($q) => $q->where('situacao', $situacao))
            ->orderByRaw("CASE situacao WHEN 'publicada' THEN 0 WHEN 'rascunho' THEN 1 ELSE 2 END")
            ->orderByDesc('id')->get();
        $banco = $this->destinatarios->de(Destinatario::CURRICULOS, null);

        return view('webmaster.trabalhe.oportunidades', [
            'lista' => $lista,
            'situacao' => $situacao,
            'contagens' => Oportunidade::query()->naoExcluidas()->selectRaw('situacao, COUNT(*) AS total')->groupBy('situacao')
                ->pluck('total', 'situacao')->map(fn ($n) => (int) $n)->all(),
            'noSite' => Oportunidade::query()->noSite()->count(),
            'banco' => $banco,
            'bancoItens' => $this->destinatarios->itensUsuarios($banco),
            'bancoEmails' => $this->destinatarios->emailsDigitados($banco),
            'destinatarios' => $this->destinatarios,
            'abrirBanco' => $request->boolean('banco'),
        ]);
    }

    public function criar(): View
    {
        return $this->formulario(new Oportunidade(['local' => 'São Bernardo do Campo - SP', 'tipo_contratacao' => 'clt',
            'modalidade' => 'presencial', 'situacao' => 'publicada']));
    }

    public function editar(Oportunidade $oportunidade): View
    {
        abort_if($oportunidade->excluido_em !== null, 404);

        return $this->formulario($oportunidade);
    }

    private function formulario(Oportunidade $o): View
    {
        $destinos = $o->exists ? $this->destinatarios->de(Destinatario::OPORTUNIDADE, (int) $o->id) : collect();

        return view('webmaster.trabalhe.oportunidade-form', [
            'o' => $o,
            'itensUsuarios' => $this->destinatarios->itensUsuarios($destinos),
            'emails' => $this->destinatarios->emailsDigitados($destinos),
            'bancoResumo' => $this->destinatarios->resumo($this->destinatarios->de(Destinatario::CURRICULOS, null)),
            'areas' => array_values(array_diff(TrabalheConosco::AREAS, ['Outra'])),
        ]);
    }

    public function salvar(Request $request, ?Oportunidade $oportunidade = null): RedirectResponse
    {
        abort_if($oportunidade?->excluido_em !== null, 404);
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:80'],
            'local' => ['required', 'string', 'max:100'],
            'tipo_contratacao' => ['required', Rule::in(array_keys(Oportunidade::TIPOS))],
            'modalidade' => ['required', Rule::in(array_keys(Oportunidade::MODALIDADES))],
            'descricao' => ['required', 'string', 'max:6000'],
            'requisitos' => ['nullable', 'string', 'max:4000'],
            'beneficios' => ['nullable', 'string', 'max:3000'],
            'situacao' => ['required', Rule::in(array_keys(Oportunidade::SITUACOES))],
            'publicar_ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'usuarios' => ['nullable', 'array'],
            'usuarios.*' => ['integer'],
            'emails' => ['nullable', 'string', 'max:3000'],
        ], [
            'publicar_ate.after_or_equal' => 'O prazo não pode ser no passado.',
        ], ['titulo' => 'título', 'descricao' => 'descrição', 'tipo_contratacao' => 'tipo de contratação',
            'publicar_ate' => 'prazo das inscrições', 'beneficios' => 'benefícios']);
        $o = $this->trabalhe->salvarOportunidade($oportunidade, $dados, $dados['usuarios'] ?? [], $dados['emails'] ?? null);

        $aviso = match (true) {
            $o->noSite() => 'Oportunidade gravada e no ar no site (em até 5 minutos).',
            $o->situacao === 'rascunho' => 'Rascunho gravado: ainda não aparece no site.',
            default => 'Oportunidade gravada: não aparece no site.',
        };

        return redirect()->route('webmaster.trabalhe.oportunidades')->with('ok', $aviso);
    }

    public function situacao(Request $request, Oportunidade $oportunidade): RedirectResponse
    {
        abort_if($oportunidade->excluido_em !== null, 404);
        $dados = $request->validate(['situacao' => ['required', Rule::in(array_keys(Oportunidade::SITUACOES))]]);
        $this->trabalhe->mudarSituacao($oportunidade, $dados['situacao']);

        return back()->with('ok', match ($dados['situacao']) {
            'publicada' => '"'.$oportunidade->titulo.'" publicada no site.',
            'encerrada' => '"'.$oportunidade->titulo.'" encerrada: saiu do site.',
            default => '"'.$oportunidade->titulo.'" voltou para rascunho.',
        });
    }

    public function excluir(Request $request, Oportunidade $oportunidade): RedirectResponse
    {
        abort_if($oportunidade->excluido_em !== null, 404);
        $this->trabalhe->excluirOportunidade($oportunidade, $request->user());

        return redirect()->route('webmaster.trabalhe.oportunidades')
            ->with('ok', '"'.$oportunidade->titulo.'" excluída. Os currículos recebidos para ela continuam na lista.');
    }

    public function bancoTalentos(Request $request): RedirectResponse
    {
        $dados = $request->validate(['usuarios' => ['nullable', 'array'], 'usuarios.*' => ['integer'],
            'emails' => ['nullable', 'string', 'max:3000']]);
        $this->destinatarios->definir(Destinatario::CURRICULOS, null, $dados['usuarios'] ?? [], $dados['emails'] ?? null);

        return redirect()->route('webmaster.trabalhe.oportunidades')->with('ok', 'Destinatários do banco de talentos gravados.');
    }
}
