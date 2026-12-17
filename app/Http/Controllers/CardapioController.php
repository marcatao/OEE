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
        $atual = $this->cardapio->atual();
        $dados = [
            'atual' => $atual,
            'semana' => $this->cardapio->diasVisiveis($this->cardapio->semana($u)),
            'horaLimite' => $this->cardapio->horaLimite(),
            'lembretes' => $this->cardapio->lembretes(),
            'gerencia' => $gerencia,
        ];
        if ($gerencia) {
            $dia = $this->dia($request->query('dia'));
            $pedidos = $this->cardapio->pedidosDoDia($dia);
            $dados += [
                'dia' => $dia, 'pedidos' => $pedidos, 'resumo' => $this->cardapio->resumo($pedidos),
                'todasOpcoes' => $this->cardapio->opcoesParaGerenciar(),
                'semanaGestao' => $this->cardapio->semana(), // o que os solicitantes veem em cada dia
                // Até 3, um por semana (o envio mais recente dela), sem a semana do cardápio atual.
                'anteriores' => Cardapio::query()->with('postadoPor')->orderByDesc('id')->limit(40)->get()
                    ->reject(fn (Cardapio $c) => $atual && $c->inicio()->isSameDay($atual->inicio()))
                    ->unique(fn (Cardapio $c) => $c->inicio()->toDateString())->take(3)->values(),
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
            'hora_refeicao' => ['required', 'string', 'max:8'],
        ], ['opcao_id.required' => 'Escolha o prato.', 'hora_refeicao.required' => 'Informe o horário da refeição.']);
        $pedido = $this->cardapio->pedir($request->user(), (int) $dados['opcao_id'], $dados['observacao'] ?? null,
            $dados['dia'] ?? null, $dados['hora_refeicao'], exigirHora: true);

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
        $dados = $request->validate(['nome' => ['required', 'string', 'max:100'], 'dias' => ['nullable', 'array'], 'dias.*' => ['integer'],
            'hora_limite' => ['nullable', 'string', 'max:8']], ['nome.required' => 'Informe o nome da opção.']);
        // Formulário da tela sempre manda os dias (o campo `dias_enviados` diz que veio); sem ele (chamadas antigas) = todos.
        $dias = $request->boolean('dias_enviados') ? array_values($dados['dias'] ?? []) : null;
        $opcao = $this->cardapio->criarOpcao($request->user(), $dados['nome'], $dias, $request->boolean('premium'), $dados['hora_limite'] ?? null);

        return redirect()->to(route('cardapio.index').'#opcoes-light')
            ->with('ok', 'Opção "'.$opcao->nome.'" disponível ('.mb_strtolower(CardapioSemanal::textoDias($opcao->dias())).', '.$opcao->textoPrazo().').');
    }

    /** Dias e, vindo do formulário da tela (`prazo_enviado`), premium e horário limite da opção. */
    public function diasOpcao(Request $request, OpcaoLight $opcao): RedirectResponse
    {
        $dados = $request->validate(['dias' => ['nullable', 'array'], 'dias.*' => ['integer'], 'hora_limite' => ['nullable', 'string', 'max:8']]);
        $dias = array_values($dados['dias'] ?? []);
        $opcao = $request->boolean('prazo_enviado')
            ? $this->cardapio->atualizarOpcao($request->user(), $opcao, $dias, $request->boolean('premium'), $dados['hora_limite'] ?? null)
            : $this->cardapio->definirDias($request->user(), $opcao, $dias);

        return redirect()->to(route('cardapio.index').'#opcao-'.$opcao->id)
            ->with('ok', 'Opção "'.$opcao->nome.'"'.($opcao->premium ? ' (premium)' : '').': '.mb_strtolower(CardapioSemanal::textoDias($opcao->dias()))
                .', pedido '.$opcao->textoPrazo().'.');
    }

    public function excluirOpcao(Request $request, OpcaoLight $opcao): RedirectResponse
    {
        $opcao = $this->cardapio->excluirOpcao($request->user(), $opcao);

        return redirect()->to(route('cardapio.index').'#opcoes-light')->with('ok', 'Opção "'.$opcao->nome.'" excluída.');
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
