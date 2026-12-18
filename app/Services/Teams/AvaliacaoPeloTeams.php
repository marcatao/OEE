<?php

namespace App\Services\Teams;

use App\Models\Manutencao\OrdemServico;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Avaliação da OS com botões no Teams (pedido do usuário em 18/12/2026), pelo bot (`BotTeams`):
 * - Ótimo e Bom gravam na hora e encerram a OS; Ruim abre no próprio cartão a caixa da justificativa (obrigatória) e a
 *   OS volta para a manutenção — a MESMA regra do portal (`FluxoOrdemServico::avaliar(..., 'teams')`, histórico
 *   "pelo Teams").
 * - Só avalia quem o portal deixaria (`AcessoOs::podeAvaliar`: o solicitante; OS do IoT = administrador da unidade),
 *   reconhecido pelo id do Entra ID de quem clicou. OS já avaliada ou fora de "Concluída" = o cartão só informa.
 * - Depois do clique o cartão é trocado pelo resultado (sem botões), para ninguém clicar de novo.
 */
class AvaliacaoPeloTeams
{
    /** Botão => nota gravada (as mesmas do portal: Ótimo = excelente, Bom = boa). */
    public const NOTAS = ['excelente' => 'Ótimo', 'boa' => 'Bom', 'ruim' => 'Ruim'];

    public const VERBO = 'avaliar';

    public function __construct(private readonly FluxoOrdemServico $fluxo) {}

    /**
     * Cartão do aviso de conclusão/lembrete, montado do texto do gatilho (`GatilhosChamadosTeams::texto`): a 1ª linha
     * em negrito é o título, "Mais informações" vira o botão "Abrir a OS" e a linha dos links de avaliação dá lugar aos
     * botões.
     */
    public function cartaoDoAviso(OrdemServico $os, string $texto): array
    {
        $linhas = preg_split('/\R/u', trim($texto)) ?: [];
        $titulo = trim((string) array_shift($linhas), "* \t");
        $link = null;
        $corpo = [];
        foreach ($linhas as $l) {
            $l = trim($l);
            if ($l === '' || str_starts_with($l, '**Como foi o atendimento?**')) {
                continue;
            }
            if (preg_match('~^\*\*Mais informações:\*\*\s*(https?://\S+)$~u', $l, $m)) {
                $link = $m[1];

                continue;
            }
            $corpo[] = $l;
        }

        return $this->cartao($os, $titulo, $corpo, $link);
    }

    /** @param  list<string>  $linhas  texto com **negrito** e [links](…) (o Teams entende esse markdown) */
    public function cartao(OrdemServico $os, string $titulo, array $linhas, ?string $link = null, ?string $erro = null): array
    {
        $link ??= rescue(fn () => route('os.ordens.show', $os), null, false);
        $corpo = [['type' => 'TextBlock', 'text' => $titulo, 'weight' => 'Bolder', 'size' => 'Medium', 'wrap' => true]];
        foreach ($linhas as $l) {
            $corpo[] = ['type' => 'TextBlock', 'text' => $l, 'wrap' => true, 'spacing' => 'Small'];
        }
        if ($erro) {
            $corpo[] = ['type' => 'TextBlock', 'text' => $erro, 'wrap' => true, 'color' => 'Attention', 'weight' => 'Bolder'];
        }
        $corpo[] = ['type' => 'TextBlock', 'text' => 'Como foi o atendimento?', 'weight' => 'Bolder', 'wrap' => true, 'spacing' => 'Medium'];
        $dados = fn (string $nota) => ['os' => (int) $os->id, 'nota' => $nota];

        $acoes = [
            ['type' => 'Action.Execute', 'title' => self::NOTAS['excelente'], 'verb' => self::VERBO, 'data' => $dados('excelente'), 'style' => 'positive'],
            ['type' => 'Action.Execute', 'title' => self::NOTAS['boa'], 'verb' => self::VERBO, 'data' => $dados('boa')],
            ['type' => 'Action.ShowCard', 'title' => self::NOTAS['ruim'], 'card' => ['type' => 'AdaptiveCard', 'body' => [
                ['type' => 'Input.Text', 'id' => 'justificativa', 'isMultiline' => true, 'isRequired' => true, 'maxLength' => 500,
                    'label' => 'Conte o que não ficou bom (a OS volta para a manutenção)', 'errorMessage' => 'Escreva a justificativa.'],
            ], 'actions' => [
                ['type' => 'Action.Execute', 'title' => 'Enviar avaliação Ruim', 'verb' => self::VERBO, 'data' => $dados('ruim'),
                    'associatedInputs' => 'auto', 'style' => 'destructive'],
            ]]],
        ];
        if ($link) {
            $acoes[] = ['type' => 'Action.OpenUrl', 'title' => 'Abrir a OS', 'url' => $link];
        }

        return ['type' => 'AdaptiveCard', '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json', 'version' => '1.4',
            'body' => $corpo, 'actions' => $acoes];
    }

