<?php

namespace App\Services\Notificacoes;

use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Notificacoes\NotificacaoDispensada;
use App\Models\Usuario;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use App\Services\Biblioteca\GestaoBiblioteca;
use App\Services\Cardapio\CardapioSemanal;
use App\Services\Integra\HtmlPostagem;
use App\Services\Integra\MuralIntegra;
use App\Services\InventarioTi\TermosResponsabilidade;
use App\Services\Manutencao\EscalonamentoManutencao;
use App\Services\Sugestoes\SugestoesMelhorias;
use App\Support\AcessoOs;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notificações do usuário logado (sino do topo, pedido do usuário em 26/11/2026): o que antes aparecia em faixas no
 * topo de todas as páginas, num lugar só, e o que o navegador mostra em pop-up no Windows (public/js/componentes.js,
 * `[data-notificacoes]`, consultando a rota `notificacoes` a cada minuto).
 *
 * Cada item tem um `id` estável (tipo + registro): o navegador só mostra o pop-up de ids que ainda não viu. Uma fonte
 * que falha (banco sem a tabela) fica de fora sem derrubar a página.
 *
 * Dispensar (15/12/2026): o "X" do item ou abrir o lugar dele (`dispensar`) grava o id em `notificacoes_dispensadas`
 * e o item some da lista daquele usuário; se o item mudar (id novo: outro comentário, outro prazo…), volta.
 */
class NotificacoesUsuario
{
    public function __construct(private readonly OrdensServicoAplicativo $os, private readonly TermosResponsabilidade $termos,
        private readonly MuralIntegra $integra, private readonly HtmlPostagem $html, private readonly CardapioSemanal $cardapio,
        private readonly SugestoesMelhorias $sugestoes) {}

    /** SS pendentes da Ferramentaria na vez deste gestor (nível 1 ou 2). */
    private function ssFerramentariaParaAprovar(Usuario $u)
    {
        if (! AcessoOs::ehGestorFerramentaria($u)) {
            return collect();
        }

        return AcessoOs::filtrar(SolicitacaoServico::query(), $u)->where('unidade', 'ferramentaria')
            ->where('status', 'pendente')->orderBy('id')->limit(30)->get()
            ->filter(fn ($ss) => AcessoOs::podeAprovarFerramentaria($u, $ss))->values();
    }

