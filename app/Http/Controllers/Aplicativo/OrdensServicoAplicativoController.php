<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Manutencao\InteracaoController;
use App\Http\Controllers\Manutencao\SolicitacaoController;
use App\Models\Manutencao\ChecklistOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** API da função "Ordens de serviço" do aplicativo. Regras em App\Services\Aplicativo\OrdensServicoAplicativo. */
class OrdensServicoAplicativoController extends Controller
{
    public function __construct(private OrdensServicoAplicativo $os) {}

    public function resumo(Request $request): JsonResponse
    {
        return response()->json($this->os->resumo($request->user()));
    }

    public function chamados(Request $request): JsonResponse
    {
        return response()->json($this->os->chamados($request->user()));
    }

    public function solicitacoes(Request $request): JsonResponse
    {
        $u = $request->user();

        return response()->json([
            'pendentes' => $this->os->pendentesComRecusa($u),
            'minhas' => $this->os->minhasSolicitacoes($u)->map(fn ($ss) => $this->os->ssPublica($ss))->values(),
        ]);
    }

    /** Detalhe da SS só para leitura (app 0.33.0+): "Minhas solicitações" e "Meus chamados". */
    public function detalheSs(Request $request, int $solicitacao): JsonResponse
    {
        return response()->json($this->os->detalheSs($request->user(), $solicitacao));
    }

    public function formulario(Request $request): JsonResponse
    {
        // `?ferramentaria=1` (app 0.32.0+): o app que já pede o molde e o prazo de entrega recebe também a Ferramentaria.
        return response()->json($this->os->formulario($request->user(), $request->boolean('ferramentaria')));
    }

    /**
     * Abrir SS: as mesmas validações e regras da tela do portal (SolicitacaoController::abrir), com `solicitante_id`
     * (em nome de outro Solicitante da unidade) e `anexos[]` (fotos e vídeos, multipart).
     */
    public function abrir(Request $request): JsonResponse
    {
        $ss = app(SolicitacaoController::class)->abrir($request, 'aplicativo');
        $anexos = $ss->anexos()->count();

        $destino = $ss->unidade === 'ferramentaria' ? 'para a aprovação de Projetos' : 'para a manutenção';

        return response()->json(['ok' => true, 'mensagem' => "Solicitação {$ss->numeroFormatado()} enviada {$destino}."
            .($anexos ? " {$anexos} anexo(s) enviado(s)." : ''), 'solicitacao' => $this->os->ssPublica($ss->fresh())]);
    }

