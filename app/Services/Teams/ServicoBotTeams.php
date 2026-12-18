<?php

namespace App\Services\Teams;

use Carbon\CarbonInterface;

/**
 * Um serviço do Bot Intranet Alumbra (um bot só para tudo, decisão do usuário em 18/12/2026). Serviço novo: crie a
 * classe, implemente estes métodos e acrescente em `BotTeams::SERVICOS` — a tela Parâmetros do Teams e a rota do bot
 * passam a mostrá-lo e a entregar a ele os cliques dos seus verbos.
 */
interface ServicoBotTeams
{
    /** Chave estável (ex.: "avaliacao_os"). */
    public function chave(): string;

    public function nome(): string;

    /** O que o serviço faz, em uma ou duas frases para a tela. */
    public function descricao(): string;

    /** O que a pessoa faz no Teams (botões, campos). */
    public function interacao(): string;

    /** Quem recebe. */
    public function destinatarios(): string;

    /** @return list<string> chaves dos gatilhos (`GatilhosTeams::CATALOGO`) que mandam pelo bot */
    public function gatilhos(): array;

    /** @return list<string> verbos do `Action.Execute` que este serviço responde */
    public function verbos(): array;

    /** Clique num botão do cartão (invoke "adaptiveCard/action") com um dos `verbos()`: resposta do invoke. */
    public function responder(array $atividade): array;

    /** @return array<string, int> números do período para a tela (rótulo => quantidade) */
    public function indicadores(CarbonInterface $desde): array;
}