    /** @return list<array{id: string, tipo: string, titulo: string, texto: string, url: string, quando: string|null, urgente: bool}> */
    public function para(Usuario $u): array
    {
        $itens = [];

        // Escalonamento da Manutenção (18/12/2026): Gestor de Manutenção e Diretor Industrial, até o "Ciente" (no quadro
        // fixo do topo das páginas, layouts.partials.escalonamentos) ou o chamado ser atendido/concluído.
        if (AcessoOs::ehGestaoManutencao($u)) {
            foreach ($this->fonte(fn () => app(EscalonamentoManutencao::class)->alertasPara($u)) as $a) {
                $itens[] = $this->item('escal-'.$a['id'], 'escalonamento', $a['titulo'], $a['limite'].' · '.$a['texto'],
                    (string) $a['url'], null, true);
            }
        }

        // SS esperando quem atende: a MESMA regra do alerta do app (só quem tem cadastro de mantenedor ativo, só as SS da
        // unidade desse cadastro; 15/12/2026).
        foreach ($this->fonte(fn () => $this->os->pendentesParaAlerta($u)) as $ss) {
            $maquina = $ss->maquina ? trim(rtrim((string) $ss->maquina->codigo).' · '.$ss->maquina->nome) : null;
            $itens[] = $this->item('ss-'.$ss->id, 'ss', $ss->maquina_parada ? 'Nova SS — máquina parada' : 'Nova SS para atender',
                $ss->numeroFormatado().' — '.Str::limit((string) $ss->titulo, 60).($maquina ? ' ('.$maquina.')' : ''),
                route('os.solicitacoes.show', $ss->id), $ss->criado_em ?? null, (bool) $ss->maquina_parada);
        }

        // SS da Ferramentaria esperando a aprovação do gestor (17/12/2026): Gestor de Projetos (1º nível) e Gestor da
        // Ferramentaria (2º). O id muda de um nível para o outro (o aviso volta para o próximo gestor).
        foreach ($this->fonte(fn () => $this->ssFerramentariaParaAprovar($u)) as $ss) {
            $nivel = $ss->aguardaFerramentaria() ? 2 : 1;
            $itens[] = $this->item('ss-ferr-'.$ss->id.'-'.$nivel, 'ss', $nivel === 2 ? 'SS esperando a aprovação da Ferramentaria' : 'SS esperando a aprovação de Projetos',
                $ss->numeroFormatado().' — '.Str::limit((string) $ss->titulo, 60), route('os.solicitacoes.show', $ss->id), $ss->criado_em ?? null);
        }

        // OS concluídas esperando a avaliação do solicitante.
        foreach ($this->fonte(fn () => AcessoOs::pendentesDeAvaliacao($u)) as $os) {
            $itens[] = $this->item('os-avaliar-'.$os->id, 'avaliacao', 'OS concluída esperando a sua avaliação',
                $os->numeroFormatado().' — '.Str::limit((string) ($os->titulo ?: $os->descricao), 60),
                route('os.ordens.show', $os->id).'#avaliar', $os->concluida_em ?? null);
        }

        // OS "Aguardando solicitante" (09/12/2026): o solicitante é avisado do que a manutenção espera dele; responder na
        // conversa da OS a devolve para "Em execução".
        foreach ($this->fonte(fn () => $this->aguardandoResposta($u)) as [$os, $h]) {
            $itens[] = $this->item('os-retorno-'.$os->id.'-'.$h?->id, 'retorno', 'A manutenção espera a sua resposta',
                $os->numeroFormatado().' — '.Str::limit((string) ($h?->observacao ?: ($os->titulo ?: $os->descricao)), 80),
                route('os.ordens.show', $os->id).'#interacoes', $h?->criado_em, false);
        }

        // ... e os mantenedores da OS veem que o solicitante respondeu (a OS voltou sozinha; aviso por 3 dias ou até
        // acontecer outra coisa na OS).
        foreach ($this->fonte(fn () => $this->solicitanteRespondeu($u)) as [$os, $h]) {
            $itens[] = $this->item('os-respondeu-'.$os->id.'-'.$h->id, 'retorno', 'O solicitante respondeu',
                $os->numeroFormatado().' — '.Str::limit((string) ($os->titulo ?: $os->descricao), 70).': voltou para "Em execução"',
                route('os.ordens.show', $os->id).'#interacoes', $h->criado_em);
        }

        // Componentes de OS com o prazo vencido (04/12/2026): para os mantenedores da OS e os administradores da unidade.
        foreach ($this->fonte(fn () => $this->componentesAtrasados($u)) as $co) {
            $os = $co->ordemServico;
            $itens[] = $this->item('comp-prazo-'.$co->id.'-'.$co->prazo?->format('Ymd'), 'componente', 'Componente com prazo vencido',
                $os->numeroFormatado().' — '.($co->componente?->rotulo() ?? 'componente').' em '.$co->percentual.'%, prazo '.$co->prazo?->format('d/m/Y')
                .' ('.$co->diasAtraso().' '.($co->diasAtraso() === 1 ? 'dia' : 'dias').' de atraso)',
                route('os.ordens.show', $os->id).'#componentes', null, $co->prioridade === 'alta');
        }

        // Termos de responsabilidade do inventário de TI para assinar (como comodatário ou testemunha).
        foreach ($this->fonte(fn () => $this->termos->pendentesDe($u)) as $termo) {
            $comoTestemunha = (int) $termo->usuario_id !== (int) $u->id;
            $itens[] = $this->item('termo-'.$termo->id.($comoTestemunha ? '-t' : ''), 'termo',
                $comoTestemunha ? 'Termo para assinar como testemunha' : 'Termo de responsabilidade para assinar',
                $termo->numeroFormatado().' — '.Str::limit((string) $termo->item?->descricao, 60),
                route('inventario-ti.termos.show', $termo), $termo->criado_em ?? null);
        }

        // Integra (04/12/2026): postagem nova do público do usuário que ele ainda não viu, e comentários de outras pessoas
        // nas postagens que ele acompanha (autor, comentou ou curtiu), depois da última vez que leu.
        if ($u->pode('integra')) {
            foreach ($this->fonte(fn () => $this->integra->postagensNovas($u)) as $post) {
                $itens[] = $this->item('integra-post-'.$post->ID_POST, 'integra', 'Nova postagem no Integra',
                    ($post->autor?->nome ? $post->autor->nome.': ' : '').($post->portal?->titulo ?: $this->html->texto($post->MENSAGEM, 80) ?: 'postagem com imagem'),
                    route('integra.show', $post->ID_POST), $post->DT_DESTAQUE);
            }
            foreach ($this->fonte(fn () => $this->integra->comentariosNovos($u)) as $c) {
                $quem = $c['ultimo']->usuario?->nome ?? 'Alguém';
                $itens[] = $this->item('integra-com-'.$c['post']->ID_POST.'-'.$c['ultimo']->ID_COMENTARIO, 'integra',
                    $c['quantos'] > 1 ? $c['quantos'].' comentários novos no Integra' : 'Comentário novo no Integra',
                    $quem.': '.Str::limit((string) $c['ultimo']->DN_COMENTARIO, 70),
                    route('integra.show', $c['post']->ID_POST).'#comentarios-'.$c['post']->ID_POST, $c['ultimo']->DT_COMENTARIO);
            }
            // Curtidas de outras pessoas nas postagens do usuário (12/12/2026): somem quando ele abre a postagem.
            foreach ($this->fonte(fn () => $this->integra->curtidasNovas($u)) as $c) {
                $quem = $c['ultima']->usuario?->nome ?? 'Alguém';
                $titulo = $c['post']->portal?->titulo ?: $this->html->texto($c['post']->MENSAGEM, 50) ?: 'sua postagem';
                $itens[] = $this->item('integra-curt-'.$c['post']->ID_POST.'-'.$c['ultima']->ID_CURTIDA, 'integra',
                    $c['quantos'] > 1 ? $c['quantos'].' curtidas novas no Integra' : 'Curtida nova no Integra',
                    ($c['quantos'] > 1 ? $quem.' e mais '.($c['quantos'] - 1).' curtiram' : $quem.' curtiu').': '.Str::limit($titulo, 60),
                    route('integra.show', $c['post']->ID_POST), $c['ultima']->DT_CURTIU);
            }
        }

        // Cardápio (12/12/2026): quem postou o cardápio mais recente vê os pedidos de prato de hoje.
        if ($u->pode('cardapio')) {
            $light = $this->fonte(fn () => array_filter([$this->cardapio->avisoParaQuemPostou($u)]));
            foreach ($light as $a) {
                $resumo = collect($a['resumo'])->map(fn ($q, $nome) => $q.' '.$nome)->join(', ');
                $itens[] = $this->item('light-'.str_replace('-', '', $a['dia']).'-'.$a['total'], 'cardapio',
                    $a['fechado'] ? 'Lista de pratos de hoje fechada' : 'Pedidos de prato para hoje',
                    $a['total'].' '.($a['total'] === 1 ? 'pedido' : 'pedidos').': '.$resumo,
                    route('cardapio.index').'#pedidos-light', null);
            }
        }

        // Biblioteca (14/12/2026): o leitor vê a reserva que ficou disponível para ele e a devolução chegando ou atrasada;
        // a gestão (Gestão de RH) vê cada reserva esperando.
        if ($u->pode('biblioteca')) {
            $biblioteca = app(GestaoBiblioteca::class);
            foreach ($this->fonte(fn () => $biblioteca->avisosDoLeitor($u)) as $a) {
                $itens[] = $this->item($a['id'], 'biblioteca', $a['titulo'], $a['texto'], route('biblioteca.livro', $a['livro']), $a['quando'], $a['urgente']);
            }
            if ($biblioteca->podeGerenciar($u)) {
                foreach ($this->fonte(fn () => $biblioteca->reservasPendentes()) as $r) {
                    $itens[] = $this->item('bib-reserva-gestao-'.$r->id, 'biblioteca', 'Reserva de livro',
                        ($r->usuario?->nome ?? 'Alguém').' quer ler "'.Str::limit((string) $r->livro?->titulo, 60).'"'
                        .($r->livro?->disponivel() ? ' — está disponível: separe para entregar.' : ' — está emprestado (fila).'),
                        route('biblioteca.livro', $r->livro_id), $r->criado_em);
                }
            }
        }

        // Sugestões e melhorias (12/12/2026): quem gerencia vê as NOVAS (até alguém mudar a situação); o autor vê cada
        // resposta ou mudança de situação até abrir a sugestão.
        if ($u->pode('sugestoes')) {
            foreach ($this->fonte(fn () => $this->sugestoes->novasParaGerenciar($u)) as $s) {
                $itens[] = $this->item('sugestao-'.$s->id, 'sugestao', 'Nova '.mb_strtolower(SugestoesMelhorias::TIPOS[$s->tipo] ?? 'sugestão'),
                    $s->numero().' — '.Str::limit((string) $s->titulo, 70).' ('.($s->autor?->nome ?? '—').')',
                    route('sugestoes.show', $s->id), $s->criado_em);
            }
            foreach ($this->fonte(fn () => $this->sugestoes->respostasNaoLidas($u)) as $s) {
                $itens[] = $this->item('sugestao-resp-'.$s->id.'-'.$s->respondido_em?->timestamp, 'sugestao', 'Sua sugestão foi respondida',
                    $s->numero().' — '.Str::limit((string) $s->titulo, 60).': '.(SugestoesMelhorias::SITUACOES[$s->situacao] ?? $s->situacao),
                    route('sugestoes.show', $s->id), $s->respondido_em);
            }
        }

        return $this->semDispensadas($u, $itens);
    }

