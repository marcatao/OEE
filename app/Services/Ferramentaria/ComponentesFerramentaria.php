<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteEtapa;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Regra ÚNICA dos componentes das SS/OS da Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada):
 * - 1ª aprovação (Gestor de Projetos): componentes do cadastro (unidade Ferramentaria), imagem (1, até 20 MB),
 *   quantidade (SEM prioridade desde 21/12/2026: fica 0 até a 2ª aprovação, que a exige em todos para gerar a OS).
 *   Prioridade 1–50 ÚNICA entre os "em uso" (SS em aprovação ou OS em aberto). Escolher uma prioridade em
 *   uso coloca o novo nela e desce 1 o que estava nela e os SEGUIDOS até a primeira livre (sem repetir número, numa
 *   transação com trava); sem posição livre até 50 = recusa. OS finalizada/cancelada libera a posição (ninguém sobe).
 * - 2ª aprovação (Gestor da Ferramentaria): também edita os componentes (componente, imagem, quantidade, prioridade,
 *   incluir/remover) e marca o ROTEIRO de cada um — etapas ATIVAS na ordem escolhida (padrão = ordem do cadastro,
 *   reordenável arrastando); vira OS e cada componente ganha 1 lote com todas as peças na 1ª etapa do roteiro.
 * - Na OS: os LOTES de peças (estado, dividir, OK) — regra única LotesFerramentaria; prioridade só os Gestores e o
 *   Administrador de Ferramentaria (17/12/2026).
 * Toda mudança vai para o histórico da SS/OS (quem, quando, de → para). O componente da OS (`os_ordem_componentes`)
 * acompanha o % e fica "concluído" com todas as etapas: a regra de concluir a OS (todos em 100%) continua a mesma.
 */
class ComponentesFerramentaria
{
    /** Imagem do componente: até 20 MB. */
    public const IMAGEM_MAX_KB = 20480;

    public const PASTA = 'ferramentaria/componentes';

    public function __construct(private readonly FluxoOrdemServico $fluxo) {}

    /**
     * Prioridades ocupadas agora: número => componente (com a OS/SS). $ignorar = ids que não contam (o próprio item).
     *
     * @return array<int, ComponenteFerramentaria>
     */
    public function ocupadas(array $ignorar = []): array
    {
        return ComponenteFerramentaria::emUso()->where('prioridade', '>', 0)->with(['componente', 'solicitacao', 'ordemServico'])
            ->when($ignorar, fn ($q) => $q->whereNotIn('id', $ignorar))
            ->orderBy('prioridade')->orderBy('id')->get()
            ->keyBy(fn ($c) => (int) $c->prioridade)->all();
    }

    /** Lista 1..50 para a tela: [numero => null (livre) | "OS 000512 · Macho postiço"]. @return array<int, ?string> */
    public function listaPrioridades(array $ignorar = []): array
    {
        $ocupadas = $this->ocupadas($ignorar);
        $lista = [];
        for ($n = 1; $n <= ComponenteFerramentaria::PRIORIDADE_MAX; $n++) {
            $c = $ocupadas[$n] ?? null;
            $lista[$n] = $c ? ($c->ordemServico?->numeroFormatado() ?? $c->solicitacao?->numeroFormatado()).' · '.$c->nome() : null;
        }

        return $lista;
    }

