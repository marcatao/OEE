<?php

namespace App\Services\Cardapio;

use App\Models\Cardapio\Cardapio;
use App\Models\Cardapio\OpcaoLight;
use App\Models\Cardapio\PedidoLight;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\PublicacaoIntegra;
use App\Services\Manutencao\AnexosSolicitacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cardápio (pedido do usuário em 12/12/2026) — regra ÚNICA do módulo:
 * - o cardápio da semana é uma imagem; quem tem o perfil Controle do Cardápio (`cardapio_gerenciar`) troca. Cada
 *   troca grava uma linha nova (a mais recente é a da tela) e publica no Integra a postagem "Cardápio" (público Todos,
 *   assunto "Cardápio"): o sino avisa todo mundo;
 * - opções de prato (antes "prato light"): cada pessoa faz UM pedido por dia, escolhendo uma opção ativa servida
 *   NAQUELE dia da semana (`OpcaoLight::dias`, marcados pelo gestor; 17/12/2026), para hoje ou os próximos dias da
 *   semana atual (segunda a domingo); cada dia fecha às `LIGHT_ATE` (08:30, local) do próprio dia e, até lá, pode
 *   trocar ou cancelar. Pedido já feito continua valendo se o dia for desmarcado depois. A lista do dia fica para o
 *   Controle do Cardápio, e quem postou o cardápio mais recente recebe o aviso no sino (NotificacoesUsuario).
 */
class CardapioSemanal
{
    public const TITULO_POSTAGEM = 'Cardápio';

    public const ASSUNTO = 'Cardápio';

    public const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public const OBSERVACAO_MAX = 200;

    /**
     * Pedidos de prato de cada dia até este horário (do próprio dia) (local; 08:30 desde 14/12/2026, pedido do usuário). Fica no
     * código, não no config: o config:cache do servidor guardava o horário antigo.
     */
    public const LIGHT_ATE = '08:30';

    public function __construct(private readonly AcessoIntegra $acesso, private readonly PublicacaoIntegra $publicacao) {}

    public function atual(): ?Cardapio
    {
        return Cardapio::query()->with('postadoPor')->orderByDesc('id')->first();
    }

    /**
     * Quem troca o cardápio, as opções de prato e vê a lista de pedidos: SÓ quem tem o perfil Controle do Cardápio
     * (`cardapio_gerenciar` exige `rh_cardapio`; 17/12/2026: publicar no Integra ou ser administrador não basta).
     */
    public function podeGerenciar(?Usuario $u): bool
    {
        return $u !== null && $u->pode('cardapio_gerenciar');
    }