    /** Busca de solicitantes da unidade (campo "Solicitante" da abertura). */
    public function solicitantes(Request $request): JsonResponse
    {
        $dados = $request->validate(['unidade' => ['required', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:80']]);

        return response()->json(['solicitantes' => $this->os->solicitantes($request->user(), $dados['unidade'], (string) ($dados['q'] ?? ''))]);
    }

    /** Foto de perfil de um usuário (lista de solicitantes); sem foto = 404 e o app mostra as iniciais. */
    public function foto(int $usuario): Response
    {
        $p = Usuario::findOrFail($usuario);
        abort_unless($p->temFoto(), 404);

        return Storage::disk('local')->response($p->foto, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function assumir(Request $request, int $solicitacao): JsonResponse
    {
        $os = $this->os->assumir($request->user(), $solicitacao);

        return response()->json(['ok' => true, 'mensagem' => "Você assumiu: emitida a {$os->numeroFormatado()}.",
            'ordem' => $this->os->detalhe($request->user(), $this->os->buscarOs($request->user(), $os->id))]);
    }

    /** Consulta leve a cada toque do alarme: SS que ainda devem tocar para o usuário. */
    public function alerta(Request $request): JsonResponse
    {
        return response()->json(['pendentes' => $this->os->alerta($request->user())]);
    }

    /** Recusar a SS: só ela para de tocar para este mantenedor; o histórico registra "SS não aceita por …". */
    public function recusar(Request $request, int $solicitacao): JsonResponse
    {
        $this->os->recusar($request->user(), $solicitacao);

        return response()->json(['ok' => true, 'pendentes' => $this->os->alerta($request->user())]);
    }

    /** "Avaliar SS": a SS com os campos editáveis, as listas do formulário, as fotos/vídeos e os mantenedores da área. */
    public function revisao(Request $request, int $solicitacao): JsonResponse
    {
        return response()->json($this->os->revisao($request, $solicitacao));
    }

    /**
     * Aprovar a SS (revisada no app): os mesmos campos da abertura (os alterados ficam no histórico) + `mantenedores[]`
     * e `observacao`; a OS é gerada com quem aprova como principal. Sem `ordem` na volta = a SS só foi salva.
     */
    public function aprovar(Request $request, int $solicitacao): JsonResponse
    {
        ['os' => $os, 'mensagem' => $mensagem] = $this->os->aprovar($request, $solicitacao);

        return response()->json(['ok' => true, 'mensagem' => $mensagem,
            'ordem' => $os ? $this->os->detalhe($request->user(), $this->os->buscarOs($request->user(), $os->id)) : null]);
    }

    /**
     * "Só salvar as alterações" (app 0.32.0+): grava a revisão da SS sem aprovar — a MESMA regra do "Só salvar" do portal
     * (SolicitacaoController::revisarEAprovar com `acao=salvar`; os campos alterados vão para o histórico). A SS continua
     * pendente. Exige os campos da revisão (sem eles a regra aprovaria).
     */
    public function salvarRevisao(Request $request, int $solicitacao): JsonResponse
    {
        $request->validate(['descricao' => ['required', 'string']], ['descricao.required' => 'Descreva o problema ou o serviço.']);
        $request->merge(['acao' => 'salvar']);
        ['mensagem' => $mensagem] = $this->os->aprovar($request, $solicitacao);

        return response()->json(['ok' => true, 'mensagem' => $mensagem]);
    }

    /** Foto ou vídeo da abertura da SS (a mesma regra do portal: só quem vê a SS). */
    public function anexo(Request $request, int $anexo): Response
    {
        return app(SolicitacaoController::class)->anexo($request, $anexo);
    }

    /** "Remover mantenedor" da OS (só quem ainda não tem apontamento nela). */
    public function removerMantenedor(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate(['mantenedor_id' => ['required', 'integer']], ['mantenedor_id.required' => 'Escolha o mantenedor.']);
        $this->os->removerMantenedor($request->user(), $ordem, (int) $dados['mantenedor_id']);

        return $this->show($request, $ordem);
    }

    public function rejeitar(Request $request, int $solicitacao): JsonResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Escreva o motivo da rejeição.']);
        $this->os->rejeitar($request->user(), $solicitacao, $dados['motivo']);

        return response()->json(['ok' => true]);
    }

    public function ordens(Request $request): JsonResponse
    {
        // Parâmetros (app 0.22.0+): mantenedor_id ("Apontar como"), de, ate, situacoes[] e responsavel — a mesma fila e
        // os mesmos filtros da página "Apontar horas" do portal. Apps antigos não mandam nada: a lista de sempre.
        $parametros = $request->only(['mantenedor_id', 'de', 'ate', 'situacoes', 'responsavel', 'areas']); // areas: app 0.33.0+

        return response()->json([
            'ordens' => $this->os->listaOrdens($request->user(), $parametros),
            'apontar_como' => $this->os->apontarComo($request->user(), $parametros['mantenedor_id'] ?? null),
        ]);
    }

    public function avaliacoes(Request $request): JsonResponse
    {
        return response()->json(['ordens' => $this->os->listaAvaliacoes($request->user())]);
    }

    /** Quadro "Estoque" da OS (app 0.25.0+): inclui o produto (baixa na hora) e devolve o detalhe atualizado. */
    public function incluirEstoque(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate([
            'produto_id' => ['required', 'integer'],
            'quantidade' => ['required', 'integer', 'min:1', 'max:100000'],
        ], ['produto_id.required' => 'Escolha o produto do estoque.', 'quantidade.min' => 'Informe uma quantidade maior que zero.']);
        $this->os->incluirEstoque($request->user(), $ordem, (int) $dados['produto_id'], (int) $dados['quantidade']);

        return $this->show($request, $ordem);
    }

    /** Remove o item do estoque da OS (devolve ao estoque) e devolve o detalhe atualizado. */
    public function removerEstoque(Request $request, int $item): JsonResponse
    {
        return $this->show($request, $this->os->removerEstoque($request->user(), $item));
    }

    /** "Lançar horas manualmente" (app 0.25.0+): início e fim no horário local ("aaaa-mm-dd hh:mm"). */
    public function lancarHoras(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate([
            'mantenedor_id' => ['required', 'integer'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'minutos_normais' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'minutos_extras' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], ['mantenedor_id.required' => 'Escolha o mantenedor.', 'inicio.required' => 'Informe o início.', 'fim.required' => 'Informe o fim.']);
        $this->os->lancarHoras($request->user(), $ordem, $dados);

        return $this->show($request, $ordem);
    }

    /** "Ver imagens (N)": fotos e vídeos da OS (app 0.25.0+). */
    public function galeria(Request $request, int $ordem): JsonResponse
    {
        return response()->json($this->os->galeria($request->user(), $ordem));
    }

    /** "Ver chat": mensagens e histórico da OS, como no portal (app 0.25.0+). */
    public function conversa(Request $request, int $ordem): JsonResponse
    {
        return response()->json($this->os->conversa($request->user(), $ordem));
    }

    /** Envia mensagem (texto e/ou fotos, multipart `anexos[]`) na conversa da OS; devolve a conversa atualizada. */
    public function enviarMensagem(Request $request, int $ordem): JsonResponse
    {
        return response()->json($this->os->enviarMensagem($request, $ordem));
    }

    /** Arquivo de uma mensagem da OS (a mesma regra do portal: só quem vê a OS). */
    public function anexoInteracao(Request $request, int $anexo): Response
    {
        return app(InteracaoController::class)->anexo($request, $anexo);
    }

    public function show(Request $request, int $ordem): JsonResponse
    {
        return response()->json($this->os->detalhe($request->user(), $this->os->buscarOs($request->user(), $ordem)));
    }

    public function iniciar(Request $request, int $ordem): JsonResponse
    {
        // mantenedor_id (opcional): iniciar para outro mantenedor ("Apontar como"; só quem aprova OS da área).
        $this->os->iniciar($request->user(), $ordem, $request->integer('mantenedor_id') ?: null);

        return $this->show($request, $ordem);
    }

    public function encerrar(Request $request, int $apontamento): JsonResponse
    {
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:1000'],
            'concluir_os' => ['nullable', 'boolean'],
            'maquina_parada' => ['nullable', 'boolean'],
            'fim_utc' => ['nullable', 'string', 'max:40'],
        ], ['descricao.required' => 'Descreva o serviço feito neste apontamento.']);
        $os = $this->os->encerrar($request->user(), $apontamento, $dados['descricao'], (bool) ($dados['concluir_os'] ?? false),
            array_key_exists('maquina_parada', $dados) && $dados['maquina_parada'] !== null ? (bool) $dados['maquina_parada'] : null,
            $dados['fim_utc'] ?? null);

        // "aviso": pediu para concluir, mas a OS ainda tem pendências — o apontamento foi encerrado assim mesmo.
        return response()->json($this->os->detalhe($request->user(), $os) + ['aviso' => $this->os->avisoEncerramento]);
    }

    public function acao(Request $request, int $ordem): JsonResponse
    {
        // app 0.33.0+: `concluida_em` (ISO 8601, com fuso) = "Data/hora da conclusão"; sem ele = como antes.
        $dados = $request->validate(['acao' => ['required', 'string'], 'observacao' => ['nullable', 'string', 'max:2000'],
            'concluida_em' => ['nullable', 'date']]);
        $this->os->acao($request->user(), $ordem, $dados['acao'], $dados['observacao'] ?? null,
            ! empty($dados['concluida_em']) ? CarbonImmutable::parse($dados['concluida_em'])->utc() : null);

        return $this->show($request, $ordem);
    }

    /** Checklist da preventiva: respostas dos itens informados ({respostas: [{id, resposta, observacao}]}). */
    public function checklist(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate([
            'respostas' => ['required', 'array'],
            'respostas.*.id' => ['required', 'integer'],
            'respostas.*.resposta' => ['nullable', Rule::in(array_keys(ChecklistOs::RESPOSTAS))],
            'respostas.*.observacao' => ['nullable', 'string', 'max:300'],
        ]);
        $this->os->responderChecklist($request->user(), $ordem, $dados['respostas']);

        return $this->show($request, $ordem);
    }

    /** "Adicionar mantenedor": inclui outro mantenedor da área na OS (aparece em "Minhas OS" dele). */
    public function adicionarMantenedor(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate(['mantenedor_id' => ['required', 'integer']], ['mantenedor_id.required' => 'Escolha o mantenedor.']);
        $this->os->adicionarMantenedor($request->user(), $ordem, (int) $dados['mantenedor_id']);

        return $this->show($request, $ordem);
    }

    public function avaliar(Request $request, int $ordem): JsonResponse
    {
        $dados = $request->validate([
            'avaliacao' => ['required', Rule::in(array_keys(OrdemServico::AVALIACOES))],
            'observacao' => ['nullable', 'string', 'max:500'],
            'assinatura' => ['required', 'string'],
            'nome' => ['nullable', 'string', 'max:120'],
        ], ['avaliacao.required' => 'Escolha Excelente, Boa ou Ruim.', 'assinatura.required' => 'Peça para o solicitante assinar no quadro.']);
        $os = $this->os->avaliar($request->user(), $ordem, $dados['avaliacao'], $dados['observacao'] ?? null, $dados['assinatura'], $dados['nome'] ?? null);

        return response()->json(['ok' => true, 'status' => $os->status, 'mensagem' => $os->status === 'encerrada'
            ? 'Avaliação registrada: OS encerrada.' : 'Avaliação Ruim registrada: a OS voltou para a manutenção.']);
    }
}
