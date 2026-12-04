<?php

namespace App\Services\Notificacoes;

use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use App\Services\Integra\HtmlPostagem;
use App\Services\Integra\MuralIntegra;
use App\Services\InventarioTi\TermosResponsabilidade;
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
 */
class NotificacoesUsuario
{
    public function __construct(private readonly OrdensServicoAplicativo $os, private readonly TermosResponsabilidade $termos,
        private readonly MuralIntegra $integra, private readonly HtmlPostagem $html) {}

    /** @return list<array{id: string, tipo: string, titulo: string, texto: string, url: string, quando: string|null, urgente: bool}> */
    public function para(Usuario $u): array
    {
        $itens = [];

        // SS esperando quem atende (mantenedor / administrador da área executante): a mesma lista do alerta do app.
        foreach ($this->fonte(fn () => $this->os->pendentesParaAprovar($u)) as $ss) {
            $maquina = $ss->maquina ? trim(rtrim((string) $ss->maquina->codigo).' · '.$ss->maquina->nome) : null;
            $itens[] = $this->item('ss-'.$ss->id, 'ss', $ss->maquina_parada ? 'Nova SS — máquina parada' : 'Nova SS para atender',
                $ss->numeroFormatado().' — '.Str::limit((string) $ss->titulo, 60).($maquina ? ' ('.$maquina.')' : ''),
                route('os.solicitacoes.show', $ss->id), $ss->criado_em ?? null, (bool) $ss->maquina_parada);
        }

        // OS concluídas esperando a avaliação do solicitante.
        foreach ($this->fonte(fn () => AcessoOs::pendentesDeAvaliacao($u)) as $os) {
            $itens[] = $this->item('os-avaliar-'.$os->id, 'avaliacao', 'OS concluída esperando a sua avaliação',
                $os->numeroFormatado().' — '.Str::limit((string) ($os->titulo ?: $os->descricao), 60),
                route('os.ordens.show', $os->id).'#avaliar', $os->concluida_em ?? null);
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
        }

        return $itens;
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
