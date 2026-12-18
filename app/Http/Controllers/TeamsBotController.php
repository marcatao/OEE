<?php

namespace App\Http\Controllers;

use App\Services\Teams\AvaliacaoPeloTeams;
use App\Services\Teams\BotTeams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ponto de extremidade do bot do Teams (`POST /oee/api/teams/bot`, cadastrado no recurso "Azure Bot"). Sem login do
 * portal: quem autentica é o token da Microsoft, conferido pelo `BotTeams::validar` antes de qualquer coisa.
 */
class TeamsBotController extends Controller
{
    public function __construct(private readonly BotTeams $bot, private readonly AvaliacaoPeloTeams $avaliacao) {}

    public function receber(Request $request): JsonResponse|Response
    {
        $atividade = (array) $request->json()->all();
        try {
            $this->bot->validar($request->header('Authorization'), $atividade);
        } catch (RuntimeException $e) {
            Log::warning('Bot do Teams: pedido recusado. '.$e->getMessage());

            return response('', 401);
        }
        rescue(fn () => $this->bot->guardarConversa($atividade), null, false);

        if (($atividade['type'] ?? null) === 'invoke' && ($atividade['name'] ?? null) === 'adaptiveCard/action') {
            return response()->json($this->avaliacao->responder($atividade));
        }

        // Mensagem escrita para o bot, instalação etc.: só guarda a conversa (o bot ainda não conversa).
        return response('', 200);
    }
}