    /** Cartão final (sem botões). `$cor` = Good | Attention | Warning | Default. */
    public function cartaoResultado(string $titulo, array $linhas, string $cor = 'Good', ?string $link = null): array
    {
        $corpo = [['type' => 'TextBlock', 'text' => $titulo, 'weight' => 'Bolder', 'size' => 'Medium', 'wrap' => true, 'color' => $cor]];
        foreach ($linhas as $l) {
            $corpo[] = ['type' => 'TextBlock', 'text' => $l, 'wrap' => true, 'spacing' => 'Small'];
        }

        return array_filter(['type' => 'AdaptiveCard', '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json', 'version' => '1.4',
            'body' => $corpo, 'actions' => $link ? [['type' => 'Action.OpenUrl', 'title' => 'Abrir a OS', 'url' => $link]] : null]);
    }

    /**
     * Clique num botão do cartão (invoke "adaptiveCard/action"): grava a avaliação e devolve o cartão que fica no lugar.
     *
     * @return array<string, mixed> resposta do invoke
     */
    public function responder(array $atividade): array
    {
        $acao = (array) ($atividade['value']['action'] ?? []);
        $dados = (array) ($acao['data'] ?? []);
        if (($acao['verb'] ?? null) !== self::VERBO) {
            return $this->resposta($this->cartaoResultado('Ação não reconhecida.', [], 'Warning'));
        }
        $os = OrdemServico::withoutGlobalScopes()->find((int) ($dados['os'] ?? 0));
        $nota = (string) ($dados['nota'] ?? '');
        $usuario = BotTeams::usuarioDoOid((string) ($atividade['from']['aadObjectId'] ?? ''));
        if (! $os) {
            return $this->resposta($this->cartaoResultado('Ordem de serviço não encontrada.', [], 'Warning'));
        }
        $link = rescue(fn () => route('os.ordens.show', $os), null, false);
        $numero = $os->numeroFormatado();
        if (! $usuario || ! $usuario->ativo) {
            return $this->resposta($this->cartaoResultado('Não foi possível registrar a avaliação.',
                ['Seu usuário não está ativo no portal. Avalie pelo portal ou fale com a TI.'], 'Attention', $link));
        }
        if ($os->status !== 'concluida') {
            return $this->resposta($this->cartaoResultado("OS {$numero}: nada a avaliar agora.", [$os->avaliacao && $os->aceite_em
                ? 'Esta OS já foi avaliada: '.(self::NOTAS[$os->avaliacao] ?? $os->avaliacao).'.'
                : 'Ela não está esperando avaliação (situação: '.$os->rotuloStatus().').'], 'Default', $link));
        }
        if (! AcessoOs::podeAvaliar($usuario, $os)) {
            return $this->resposta($this->cartaoResultado('Não foi possível registrar a avaliação.',
                ['Só quem solicitou o serviço pode avaliar a OS.'], 'Attention', $link));
        }
        if (! isset(self::NOTAS[$nota])) {
            return $this->resposta($this->cartao($os, "Avalie a OS {$numero}", [], $link, 'Escolha Ótimo, Bom ou Ruim.'));
        }
        $justificativa = trim((string) ($dados['justificativa'] ?? ''));
        try {
            $this->fluxo->avaliar($os, $usuario, $nota, $justificativa !== '' ? $justificativa : null, 'teams');
        } catch (ValidationException $e) {
            return $this->resposta($this->cartao($os, "Avalie a OS {$numero}", ['**Título:** '.Str::limit((string) $os->titulo, 120)],
                $link, collect($e->errors())->flatten()->first()));
        }

        return $this->resposta($nota === 'ruim'
            ? $this->cartaoResultado("Avaliação registrada: Ruim — OS {$numero}", [
                'A OS voltou para a manutenção com a sua justificativa.',
                '**Justificativa:** '.Str::limit($justificativa, 500),
            ], 'Attention', $link)
            : $this->cartaoResultado('Obrigado! Avaliação registrada: '.self::NOTAS[$nota]." — OS {$numero}",
                ['A ordem de serviço foi encerrada.'], 'Good', $link));
    }

    private function resposta(array $cartao): array
    {
        return ['statusCode' => 200, 'type' => BotTeams::CARTAO, 'value' => $cartao];
    }
}
