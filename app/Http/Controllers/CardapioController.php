<?php

namespace App\Http\Controllers;

use App\Models\Cardapio\Cardapio;
use App\Models\Cardapio\OpcaoLight;
use App\Services\Cardapio\CardapioSemanal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cardápio (permissão `cardapio`, de todo usuário ativo): cardápio da semana, pedidos de prato (qualquer dia da semana) e, para quem publica
 * no Integra, a troca da imagem, a lista de pedidos e as opções. Regras em App\Services\Cardapio\CardapioSemanal.
 */
class CardapioController extends Controller
{
    public function __construct(private readonly CardapioSemanal $cardapio) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $gerencia = $this->cardapio->podeGerenciar($u);
        $dados = [
            'atual' => $this->cardapio->atual(),
            'opcoes' => $this->cardapio->opcoesAtivas(),
            'semana' => $this->cardapio->semana($u),
            'horaLimite' => $this->cardapio->horaLimite(),
            'gerencia' => $gerencia,
        ];
        if ($gerencia) {
            $dia = $this->dia($request->query('dia'));
            $pedidos = $this->cardapio->pedidosDoDia($dia);
            $dados += [
                'dia' => $dia, 'pedidos' => $pedidos, 'resumo' => $this->cardapio->resumo($pedidos),
                'todasOpcoes' => OpcaoLight::query()->ordenadas()->get(),
                'anteriores' => Cardapio::query()->with('postadoPor')->orderByDesc('id')->skip(1)->limit(8)->get(),
                'semanaPadrao' => now()->setTimezone(config('oee.fuso_exibicao'))->startOfWeek(Carbon::MONDAY)->toDateString(),
            ];
        }

        return view('cardapio.index', $dados);
    }

    /** Imagem do cardápio (disco privado): qualquer usuário com o módulo. */
    public function imagem(Cardapio $cardapio): StreamedResponse
    {
        $disco = Storage::disk($this->cardapio->disco());
        abort_unless($disco->exists($cardapio->arquivo), 404);

        return $disco->response($cardapio->arquivo, 'cardapio-'.$cardapio->inicio()->format('Y-m-d').'.'.pathinfo($cardapio->arquivo, PATHINFO_EXTENSION),
            ['Content-Type' => $cardapio->tipo, 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    public function trocar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'imagem' => ['required', 'file'],
            'semana' => ['required', 'date'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], ['imagem.required' => 'Escolha a imagem do cardápio.', 'semana.required' => 'Informe a semana do cardápio.']);
        $this->cardapio->trocar($request->user(), $request->file('imagem'), Carbon::parse($dados['semana']), $dados['observacao'] ?? null, $request->ip());

        return redirect()->route('cardapio.index')->with('ok', 'Cardápio trocado e publicado no Integra para todos.');
    }

    public function pedir(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'opcao_id' => ['required', 'integer'],
            'observacao' => ['nullable', 'string', 'max:'.CardapioSemanal::OBSERVACAO_MAX],
            'dia' => ['nullable', 'string', 'max:10'],
        ], ['opcao_id.required' => 'Escolha o prato.']);
        $pedido = $this->cardapio->pedir($request->user(), (int) $dados['opcao_id'], $dados['observacao'] ?? null, $dados['dia'] ?? null);

        return redirect()->to(route('cardapio.index').'#pedido-'.$pedido->dia)
            ->with('ok', 'Pedido de prato '.$this->cardapio->rotuloDia($pedido->dia).' registrado: '.$pedido->opcao?->nome.'.');
    }

    public function cancelar(Request $request): RedirectResponse
    {
        $dia = $request->input('dia');
        $dia = is_string($dia) && $dia !== '' ? $dia : $this->cardapio->hoje();
        $this->cardapio->cancelar($request->user(), $dia);

        return redirect()->to(route('cardapio.index').'#pedido-'.$dia)
            ->with('ok', 'Pedido de prato '.$this->cardapio->rotuloDia($dia).' cancelado.');
    }

    public function criarOpcao(Request $request): RedirectResponse
    {
        $dados = $request->validate(['nome' => ['required', 'string', 'max:100']], ['nome.required' => 'Informe o nome da opção.']);
        $opcao = $this->cardapio->criarOpcao($request->user(), $dados['nome']);

        return redirect()->to(route('cardapio.index').'#opcoes-light')->with('ok', 'Opção "'.$opcao->nome.'" disponível.');
    }

    public function alternarOpcao(Request $request, OpcaoLight $opcao): RedirectResponse
    {
        $opcao = $this->cardapio->alternarOpcao($request->user(), $opcao);

        return redirect()->to(route('cardapio.index').'#opcoes-light')
            ->with('ok', 'Opção "'.$opcao->nome.'" '.($opcao->ativo ? 'reativada' : 'desativada').'.');
    }

    /** Dia da lista (AAAA-MM-DD; padrão hoje, local). */
    private function dia(?string $valor): string
    {
        if ($valor && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $valor)->toDateString();
            } catch (\Throwable) {
            }
        }

        return $this->cardapio->hoje();
    }
}