    /** Tira o item do sino do usuário (motivo `excluida` = "X"; `aberta` = clicou no item). Repetir não duplica. */
    public function dispensar(Usuario $u, string $id, string $motivo = 'excluida'): void
    {
        NotificacaoDispensada::firstOrCreate(['usuario_id' => $u->id, 'notificacao_id' => mb_substr($id, 0, 190)],
            ['motivo' => in_array($motivo, NotificacaoDispensada::MOTIVOS, true) ? $motivo : 'excluida', 'dispensada_em' => now()]);
    }

    /** @param list<array<string, mixed>> $itens @return list<array<string, mixed>> */
    private function semDispensadas(Usuario $u, array $itens): array
    {
        if ($itens === []) {
            return [];
        }
        $ids = array_slice(array_values(array_unique(array_column($itens, 'id'))), 0, 1000);
        $dispensadas = $this->fonte(fn () => NotificacaoDispensada::where('usuario_id', $u->id)
            ->whereIn('notificacao_id', $ids)->pluck('notificacao_id')->all());
        $fora = array_flip(is_array($dispensadas) ? $dispensadas : []);

        return array_values(array_filter($itens, fn ($n) => ! isset($fora[$n['id']])));
    }

    /**
     * Componentes em andamento com o prazo vencido, em OS abertas que o usuário enxerga e das quais ele é mantenedor
     * (principal ou atribuído) ou cuja unidade ele administra.
     */
    private function componentesAtrasados(Usuario $u): iterable
    {
        $mantenedor = AcessoOs::mantenedorDo($u);
        $admin = AcessoOs::unidadesAdmin($u);
        if (! $mantenedor && $admin === []) {
            return [];
        }
        $ordens = AcessoOs::filtrar(OrdemServico::query(), $u)->whereIn('ordens_servico.status', OrdemServico::STATUS_ABERTOS)
            ->where(fn ($q) => $q->when($admin !== [], fn ($w) => $w->orWhereIn('ordens_servico.unidade', $admin))
                ->when($mantenedor, fn ($w) => $w->orWhere('ordens_servico.responsavel_id', $mantenedor->id)
                    ->orWhereHas('mantenedores', fn ($m) => $m->where('os_mantenedores.id', $mantenedor->id))))
            ->select('ordens_servico.id');

        return ComponenteOs::atrasados()->whereIn('ordem_servico_id', $ordens)
            ->with(['componente', 'ordemServico' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('prazo')->limit(30)->get();
    }

    /** OS do usuário (solicitante) em "Aguardando solicitante", com o histórico que pôs nessa situação. @return list<array{0: OrdemServico, 1: ?HistoricoOs}> */
    private function aguardandoResposta(Usuario $u): array
    {
        $ordens = OrdemServico::where('solicitante_id', $u->id)->where('status', 'aguard_solicitante')->orderBy('id')->limit(30)->get();
        if ($ordens->isEmpty()) {
            return [];
        }
        $historicos = HistoricoOs::whereIntegerInRaw('ordem_servico_id', $ordens->pluck('id')->map(fn ($i) => (int) $i)->all())
            ->where('status_novo', 'aguard_solicitante')->orderBy('id')->get()->keyBy(fn ($h) => (int) $h->ordem_servico_id);

        return $ordens->map(fn ($os) => [$os, $historicos[(int) $os->id] ?? null])->all();
    }

    /**
     * OS abertas em que o usuário é mantenedor (principal ou atribuído) e cuja ÚLTIMA linha do histórico é a volta
     * automática pela resposta do solicitante, dos últimos 3 dias. @return list<array{0: OrdemServico, 1: HistoricoOs}>
     */
    private function solicitanteRespondeu(Usuario $u): array
    {
        $mantenedor = AcessoOs::mantenedorDo($u);
        if (! $mantenedor) {
            return [];
        }
        $ordens = OrdemServico::whereIn('status', OrdemServico::STATUS_ABERTOS)
            ->where(fn ($q) => $q->where('responsavel_id', $mantenedor->id)->orWhereHas('mantenedores', fn ($m) => $m->where('os_mantenedores.id', $mantenedor->id)))
            ->whereHas('historico', fn ($h) => $h->where('acao', 'retomada_solicitante')->where('criado_em', '>=', now()->subDays(3)))
            ->limit(30)->get();
        $saida = [];
        foreach ($ordens as $os) {
            $ultimo = $os->historico()->orderByDesc('id')->first();
            if ($ultimo && $ultimo->acao === 'retomada_solicitante') {
                $saida[] = [$os, $ultimo];
            }
        }

        return $saida;
    }

    private function item(string $id, string $tipo, string $titulo, string $texto, string $url, mixed $quando, bool $urgente = false): array
    {
        return ['id' => $id, 'tipo' => $tipo, 'titulo' => $titulo, 'texto' => $texto, 'url' => $url,
            'quando' => $quando instanceof CarbonInterface ? $quando->toIso8601String() : null, 'urgente' => $urgente];
    }

    /** @return iterable<mixed> */
    private function fonte(callable $ler): iterable
    {
        try {
            return $ler();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }
}
