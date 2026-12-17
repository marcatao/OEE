<?php

namespace App\Services\Aplicativo;

use App\Models\Integra\Postagem;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Usuario;
use App\Services\Cardapio\CardapioSemanal;
use App\Services\HorarioApontamento;
use App\Services\Integra\HtmlPostagem;
use App\Services\Integra\MuralIntegra;
use App\Services\PanoramaMaquinas;
use App\Services\Periodo;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Tela inicial do aplicativo (pedido do usuário em 12/12/2026): painéis conforme o acesso de quem entrou, com as
 * MESMAS regras do portal — OEE de hoje da fábrica (PanoramaMaquinas, permissão dashboard_maquina ou o perfil operador,
 * só as máquinas das unidades dele), resumo das OS (AcessoOs::filtrar), últimas postagens do Integra
 * (MuralIntegra::feed) e o cardápio da semana com o pedido de prato de hoje (CardapioSemanal). Cada bloco que falha volta
 * vazio (nunca derruba a tela).
 */
class InicioAplicativo
{
    public const POSTAGENS = 4;

    public function __construct(
        private PanoramaMaquinas $panorama,
        private MuralIntegra $mural,
        private HtmlPostagem $html,
        private CardapioSemanal $cardapio,
        private OrdensServicoAplicativo $os,
    ) {}

    public function montar(Usuario $u): array
    {
        return [
            'servidor_agora' => now()->toIso8601String(),
            'oee' => $this->bloco(fn () => $this->oee($u)),
            'os' => $this->bloco(fn () => $this->ordensServico($u)),
            'integra' => $this->bloco(fn () => $this->integra($u)),
            'cardapio' => $this->bloco(fn () => $this->cardapio($u)),
        ];
    }

    /** OEE (IoT) de hoje da fábrica (somas das máquinas que o usuário enxerga), em cache de 60 s por conjunto de unidades. */
    public function oee(Usuario $u): ?array
    {
        if (! $u->pode('dashboard_maquina') && ! ($u->temPerfil('operador') && $u->pode('apontamentos'))) {
            return null;
        }
        $unidades = $u->unidadesVisiveis();
        $chave = 'app-inicio-oee:'.($unidades === null ? 'todas' : implode(',', collect($unidades)->sort()->all()));

        return Cache::remember($chave, 60, function () {
            $hoje = Periodo::de('hoje');
            $maquinas = Maquina::where('ativo', true)->comIotAtivo()->get();
            $g = $this->panorama->montar($maquinas, $hoje->inicio, $hoje->fim);
            $geral = $g['geral'];

            return [
                'oee' => $this->pct($geral['oeeIot'] ?? null),
                'disponibilidade' => $this->pct($geral['disponibilidade'] ?? null),
                'performance' => $this->pct(isset($geral['performance']) ? min(1.0, (float) $geral['performance']) : null),
                'qualidade' => $this->pct($geral['qualidade'] ?? null),
                'pecas' => (int) ($geral['pecas'] ?? 0),
                'perdas' => (float) ($geral['perdas'] ?? 0),
                'maquinas' => $maquinas->count(),
                'produzindo' => (int) ($g['contagem']['produzindo'] ?? 0),
                'paradas' => (int) ($g['contagem']['parada'] ?? 0),
                'atualizado_em' => now()->toIso8601String(),
            ];
        });
    }

    /** Resumo das OS que o usuário vê (as mesmas listas do portal). */
    public function ordensServico(Usuario $u): ?array
    {
        $mantenedor = $u->temPerfil(...array_values(config('oee.mantenedores_area')));
        if (! $mantenedor && ! $u->pode('os_solicitar') && ! $u->pode('os_aprovar') && ! $u->pode('solicitacoes_manutencao')) {
            return null;
        }
        $abertas = AcessoOs::filtrar(OrdemServico::query()->whereIn('status', OrdemServico::STATUS_ABERTOS), $u);
        $porStatus = (clone $abertas)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($t) => (int) $t);
        $m = AcessoOs::mantenedorDo($u);
        $fuso = HorarioApontamento::fuso();
        $recentes = (clone $abertas)->with(['maquina'])->orderByDesc('id')->limit(3)->get()
            ->map(fn (OrdemServico $os) => [
                'id' => (int) $os->id,
                'numero' => $os->numeroFormatado(),
                'titulo' => (string) $os->titulo,
                'situacao' => $os->rotuloStatusCurto(),
                'status' => (string) $os->status,
                'alta' => in_array((string) $os->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true),
                'maquina' => $os->maquina?->nome,
                'emitida' => $os->criado_em?->setTimezone($fuso)->format('d/m H:i'),
            ])->values()->all();