    /**
     * Troca a imagem do cardápio e publica a postagem "Cardápio" no Integra.
     */
    public function trocar(Usuario $u, UploadedFile $imagem, Carbon $semana, ?string $observacao = null, ?string $ip = null): Cardapio
    {
        $this->exigir($this->podeGerenciar($u));
        $tipo = (string) $imagem->getMimeType();
        if (! isset(self::TIPOS[$tipo])) {
            throw ValidationException::withMessages(['imagem' => 'Envie uma imagem JPG, PNG, GIF ou WebP.']);
        }
        $maxKb = (int) config('integra.imagem_max_kb', 10240);
        if ($imagem->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages(['imagem' => 'A imagem passa de '.round($maxKb / 1024).' MB.']);
        }
        $inicio = $semana->copy()->startOfWeek(Carbon::MONDAY);
        $fim = $inicio->copy()->addDays(6);
        $observacao = trim((string) $observacao) !== '' ? Str::limit(trim((string) $observacao), 500, '') : null;

        $conteudo = $tipo !== 'image/gif' ? app(AnexosSolicitacao::class)->compactarImagem($imagem->getRealPath()) : null;
        $extensao = $conteudo !== null ? 'jpg' : self::TIPOS[$tipo];
        $conteudo ??= (string) file_get_contents($imagem->getRealPath());
        $caminho = 'cardapio/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extensao;
        Storage::disk($this->disco())->put($caminho, $conteudo);

        $texto = '<p>Cardápio da semana de '.e($inicio->format('d/m').' a '.$fim->format('d/m/Y')).'.</p>'
            .($observacao ? '<p>'.e($observacao).'</p>' : '')
            .'<p>Peça o seu prato para qualquer dia da semana no módulo Cardápio: cada dia fecha às '.e($this->horaLimite()).' do próprio dia.</p>';

        try {
            return DB::transaction(function () use ($u, $imagem, $inicio, $fim, $observacao, $caminho, $conteudo, $extensao, $tipo, $texto, $ip) {
                // Já conferido acima (podeGerenciar): quem gerencia o cardápio publica a postagem do cardápio mesmo sem publicar no Integra.
                $post = $this->publicacao->publicarAutomatica($u, self::TITULO_POSTAGEM, $texto, $imagem, self::ASSUNTO, 'cardapio', $ip,
                    autorizado: true);

                return Cardapio::create([
                    'semana_inicio' => $inicio->toDateString(), 'semana_fim' => $fim->toDateString(), 'arquivo' => $caminho,
                    'tipo' => $extensao === 'jpg' ? 'image/jpeg' : $tipo, 'tamanho' => strlen($conteudo),
                    'nome_original' => Str::limit($imagem->getClientOriginalName(), 200, ''), 'observacao' => $observacao,
                    'id_post' => (int) $post->ID_POST,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk($this->disco())->delete($caminho); // nada gravado: o arquivo não fica solto

            throw $e;
        }
    }

    public function disco(): string
    {
        return (string) config('integra.disco', 'local');
    }

    // ----------------------------------------------------------------- pedidos de prato

    /** Dia LOCAL de hoje (AAAA-MM-DD). */
    public function hoje(): string
    {
        return $this->agoraLocal()->toDateString();
    }

    public function horaLimite(): string
    {
        return self::LIGHT_ATE;
    }

    /**
     * Pedidos do dia ainda abertos? Com opções servidas no dia: alguma delas ainda no prazo (`opcaoAberta`). Sem opção:
     * o padrão, `LIGHT_ATE` do PRÓPRIO dia; dia que já passou = fechado (14/12/2026, pedido do usuário).
     */
    public function prazoAberto(?string $dia = null): bool
    {
        $dia ??= $this->hoje();
        $opcoes = $this->opcoesDoDia($dia);
        if ($opcoes->isNotEmpty()) {
            return $opcoes->contains(fn (OpcaoLight $o) => $this->opcaoAberta($o, $dia));
        }

        return $dia >= $this->hoje() && $this->agoraLocal()->lessThan($this->momentoLocal($dia, 0, $this->horaLimite()));
    }

    /**
     * Até quando a opção pode ser pedida, trocada ou cancelada para o dia (local; 17/12/2026): normal = horário dela
     * (padrão 08:30) do PRÓPRIO dia; premium = horário dela (padrão 11:00) do DIA ANTERIOR (quinta, para a sexta).
     */
    public function prazoDaOpcao(OpcaoLight $opcao, string $dia): Carbon
    {
        return $this->momentoLocal($dia, $opcao->diasAntes(), $opcao->horaLimite());
    }

    /** A opção ainda pode ser pedida para o dia? Dia que já passou nunca; senão, até o prazo dela. */
    public function opcaoAberta(OpcaoLight $opcao, string $dia): bool
    {
        return $dia >= $this->hoje() && $this->agoraLocal()->lessThan($this->prazoDaOpcao($opcao, $dia));
    }

    /** "08:30 de hoje" ou "08:30 de qui 17/12". */
    public function textoMomento(Carbon $momento): string
    {
        return $momento->toDateString() === $this->hoje() ? $momento->format('H:i').' de hoje'
            : $momento->format('H:i').' de '.self::DIAS_CURTOS[$momento->dayOfWeekIso].' '.$momento->format('d/m');
    }

    /** Prazo visto de um dia: "08:30" (hoje), "08:30 do dia" (no próprio dia) ou "11:00 de qui 17/12" (na véspera). */
    public function textoPrazoDoDia(Carbon $prazo, string $dia): string
    {
        if ($prazo->toDateString() !== $dia) {
            return $this->textoMomento($prazo);
        }

        return $prazo->format('H:i').($dia === $this->hoje() ? '' : ' do dia');
    }

    /**
     * Prazo para ALTERAR ou cancelar um pedido, bem explícito (17/12/2026): "até as 08:30 do dia da refeição (sexta,
     * 18/12)", "até as 08:30 de hoje, dia da refeição" ou "até as 11:00 de quinta, 17/12 (dia anterior à refeição)".
     */
    public function textoPrazoAlteracao(Carbon $prazo, string $dia): string
    {
        $data = fn (Carbon $c) => mb_strtolower(self::DIAS_NOMES[$c->dayOfWeekIso]).', '.$c->format('d/m');
        if ($prazo->toDateString() === $dia) {
            return 'até as '.$prazo->format('H:i').($dia === $this->hoje() ? ' de hoje, dia da refeição'
                : ' do dia da refeição ('.$data($prazo).')');
        }

        return 'até as '.$prazo->format('H:i').' de '.($prazo->toDateString() === $this->hoje() ? 'hoje' : $data($prazo))
            .' (dia anterior à refeição)';
    }

    /**
     * Lembrete dos prazos para quem pede (as opções ativas; 17/12/2026): as normais agrupadas pelo horário e cada
     * premium com o dela (títulos "Opção Light" e "Premium", 17/12/2026).
     *
     * @return list<array{titulo: string, texto: string}>
     */
    public function lembretes(): array
    {
        $ativas = $this->opcoesAtivas();
        $linhas = [];
        $normais = $ativas->reject(fn (OpcaoLight $o) => $o->premium)->groupBy(fn (OpcaoLight $o) => $o->horaLimite())->sortKeys();
        foreach ($normais as $hora => $opcoes) {
            $titulo = $normais->count() === 1 ? 'Opção Light' : $opcoes->pluck('nome')->implode(', ');
            $linhas[] = ['titulo' => $titulo, 'texto' => 'até as '.$hora.' do próprio dia.'];
        }
        foreach ($ativas->filter(fn (OpcaoLight $o) => $o->premium) as $o) {
            // Título curto (pedido do usuário em 17/12/2026): "Premium"; o nome só entra se for outro (a regra de sexta continua no texto).
            $titulo = mb_strtolower(trim($o->nome)) === 'premium' ? 'Premium' : 'Premium — '.$o->nome;
            $linhas[] = ['titulo' => $titulo, 'texto' => 'até as '.$o->horaLimite().' de quinta-feira (dia anterior).'];
        }

        return $linhas;
    }

    /**
     * Os 7 dias da semana ATUAL (segunda a domingo, local), cada um com a situação e o pedido do usuário.
     *
     * `opcoes` = as opções ativas servidas naquele dia da semana.
     *
     * @return list<array{dia: string, data: Carbon, hoje: bool, aberto: bool, pedido: ?PedidoLight, opcoes: Collection<int, OpcaoLight>}>
     */
    public function semana(?Usuario $u = null): array
    {
        $dias = $this->diasDaSemana();
        $pedidos = $u ? PedidoLight::query()->validos()->with('opcao')->where('usuario_id', $u->id)
            ->whereIn('dia', $dias)->get()->keyBy('dia') : collect();
        $hoje = $this->hoje();
        $ativas = $this->opcoesAtivas();

        return array_map(function (string $dia) use ($pedidos, $hoje, $ativas) {
            $data = Carbon::createFromFormat('Y-m-d', $dia, config('oee.fuso_exibicao', 'America/Sao_Paulo'))->startOfDay();
            $opcoes = $ativas->filter(fn (OpcaoLight $o) => $o->valeNoDia($data->dayOfWeekIso))->values();
            $abertas = $opcoes->filter(fn (OpcaoLight $o) => $this->opcaoAberta($o, $dia))->values();
            $pedido = $pedidos->get($dia);
            // Pedido feito só muda (troca/cancela) enquanto a opção dele está no prazo.
            $podeAlterar = ! $pedido || ($pedido->opcao && $this->opcaoAberta($pedido->opcao, $dia));
            $ultimoPrazo = $abertas->map(fn (OpcaoLight $o) => $this->prazoDaOpcao($o, $dia))->sort()->last();

            return [
                'dia' => $dia, 'data' => $data, 'hoje' => $dia === $hoje,
                'aberto' => $podeAlterar && $abertas->isNotEmpty(),
                'pode_cancelar' => $pedido !== null && $podeAlterar,
                'ate' => $ultimoPrazo ? $this->textoPrazoDoDia($ultimoPrazo, $dia) : null,
                'pedido' => $pedido,
                'opcoes' => $opcoes,
                'abertas' => $abertas,
                'prazos' => $opcoes->mapWithKeys(fn (OpcaoLight $o) => [$o->id => $this->prazoDaOpcao($o, $dia)])->all(),
            ];
        }, $dias);
    }

    /**
     * Dias que aparecem em "Opções de prato": os que têm alguma opção ativa servida ou um pedido da pessoa (pedido
     * feito antes de o dia ser desmarcado continua valendo e aparece).
     *
     * @param  list<array<string, mixed>>  $semana
     * @return list<array<string, mixed>>
     */
    public function diasVisiveis(array $semana): array
    {
        return array_values(array_filter($semana, fn (array $d) => $d['pedido'] !== null || $d['opcoes']->isNotEmpty()));
    }

    /** @return list<string> segunda a domingo da semana atual (AAAA-MM-DD, local) */
    public function diasDaSemana(): array
    {
        $segunda = $this->agoraLocal()->startOfWeek(Carbon::MONDAY);

        return array_map(fn (int $i) => $segunda->copy()->addDays($i)->toDateString(), range(0, 6));
    }

    /** @return Collection<int, OpcaoLight> */
    public function opcoesAtivas(): Collection
    {
        return OpcaoLight::query()->ativas()->ordenadas()->get();
    }

    /** Opções ativas servidas no dia (AAAA-MM-DD local; padrão hoje). @return Collection<int, OpcaoLight> */
    public function opcoesDoDia(?string $dia = null): Collection
    {
        $iso = $this->diaIso($dia ?? $this->hoje());

        return $this->opcoesAtivas()->filter(fn (OpcaoLight $o) => $o->valeNoDia($iso))->values();
    }

    /** Opções da gestão (ativas e desativadas; as excluídas não aparecem). @return Collection<int, OpcaoLight> */
    public function opcoesParaGerenciar(): Collection
    {
        return OpcaoLight::query()->naoExcluidas()->ordenadas()->get();
    }

    public function pedidoDe(Usuario $u, ?string $dia = null): ?PedidoLight
    {
        return PedidoLight::query()->with('opcao')->where('dia', $dia ?? $this->hoje())->where('usuario_id', $u->id)->first();
    }

    /**
     * Faz (ou troca) o pedido do dia (padrão hoje; qualquer dia da semana atual que ainda não fechou). `$horaRefeicao`
     * = horário da refeição (HH:MM local); o portal EXIGE (`$exigirHora`), o app ainda não envia: sem ele, o pedido fica
     * com o horário que já tinha.
     */
    public function pedir(Usuario $u, int $opcaoId, ?string $observacao = null, ?string $dia = null, ?string $horaRefeicao = null, bool $exigirHora = false): PedidoLight
    {
        $dia = $this->exigirPrazo($dia);
        $opcao = OpcaoLight::query()->ativas()->whereKey($opcaoId)->first();
        if (! $opcao) {
            throw ValidationException::withMessages(['opcao_id' => 'Escolha uma das opções de prato.']);
        }
        $iso = $this->diaIso($dia);
        if (! $opcao->valeNoDia($iso)) {
            throw ValidationException::withMessages(['opcao_id' => '"'.$opcao->nome.'" não é servido '.self::DIAS_ARTIGO[$iso]
                .'. Escolha uma das opções '.$this->rotuloDia($dia).'.']);
        }
        if (! $this->opcaoAberta($opcao, $dia)) {
            throw ValidationException::withMessages(['opcao_id' => $this->mensagemFechada($opcao, $dia)]);
        }
        $atual = PedidoLight::query()->validos()->with('opcao')->where('dia', $dia)->where('usuario_id', $u->id)->first();
        if ($atual?->opcao && (int) $atual->opcao_id !== (int) $opcao->id && ! $this->opcaoAberta($atual->opcao, $dia)) {
            throw ValidationException::withMessages(['opcao_id' => 'O seu pedido de "'.$atual->opcao->nome.'" '.$this->rotuloDia($dia)
                .' não pode mais ser trocado: o prazo terminou às '.$this->textoMomento($this->prazoDaOpcao($atual->opcao, $dia)).'.']);
        }
        $observacao = trim((string) $observacao);
        if (mb_strlen($observacao) > self::OBSERVACAO_MAX) {
            throw ValidationException::withMessages(['observacao' => 'A observação passa de '.self::OBSERVACAO_MAX.' caracteres.']);
        }
        $horaRefeicao = trim((string) $horaRefeicao);
        if ($horaRefeicao === '' && $exigirHora) {
            throw ValidationException::withMessages(['hora_refeicao' => 'Informe o horário da refeição.']);
        }
        if ($horaRefeicao !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $horaRefeicao = substr($horaRefeicao, 0, 5))) {
            throw ValidationException::withMessages(['hora_refeicao' => 'Informe o horário da refeição no formato HH:MM.']);
        }

        return DB::transaction(function () use ($u, $opcao, $observacao, $dia, $horaRefeicao) {
            $pedido = PedidoLight::query()->where('dia', $dia)->where('usuario_id', $u->id)->lockForUpdate()->first()
                ?? new PedidoLight(['dia' => $dia, 'usuario_id' => $u->id]);
            $pedido->fill(['opcao_id' => (int) $opcao->id, 'observacao' => $observacao !== '' ? $observacao : null, 'cancelado_em' => null]);
            if ($horaRefeicao !== '') {
                $pedido->hora_refeicao = $horaRefeicao;
            }
            $pedido->save();

            return $pedido->load('opcao');
        });
    }

    public function cancelar(Usuario $u, ?string $dia = null): void
    {
        $dia = $this->exigirPrazo($dia);
        $pedido = PedidoLight::query()->validos()->with('opcao')->where('dia', $dia)->where('usuario_id', $u->id)->first();
        if (! $pedido) {
            if (! $this->prazoAberto($dia)) {
                throw ValidationException::withMessages(['opcao_id' => $this->mensagemDiaFechado($dia)]);
            }
            throw ValidationException::withMessages(['pedido' => 'Você não tem pedido de prato '.$this->rotuloDia($dia).'.']);
        }
        if ($pedido->opcao && ! $this->opcaoAberta($pedido->opcao, $dia)) {
            throw ValidationException::withMessages(['opcao_id' => $this->mensagemFechada($pedido->opcao, $dia)]);
        }
        $pedido->fill(['cancelado_em' => now()])->save();
    }

    /** "hoje", "amanhã" ou "de seg 15/12". */
    public function rotuloDia(string $dia): string
    {
        $hoje = $this->agoraLocal()->startOfDay();
        $data = Carbon::createFromFormat('Y-m-d', $dia, $hoje->getTimezone())->startOfDay();

        return match (true) {
            $data->equalTo($hoje) => 'hoje',
            $data->equalTo($hoje->copy()->addDay()) => 'amanhã',
            default => 'de '.self::DIAS_CURTOS[$data->dayOfWeekIso].' '.$data->format('d/m'),
        };
    }

    public const DIAS_CURTOS = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    public const DIAS_NOMES = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];

    public const DIAS_ARTIGO = [1 => 'na segunda', 2 => 'na terça', 3 => 'na quarta', 4 => 'na quinta', 5 => 'na sexta',
        6 => 'no sábado', 7 => 'no domingo'];

    /** "Todos os dias", "Segunda a sexta" ou "seg, qua, sex". @param  list<int>  $dias */
    public static function textoDias(array $dias): string
    {
        sort($dias);

        return match ($dias) {
            OpcaoLight::TODOS_OS_DIAS => 'Todos os dias',
            [1, 2, 3, 4, 5] => 'Segunda a sexta',
            default => implode(', ', array_map(fn (int $d) => self::DIAS_CURTOS[$d], $dias)),
        };
    }

    /** Pedidos válidos do dia, por opção e nome. @return Collection<int, PedidoLight> */
    public function pedidosDoDia(string $dia): Collection
    {
        return PedidoLight::query()->validos()->where('dia', $dia)->with(['usuario', 'opcao'])->get()
            ->sortBy(fn (PedidoLight $p) => sprintf('%05d|%s', $p->opcao?->ordem ?? 0, Str::lower($p->opcao?->nome.'|'.$p->usuario?->nome)))
            ->values();
    }

    /** Quantos de cada opção. @return array<string, int> nome => quantidade */
    public function resumo(Collection $pedidos): array
    {
        $resumo = [];
        foreach ($pedidos as $p) {
            $nome = $p->opcao?->nome ?? 'Opção';
            $resumo[$nome] = ($resumo[$nome] ?? 0) + 1;
        }

        return $resumo;
    }

    /**
     * Aviso do sino para quem postou o cardápio mais recente: os pedidos de hoje (id muda a cada pedido novo, então o
     * pop-up aparece de novo). null = nada a avisar.
     *
     * @return array{dia: string, total: int, resumo: array<string, int>, fechado: bool}|null
     */
    public function avisoParaQuemPostou(Usuario $u): ?array
    {
        $atual = Cardapio::query()->orderByDesc('id')->first(['id', 'criado_por_id']);
        if (! $atual || (int) $atual->criado_por_id !== (int) $u->id) {
            return null;
        }
        $pedidos = $this->pedidosDoDia($this->hoje());
        if ($pedidos->isEmpty()) {
            return null;
        }

        return ['dia' => $this->hoje(), 'total' => $pedidos->count(), 'resumo' => $this->resumo($pedidos), 'fechado' => ! $this->prazoAberto()];
    }

    // ----------------------------------------------------------------- opções

    /**
     * Inclui uma opção servida nos dias marcados (null = todos). Nome igual ao de outra opção não excluída (sem
     * diferença de maiúsculas) é recusado; a desativada se reativa pela lista (17/12/2026).
     *
     * @param  list<int>|null  $dias
     */
    public function criarOpcao(Usuario $u, string $nome, ?array $dias = null, bool $premium = false, ?string $hora = null): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $nome = Str::limit(trim(preg_replace('/\s+/u', ' ', $nome) ?? ''), 100, '');
        if ($nome === '') {
            throw ValidationException::withMessages(['nome' => 'Informe o nome da opção.']);
        }
        $hora = $this->conferirHora($hora, $premium);
        // Premium = só sexta (os dias não contam); normal precisa de ao menos um dia.
        $dias = $premium ? [OpcaoLight::DIA_PREMIUM] : ($dias === null ? OpcaoLight::TODOS_OS_DIAS : $this->conferirDias($dias));
        $existente = OpcaoLight::query()->naoExcluidas()->get()->first(fn ($o) => Str::lower($o->nome) === Str::lower($nome));
        if ($existente) {
            throw ValidationException::withMessages(['nome' => 'Já existe a opção "'.$existente->nome.'"'
                .($existente->ativo ? '.' : ' (desativada): use "Reativar" na lista.')]);
        }

        return OpcaoLight::create(['nome' => $nome, 'ativo' => true, 'ordem' => (int) OpcaoLight::query()->max('ordem') + 1,
            'dias_semana' => $premium ? null : OpcaoLight::textoDosDias($dias), 'premium' => $premium, 'hora_limite' => $hora]);
    }

    /**
     * Dias da semana em que a opção aparece para pedir (ao menos um; para pausar, "Desativar"). Os pedidos já feitos
     * continuam valendo.
     *
     * @param  array<mixed>  $dias
     */
    public function definirDias(Usuario $u, OpcaoLight $opcao, array $dias): OpcaoLight
    {
        return $this->atualizarOpcao($u, $opcao, $dias, (bool) $opcao->premium, $opcao->hora_limite);
    }

    /**
     * Dias, premium e horário limite da opção (17/12/2026). Premium = só sexta, pedido até o horário de quinta (os dias
     * marcados ficam guardados para quando deixar de ser premium). Horário vazio ou igual ao padrão = o padrão (08:30
     * normal, 11:00 premium). Os pedidos já feitos continuam valendo.
     *
     * @param  array<mixed>  $dias
     */
    public function atualizarOpcao(Usuario $u, OpcaoLight $opcao, array $dias, bool $premium, ?string $hora): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $this->exigirNaoExcluida($opcao);
        $hora = $this->conferirHora($hora, $premium);
        $dadosDias = $premium ? [] : ['dias_semana' => OpcaoLight::textoDosDias($this->conferirDias($dias))];
        $opcao->fill($dadosDias + ['premium' => $premium, 'hora_limite' => $hora])->save();

        return $opcao;
    }