    /**
     * 1ª aprovação: grava os componentes (com as prioridades, empurrando os seguintes) e passa a SS para o Gestor da
     * Ferramentaria. $linhas = [['componente_id', 'quantidade', 'prioridade', 'imagem' => ?UploadedFile], …].
     */
    public function aprovarProjetos(SolicitacaoServico $ss, array $linhas, Usuario $usuario): void
    {
        if (! $ss->ehAprovacaoFerramentaria() || $ss->status !== 'pendente' || $ss->aguardaFerramentaria()) {
            throw ValidationException::withMessages(['status' => 'Esta SS não está aguardando a aprovação de Projetos.']);
        }
        $linhas = $this->conferirLinhas($linhas, exigirPrioridade: false); // prioridade só na 2ª aprovação (21/12/2026)
        $gravados = [];
        try {
            $this->comTrava(function () use ($ss, $linhas, $usuario, &$gravados) {
                $nivel = SolicitacaoServico::withoutGlobalScopes()->whereKey($ss->id)->lockForUpdate()->first(['status', 'aprovacao_nivel']);
                if ($nivel?->status !== 'pendente' || (int) $nivel->aprovacao_nivel === 2) {
                    throw ValidationException::withMessages(['status' => 'Esta SS acabou de ser aprovada por outra pessoa.']);
                }
                $resumo = [];
                foreach ($linhas as $linha) {
                    $item = new ComponenteFerramentaria(['solicitacao_id' => $ss->id, 'componente_id' => $linha['componente']->id,
                        'quantidade' => $linha['quantidade'], 'prioridade' => 0]);
                    if ($linha['imagem']) {
                        [$caminho, $nome, $mime] = $this->gravarImagem($ss, $linha['imagem']);
                        $gravados[] = $caminho;
                        $item->fill(['imagem_caminho' => $caminho, 'imagem_nome' => $nome, 'imagem_mime' => $mime]);
                    }
                    $item->save(); // prioridade 0 = ainda sem prioridade (escolhida na 2ª aprovação)
                    $resumo[] = $linha['componente']->descricao." ({$linha['quantidade']} peça(s))";
                }
                $ss->forceFill(['aprovacao_nivel' => 2, 'aprovado_projetos_por_id' => $usuario->id, 'aprovado_projetos_em' => now()])->save();
                $this->fluxo->registrar(null, $ss, 'aprovada_projetos', 'pendente', 'pendente',
                    '1ª aprovação (Gestor de Projetos): '.implode('; ', $resumo).'. Aguardando a aprovação da Ferramentaria.', $usuario);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($gravados); // não deixa arquivo solto se o banco falhar

            throw $e;
        }
    }

    /**
     * 2ª aprovação (Gestor da Ferramentaria): aplica a edição dos componentes (componente, imagem, quantidade,
     * prioridade, remover e incluir — `$edicao` / `$novos`), confere o roteiro de cada um (`$etapas` = [chave =>
     * [etapa_id, …]] NA ORDEM escolhida na tela; chave = id do componente ou "novo-N"), gera a OS (FluxoOrdemServico),
     * liga cada componente à OS e ao componente da OS e cria o lote inicial (todas as peças na 1ª etapa do roteiro).
     *
     * @param  list<int>  $mantenedorIds
     */
    public function aprovarFerramentaria(SolicitacaoServico $ss, array $etapas, Usuario $usuario, array $mantenedorIds = [], ?string $obs = null,
        array $edicao = [], array $novos = []): OrdemServico
    {
        if (! $ss->aguardaFerramentaria()) {
            throw ValidationException::withMessages(['status' => 'Esta SS não está aguardando a aprovação da Ferramentaria.']);
        }
        $prep = $this->prepararEdicao($ss, $edicao, $novos);
        $ativas = EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get()->keyBy(fn ($e) => (int) $e->id);
        $porChave = [];
        foreach ($prep['chaves'] as $chave => $nome) {
            $escolhidas = collect();
            foreach ((array) ($etapas[$chave] ?? []) as $id) {
                $e = $ativas[(int) $id] ?? null;
                if ($e && ! $escolhidas->contains('id', $e->id)) {
                    $escolhidas->push($e);
                }
            }
            if ($escolhidas->isEmpty()) {
                throw ValidationException::withMessages(["etapas.{$chave}" => "Marque ao menos uma etapa para o componente {$nome}."]);
            }
            $porChave[$chave] = $escolhidas;
        }
        $gravados = [];
        try {
            return $this->comTrava(function () use ($ss, $prep, $porChave, $usuario, $mantenedorIds, $obs, &$gravados) {
                $itens = $this->aplicarEdicao($ss, $prep, $usuario, $gravados);
                $os = $this->fluxo->aprovar($ss, $usuario, $mantenedorIds, $obs);
                $os->forceFill(['ferramenta_molde_id' => $ss->ferramenta_molde_id, 'prazo_entrega' => $ss->prazo_entrega])->save();
                $roteiros = [];
                foreach ($itens as $chave => $item) {
                    $co = ComponenteOs::create(['ordem_servico_id' => $os->id, 'componente_id' => $item->componente_id, 'prioridade' => 'media']);
                    foreach ($porChave[$chave] as $i => $etapa) {
                        ComponenteEtapa::create(['ferr_componente_id' => $item->id, 'etapa_id' => $etapa->id, 'ordem' => $i + 1]);
                    }
                    $item->forceFill(['ordem_servico_id' => $os->id, 'ordem_componente_id' => $co->id, 'etapa_atual_id' => $porChave[$chave]->first()->id,
                        'estado' => 'andamento'])->save();
                    app(LotesFerramentaria::class)->criarInicial($item, $usuario);
                    $roteiros[] = $item->nome()." ({$item->quantidade} pç): ".$porChave[$chave]->pluck('nome')->join(' → ');
                }
                $this->fluxo->registrar($os, null, 'aprovada_ferramentaria', 'aberta', 'aberta',
                    '2ª aprovação (Gestor da Ferramentaria). Roteiros — '.implode('; ', $roteiros).'.', $usuario);

                return $os;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($gravados);

            throw $e;
        }
    }

    /** "Só salvar as alterações" na 2ª aprovação: grava a edição dos componentes sem aprovar. */
    public function salvarNaFerramentaria(SolicitacaoServico $ss, array $edicao, array $novos, Usuario $usuario): void
    {
        if (! $ss->aguardaFerramentaria() || ($edicao === [] && $novos === [])) {
            return;
        }
        $prep = $this->prepararEdicao($ss, $edicao, $novos, exigirPrioridade: false);
        $gravados = [];
        try {
            $this->comTrava(function () use ($ss, $prep, $usuario, &$gravados) {
                $this->aplicarEdicao($ss, $prep, $usuario, $gravados);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($gravados);

            throw $e;
        }
    }

    /** Prioridade nova (mesma regra de empurrar da 1ª aprovação). */
    public function mudarPrioridade(ComponenteFerramentaria $item, int $prioridade, Usuario $usuario): void
    {
        $this->exigirOsAberta($item);
        if ($prioridade < 1 || $prioridade > ComponenteFerramentaria::PRIORIDADE_MAX) {
            throw ValidationException::withMessages(['prioridade' => 'A prioridade vai de 1 a '.ComponenteFerramentaria::PRIORIDADE_MAX.'.']);
        }
        if ((int) $item->prioridade === $prioridade) {
            return;
        }
        $this->comTrava(fn () => $this->colocar($item, $prioridade, $usuario, $item->ordemServico?->numeroFormatado() ?? ''));
    }

    /** O componente da OS acompanha o % dos lotes (100% = concluído, a regra de concluir a OS continua a mesma). */
    public function sincronizarComponenteOs(ComponenteFerramentaria $item): void
    {
        $co = $item->ordem_componente_id ? ComponenteOs::find($item->ordem_componente_id) : null;
        if (! $co || $co->situacao === 'cancelado') {
            return;
        }
        $item->loadMissing(['etapas', 'lotes']);
        $pct = $item->percentual();
        $co->forceFill(['percentual' => $pct, 'situacao' => $pct >= 100 ? 'concluido' : 'andamento', 'concluido_em' => $pct >= 100 ? ($co->concluido_em ?? now()) : null])->save();
    }

    /** Quem mexe nos lotes do componente (estado, dividir, OK): quem executa a OS. */
    public static function podeMexer(Usuario $u, ComponenteFerramentaria $item): bool
    {
        return $item->ordemServico && $item->ordemServico->estaAberta() && AcessoOs::podeExecutar($u, $item->ordemServico);
    }

    /**
     * Prioridade (17/12/2026): só os Gestores (de Projetos ou da Ferramentaria) e o Administrador de Ferramentaria; o
     * mantenedor só vê.
     */
    public static function podeMudarPrioridade(Usuario $u, ComponenteFerramentaria $item): bool
    {
        return $item->ordemServico && $item->ordemServico->estaAberta() && self::gerePrioridades($u);
    }

    public static function gerePrioridades(Usuario $u): bool
    {
        return AcessoOs::ehGestorFerramentaria($u) || $u->temPerfil('admin_ferramentaria');
    }

    /** Componentes da OS com tudo o que as telas mostram. */
    public static function daOs(OrdemServico $os): Collection
    {
        $itens = $os->componentesFerramentaria()->with(['componente', 'etapas.etapa', 'etapaAtual', 'lotes.etapaAtual', 'ordemServico'])->get();
        app(LotesFerramentaria::class)->garantirTodos($itens);

        return $itens->each(fn ($i) => $i->loadMissing('lotes.etapaAtual'));
    }

    /**
     * Coloca o item na prioridade $n: se ocupada, desce 1 o que está nela e os SEGUIDOS até a primeira livre. Chamar
     * dentro de comTrava(). Cada componente que desceu ganha uma linha no histórico da OS/SS dele.
     */
    private function colocar(ComponenteFerramentaria $item, int $n, Usuario $usuario, string $origem): void
    {
        $ocupadas = $this->ocupadas([$item->id]);
        $fim = $n;
        while (isset($ocupadas[$fim])) {
            $fim++;
        }
        if ($fim > ComponenteFerramentaria::PRIORIDADE_MAX) {
            throw ValidationException::withMessages(['prioridade' => "Não há prioridade livre a partir da {$n} (até ".ComponenteFerramentaria::PRIORIDADE_MAX.'): escolha outra.']);
        }
        for ($p = $fim - 1; $p >= $n; $p--) {
            $desce = $ocupadas[$p];
            $desce->forceFill(['prioridade' => $p + 1])->save();
            $this->registrarItem($desce, 'componente_prioridade', "{$desce->nome()}: prioridade {$p} → ".($p + 1)." (desceu pela {$origem}).", $usuario);
        }
        $anterior = (int) $item->prioridade;
        $item->forceFill(['prioridade' => $n])->save();
        if ($anterior > 0) {
            $this->registrarItem($item, 'componente_prioridade', "{$item->nome()}: prioridade {$anterior} → {$n}.", $usuario);
        }
    }

    /** Trava única das prioridades (portal inteiro) + transação: dois aprovadores ao mesmo tempo não repetem número. */
    private function comTrava(callable $fazer): mixed
    {
        return Cache::lock('ferr-prioridades', 30)->block(10, fn () => DB::transaction($fazer));
    }

    private function registrarItem(ComponenteFerramentaria $item, string $acao, string $texto, Usuario $usuario): void
    {
        $os = $item->ordem_servico_id ? OrdemServico::withoutGlobalScopes()->find($item->ordem_servico_id) : null;
        $ss = $os ? null : SolicitacaoServico::withoutGlobalScopes()->find($item->solicitacao_id);
        $status = $os?->status ?? $ss?->status;
        $this->fluxo->registrar($os, $ss, $acao, $status, $status, $texto, $usuario);
    }

    private function exigirOsAberta(ComponenteFerramentaria $item): void
    {
        $item->loadMissing('ordemServico');
        if (! $item->ordemServico) {
            throw ValidationException::withMessages(['componente' => 'O componente ainda não está numa OS (falta a aprovação da Ferramentaria).']);
        }
        AcessoOs::exigirAberta($item->ordemServico);
    }

    /**
     * Confere a edição da 2ª aprovação: cada componente da SS (alterar componente, quantidade, prioridade, imagem ou
     * remover) e os incluídos ($novos, como na 1ª aprovação). Fica ao menos um; prioridade sem repetir entre eles.
     *
     * @return array{editar: array<int, array<string, mixed>>, novos: array<int|string, array<string, mixed>>, chaves: array<string, string>}
     */
    private function prepararEdicao(SolicitacaoServico $ss, array $edicao, array $novos, bool $exigirPrioridade = true): array
    {
        $atuais = $ss->componentesFerramentaria()->with('componente')->get();
        $editar = [];
        $chaves = [];
        $prioridades = [];
        foreach ($atuais as $item) {
            $id = (int) $item->id;
            $l = (array) ($edicao[$id] ?? []);
            if (! empty($l['remover'])) {
                $editar[$id] = ['item' => $item, 'remover' => true];

                continue;
            }
            $nome = $item->nome();
            $compId = (int) ($l['componente_id'] ?? $item->componente_id);
            $componente = $compId === (int) $item->componente_id ? $item->componente : ComponenteManutencao::withoutGlobalScopes()->find($compId);
            if (! $componente || ($compId !== (int) $item->componente_id && (! $componente->ativo || ! in_array($componente->unidade, ['ferramentaria', 'ambos'], true)))) {
                throw ValidationException::withMessages(["itens.{$id}.componente_id" => "{$nome}: escolha um componente ativo da Ferramentaria."]);
            }
            $qtd = (int) ($l['quantidade'] ?? $item->quantidade);
            if ($qtd < 1 || $qtd > 100000) {
                throw ValidationException::withMessages(["itens.{$id}.quantidade" => "{$nome}: informe a quantidade a fabricar."]);
            }
            $p = (int) ($l['prioridade'] ?? $item->prioridade);
            if (! $exigirPrioridade && $p === 0) {
                // "Só salvar" da 2ª aprovação: pode ficar sem prioridade por enquanto (a OS só sai com todas escolhidas).
            } elseif ($p < 1 || $p > ComponenteFerramentaria::PRIORIDADE_MAX) {
                throw ValidationException::withMessages(["itens.{$id}.prioridade" => "{$nome}: escolha a prioridade (1 a ".ComponenteFerramentaria::PRIORIDADE_MAX.').']);
            }
            if ($p > 0 && in_array($p, $prioridades, true)) {
                throw ValidationException::withMessages(["itens.{$id}.prioridade" => "{$nome}: a prioridade {$p} já foi escolhida para outro componente desta SS."]);
            }
            $prioridades[] = $p;
            $editar[$id] = ['item' => $item, 'remover' => false, 'componente' => $componente, 'quantidade' => $qtd, 'prioridade' => $p,
                'imagem' => $this->conferirImagem($l['imagem'] ?? null, "itens.{$id}.imagem", $nome)];
            $chaves[(string) $id] = (string) $componente->descricao;
        }
        $novas = $novos === [] ? [] : $this->conferirLinhas($novos, 'novos', $prioridades, $exigirPrioridade);
        foreach ($novas as $i => $linha) {
            $chaves["novo-{$i}"] = (string) $linha['componente']->descricao;
        }
        if ($chaves === []) {
            throw ValidationException::withMessages(['itens' => 'A SS precisa de ao menos um componente.']);
        }

        return ['editar' => $editar, 'novos' => $novas, 'chaves' => $chaves];
    }

    /**
     * Grava a edição conferida (chamar dentro de comTrava). Cada mudança vai para o histórico da SS.
     *
     * @param  list<string>  $gravados  arquivos gravados (para apagar se o banco falhar)
     * @return array<string, ComponenteFerramentaria> chave (id ou "novo-N") => componente
     */
    private function aplicarEdicao(SolicitacaoServico $ss, array $prep, Usuario $usuario, array &$gravados): array
    {
        $resultado = [];
        $origem = $ss->numeroFormatado();
        foreach ($prep['editar'] as $id => $e) {
            $item = $e['item'];
            if ($e['remover']) {
                $item->forceFill(['excluido_em' => now(), 'excluido_por_id' => $usuario->id])->save();
                $this->registrarItem($item, 'componente_editado', "{$item->nome()}: removido na 2ª aprovação.", $usuario);

                continue;
            }
            $mudou = [];
            if ((int) $e['componente']->id !== (int) $item->componente_id) {
                $mudou[] = "componente {$item->nome()} → {$e['componente']->descricao}";
                $item->componente_id = $e['componente']->id;
                $item->setRelation('componente', $e['componente']);
            }
            if ($e['quantidade'] !== (int) $item->quantidade) {
                $mudou[] = "quantidade {$item->quantidade} → {$e['quantidade']}";
                $item->quantidade = $e['quantidade'];
            }
            if ($e['imagem']) {
                [$caminho, $nome, $mime] = $this->gravarImagem($ss, $e['imagem']);
                $gravados[] = $caminho;
                $item->fill(['imagem_caminho' => $caminho, 'imagem_nome' => $nome, 'imagem_mime' => $mime]);
                $mudou[] = 'imagem trocada';
            }
            $item->save();
            if ($e['prioridade'] > 0 && $e['prioridade'] !== (int) $item->prioridade) {
                $this->colocar($item, $e['prioridade'], $usuario, $origem);
            }
            if ($mudou) {
                $this->registrarItem($item, 'componente_editado', "{$item->nome()}: alterado na 2ª aprovação — ".implode('; ', $mudou).'.', $usuario);
            }
            $resultado[(string) $id] = $item;
        }
        foreach ($prep['novos'] as $i => $linha) {
            $item = new ComponenteFerramentaria(['solicitacao_id' => $ss->id, 'componente_id' => $linha['componente']->id,
                'quantidade' => $linha['quantidade'], 'prioridade' => 0]);
            if ($linha['imagem']) {
                [$caminho, $nome, $mime] = $this->gravarImagem($ss, $linha['imagem']);
                $gravados[] = $caminho;
                $item->fill(['imagem_caminho' => $caminho, 'imagem_nome' => $nome, 'imagem_mime' => $mime]);
            }
            $item->save();
            $item->setRelation('componente', $linha['componente']);
            if ($linha['prioridade'] > 0) {
                $this->colocar($item, $linha['prioridade'], $usuario, $origem);
            }
            $this->registrarItem($item, 'componente_editado', "{$item->nome()}: incluído na 2ª aprovação (".($linha['prioridade'] > 0 ? "prioridade {$linha['prioridade']}, " : '')."{$linha['quantidade']} pç).", $usuario);
            $resultado["novo-{$i}"] = $item;
        }

        return $resultado;
    }

    /**
     * Confere as linhas de componentes (1ª aprovação; "Adicionar componente" da 2ª): componente ativo da Ferramentaria
     * (ou "Todas"), quantidade ≥ 1, prioridade 1–50 sem repetir na mesma SS, imagem só de imagem. As chaves do envio
     * são mantidas (para os erros e o roteiro dos incluídos na 2ª aprovação).
     *
     * @param  list<int>  $prioridades  as já escolhidas na SS (por referência: as novas entram)
     * @return array<int|string, array{componente: ComponenteManutencao, quantidade: int, prioridade: int, imagem: ?UploadedFile}>
     */
    private function conferirLinhas(array $linhas, string $campo = 'componentes', array &$prioridades = [], bool $exigirPrioridade = true): array
    {
        $saida = [];
        $n = 0;
        foreach ($linhas as $i => $l) {
            $n++;
            $componente = ComponenteManutencao::withoutGlobalScopes()->find((int) ($l['componente_id'] ?? 0));
            if (! $componente || ! $componente->ativo || ! in_array($componente->unidade, ['ferramentaria', 'ambos'], true)) {
                throw ValidationException::withMessages(["{$campo}.{$i}.componente_id" => "Componente {$n}: escolha um componente ativo da Ferramentaria."]);
            }
            $qtd = (int) ($l['quantidade'] ?? 0);
            if ($qtd < 1 || $qtd > 100000) {
                throw ValidationException::withMessages(["{$campo}.{$i}.quantidade" => "Componente {$n}: informe a quantidade a fabricar."]);
            }
            $p = (int) ($l['prioridade'] ?? 0);
            if (! $exigirPrioridade && ($p < 1 || $p > ComponenteFerramentaria::PRIORIDADE_MAX)) {
                $p = 0; // sem prioridade (1ª aprovação; "Só salvar" da 2ª)
            } elseif ($p < 1 || $p > ComponenteFerramentaria::PRIORIDADE_MAX) {
                throw ValidationException::withMessages(["{$campo}.{$i}.prioridade" => "Componente {$n}: escolha a prioridade (1 a ".ComponenteFerramentaria::PRIORIDADE_MAX.').']);
            }
            if ($p > 0 && in_array($p, $prioridades, true)) {
                throw ValidationException::withMessages(["{$campo}.{$i}.prioridade" => "Componente {$n}: a prioridade {$p} já foi escolhida para outro componente desta SS."]);
            }
            $prioridades[] = $p;
            $saida[$i] = ['componente' => $componente, 'quantidade' => $qtd, 'prioridade' => $p,
                'imagem' => $this->conferirImagem($l['imagem'] ?? null, "{$campo}.{$i}.imagem", "Componente {$n}")];
        }
        if ($saida === []) {
            throw ValidationException::withMessages([$campo => 'Inclua ao menos um componente.']);
        }

        return $saida;
    }

    /** Imagem do componente (arquivo, "Tirar print" ou colada): só imagem, até 20 MB. */
    private function conferirImagem(mixed $imagem, string $campo, string $nome): ?UploadedFile
    {
        if (! $imagem instanceof UploadedFile) {
            return null;
        }
        if (! $imagem->isValid() || ! str_starts_with((string) $imagem->getMimeType(), 'image/')) {
            throw ValidationException::withMessages([$campo => "{$nome}: a imagem precisa ser uma foto (JPG, PNG…)."]);
        }
        if ($imagem->getSize() > self::IMAGEM_MAX_KB * 1024) {
            throw ValidationException::withMessages([$campo => "{$nome}: a imagem passa de 20 MB."]);
        }

        return $imagem;
    }

    /** Grava a imagem no disco privado (foto recompactada em JPEG quando fica menor). @return array{0: string, 1: string, 2: string} */
    private function gravarImagem(SolicitacaoServico $ss, UploadedFile $arquivo): array
    {
        $nome = mb_substr($arquivo->getClientOriginalName() ?: 'imagem', 0, 150);
        $jpeg = app(AnexosSolicitacao::class)->compactarImagem($arquivo->getRealPath());
        $pasta = self::PASTA.'/'.$ss->id;
        if ($jpeg !== null) {
            $caminho = $pasta.'/'.bin2hex(random_bytes(12)).'.jpg';
            Storage::disk('local')->put($caminho, $jpeg);

            return [$caminho, preg_replace('/\.[^.]+$/', '', $nome).'.jpg', 'image/jpeg'];
        }
        $ext = strtolower($arquivo->getClientOriginalExtension() ?: $arquivo->extension() ?: 'jpg');
        $caminho = $arquivo->storeAs($pasta, bin2hex(random_bytes(12)).'.'.preg_replace('/[^a-z0-9]/', '', $ext), 'local');

        return [$caminho, $nome, (string) $arquivo->getMimeType()];
    }
}