        return [
            'abertas' => (int) $porStatus->sum(),
            'em_execucao' => (int) ($porStatus['em_execucao'] ?? 0),
            'aguardando' => (int) (($porStatus['aguardando_material'] ?? 0) + ($porStatus['aguard_solicitante'] ?? 0)),
            'na_fila' => (int) ($porStatus['aberta'] ?? 0),
            'ss_pendentes' => AcessoOs::podeAprovar($u) ? $this->os->pendentesParaAprovar($u)->count() : 0,
            'minhas' => $m ? $this->os->minhasOrdens($u, $m)->count() : null,
            'para_avaliar' => $m ? $this->os->paraAvaliar($u, $m)->count() : null,
            'recentes' => $recentes,
            'pode_abrir_app' => $mantenedor,
        ];
    }

    /** Últimas postagens do mural (fixadas primeiro), sem HTML: título, resumo, autor e a 1ª imagem. */
    public function integra(Usuario $u): ?array
    {
        if (! $u->pode('integra')) {
            return null;
        }

        return ['postagens' => collect($this->mural->feed($u, [], 1, self::POSTAGENS)->items())
            ->map(fn (Postagem $p) => $this->postagem($p, resumo: true))->values()->all()];
    }

    /** Postagem para o app (resumo na lista; texto inteiro no detalhe). */
    public function postagem(Postagem $p, bool $resumo = false): array
    {
        $partes = $this->html->separarImagens($this->html->limpar($p->MENSAGEM));
        $imagens = collect($partes['imagens'])->map(fn ($i) => preg_match('~/integra/imagens/(\d+)~', (string) $i['src'], $m) ? (int) $m[1] : null)
            ->filter()->values()->all();
        $quando = $p->DT_POST ?? $p->DT_DESTAQUE;

        return [
            'id' => (int) $p->ID_POST,
            'titulo' => (string) ($p->portal?->titulo ?: trim((string) $p->tag?->NOME_TAG) ?: 'Integra'),
            'assunto' => $p->tag ? trim((string) $p->tag->NOME_TAG) : null,
            'texto' => $this->html->texto($partes['html'], $resumo ? 180 : 20000),
            'autor' => $p->autor?->nome ?? 'Autor não identificado',
            'autor_id' => $p->autor ? (int) $p->autor->id : null,
            'autor_tem_foto' => (bool) $p->autor?->temFoto(),
            'quando' => $quando ? CarbonImmutable::instance($quando)->utc()->toIso8601String() : null,
            'fixada' => $p->fixada(),
            'curtidas' => (int) ($p->curtidas_count ?? 0),
            'comentarios' => (int) ($p->comentarios_count ?? 0),
            'imagens' => $resumo ? array_slice($imagens, 0, 1) : $imagens,
        ];
    }

    /** Cardápio da semana e o pedido de prato de hoje do usuário. */
    public function cardapio(Usuario $u): ?array
    {
        if (! $u->pode('cardapio')) {
            return null;
        }
        $atual = $this->cardapio->atual();
        $pedido = $this->cardapio->pedidoDe($u);
        $valido = $pedido && ! $pedido->cancelado_em;

        return [
            'atual' => $atual ? ['id' => (int) $atual->id, 'periodo' => $atual->periodo(), 'observacao' => $atual->observacao] : null,
            'light' => [
                'prazo_aberto' => $this->cardapio->prazoAberto(),
                'ate' => $this->cardapio->horaLimite(),
                'pedido' => $valido ? ['opcao_id' => (int) $pedido->opcao_id, 'nome' => (string) $pedido->opcao?->nome,
                    'observacao' => $pedido->observacao, 'hora_refeicao' => $pedido->hora_refeicao] : null,
                'opcoes' => $this->cardapio->opcoesDoDia()->filter(fn ($o) => $this->cardapio->opcaoAberta($o, $this->cardapio->hoje()))->values()->map(fn ($o) => ['id' => (int) $o->id, 'nome' => (string) $o->nome])->values()->all(),
            ],
        ];
    }

    private function pct(mixed $v): ?float
    {
        return $v === null ? null : round((float) $v * 100, 1);
    }

    private function bloco(callable $f): mixed
    {
        try {
            return $f();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