    /** HH:MM válido ou vazio; igual ao padrão do tipo (08:30 normal, 11:00 premium) é gravado vazio = segue o padrão. */
    private function conferirHora(?string $hora, bool $premium): ?string
    {
        $hora = trim((string) $hora);
        if ($hora === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $hora, $m)) {
            $hora = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            throw ValidationException::withMessages(['hora_limite' => 'Informe o horário no formato HH:MM (ex.: 08:30).']);
        }

        return $hora === ($premium ? OpcaoLight::HORA_PREMIUM : OpcaoLight::HORA_PADRAO) ? null : $hora;
    }

    public function alternarOpcao(Usuario $u, OpcaoLight $opcao): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $this->exigirNaoExcluida($opcao);
        $opcao->fill(['ativo' => ! $opcao->ativo])->save();

        return $opcao;
    }

    /** Exclui a opção: some das telas e não pode mais ser pedida; a linha fica (pedidos antigos apontam para ela). */
    public function excluirOpcao(Usuario $u, OpcaoLight $opcao): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $this->exigirNaoExcluida($opcao);
        $opcao->fill(['ativo' => false, 'excluido_em' => now(), 'excluido_por_id' => (int) $u->id])->save();

        return $opcao;
    }

    /** @param  array<mixed>  $dias  @return list<int> */
    private function conferirDias(array $dias): array
    {
        $validos = array_values(array_unique(array_filter(
            array_map(fn ($d) => is_numeric($d) ? (int) $d : 0, $dias), fn (int $d) => $d >= 1 && $d <= 7,
        )));
        sort($validos);
        if ($validos === []) {
            throw ValidationException::withMessages(['dias' => 'Marque ao menos um dia da semana (para pausar a opção, use "Desativar").']);
        }

        return $validos;
    }

    private function exigirNaoExcluida(OpcaoLight $opcao): void
    {
        abort_if($opcao->excluido_em !== null, 404);
    }

    /** Dia da semana ISO (1 = segunda … 7 = domingo) de um dia AAAA-MM-DD. */
    private function diaIso(string $dia): int
    {
        return Carbon::createFromFormat('Y-m-d', $dia, config('oee.fuso_exibicao', 'America/Sao_Paulo'))->dayOfWeekIso;
    }

    private function agoraLocal(): Carbon
    {
        return now()->setTimezone(config('oee.fuso_exibicao', 'America/Sao_Paulo'));
    }

    /**
     * Confere o dia (semana atual, nunca um dia que já passou) e devolve AAAA-MM-DD. O prazo de cada opção é conferido
     * no pedir/cancelar (`opcaoAberta`): premium fecha na véspera, as normais no próprio dia.
     */
    private function exigirPrazo(?string $dia): string
    {
        $dia = $dia ?? $this->hoje();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) || ! in_array($dia, $this->diasDaSemana(), true)) {
            throw ValidationException::withMessages(['dia' => 'Escolha um dia desta semana.']);
        }
        if ($dia < $this->hoje()) {
            throw ValidationException::withMessages(['opcao_id' => $this->mensagemDiaFechado($dia)]);
        }

        return $dia;
    }

    private function mensagemDiaFechado(string $dia): string
    {
        return $dia === $this->hoje() ? 'Os pedidos de prato de hoje fecharam às '.$this->horaLimite().'.'
            : 'Os pedidos de prato '.$this->rotuloDia($dia).' já fecharam.';
    }

    /** "Os pedidos de prato de hoje fecharam às 08:30." | '"Premium" de sex 18/12 podia ser pedido até as 11:00 de qui 17/12.' */
    private function mensagemFechada(OpcaoLight $opcao, string $dia): string
    {
        if ($dia < $this->hoje()) {
            return $this->mensagemDiaFechado($dia);
        }
        $prazo = $this->prazoDaOpcao($opcao, $dia);
        if (! $opcao->premium && $dia === $this->hoje()) {
            return 'Os pedidos de prato de hoje fecharam às '.$prazo->format('H:i').'.';
        }

        return '"'.$opcao->nome.'" '.$this->rotuloDia($dia).' podia ser pedido, trocado ou cancelado até as '.$this->textoMomento($prazo).'.';
    }

    /** O dia (AAAA-MM-DD local) menos `diasAntes`, no horário HH:MM, no fuso local. */
    private function momentoLocal(string $dia, int $diasAntes, string $hora): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $hora.':0'));

        return Carbon::createFromFormat('Y-m-d', $dia, config('oee.fuso_exibicao', 'America/Sao_Paulo'))
            ->startOfDay()->subDays($diasAntes)->setTime($h, $m);
    }

    private function exigir(bool $pode): void
    {
        abort_unless($pode, 403, 'Só quem tem o perfil Controle do Cardápio (Gestão de RH) cuida do cardápio. Fale com um administrador.');
    }
}
