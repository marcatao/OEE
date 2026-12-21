<?php

namespace App\Http\Controllers;

use App\Services\Seguranca\ControleApis;
use App\Services\Teams\BotTeams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ponto de extremidade do Bot Intranet Alumbra (`POST /oee/api/teams/bot`, cadastrado no recurso "Azure Bot"). Sem login
 * do portal: quem autentica é o token da Microsoft, conferido pelo `BotTeams::validar` antes de qualquer coisa. Cada
 * clique vai para o serviço do bot dono do verbo (`BotTeams::SERVICOS`).
 */
class TeamsBotController extends Controller
{
    public function __construct(private readonly BotTeams $bot) {}

    public function receber(Request $request): JsonResponse|Response
    {
        $atividade = (array) $request->json()->all();
        try {
            $this->bot->validar($request->header('Authorization'), $atividade);
        } catch (RuntimeException $e) {
            Log::warning('Bot do Teams: pedido recusado. '.$e->getMessage());
            // O motivo vai para a aba Erros do Controle de APIs, nunca para quem chamou (a resposta continua vazia).
            $request->attributes->set(ControleApis::ATRIBUTO_MOTIVO, 'Recusado: '.$e->getMessage());

            return response('', 401);
        }
        rescue(fn () => $this->bot->guardarConversa($atividade), null, false);

        if (($atividade['type'] ?? null) === 'invoke' && ($atividade['name'] ?? null) === 'adaptiveCard/action') {
            $servico = BotTeams::servicoDoVerbo((string) ($atividade['value']['action']['verb'] ?? ''));

            return response()->json($servico ? $servico->responder($atividade) : ['statusCode' => 200, 'type' => BotTeams::CARTAO,
                'value' => ['type' => 'AdaptiveCard', 'version' => '1.4', 'body' => [['type' => 'TextBlock', 'wrap' => true,
                    'text' => 'Esta ação não está mais disponível.']]]]);
        }

        // Mensagem escrita para o bot, instalação etc.: só guarda a conversa (o bot ainda não conversa).
        return response('', 200);
    }
}
