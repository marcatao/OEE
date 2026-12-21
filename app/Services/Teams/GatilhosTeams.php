<?php

namespace App\Services\Teams;

use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Reserva;
use App\Models\FaltaProduto;
use App\Models\Manutencao\OrdemServico;
use App\Models\ProdutoProtheus;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\EstadoFaltaTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Biblioteca\GestaoBiblioteca;
use App\Services\Seguranca\MonitorApis;
use App\Support\Formato;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gatilhos de mensagens pelo Teams (Segurança › Parâmetros do Teams, pedido do usuário em 09/12/2026). Cada gatilho do
 * `CATALOGO` olha uma tabela do portal, transforma cada acontecimento num AVISO (`teams_gatilho_avisos`, chave única por
 * gatilho: nunca avisa duas vezes) e manda o texto para os destinos escolhidos na tela (usuários e grupos do Teams), pela
 * regra única `MensageiroTeams`. Roda pelo agendador (`teams:gatilhos`, a cada minuto), NUNCA dentro da sincronização
 * (que já roda perto do limite do IIS): a falta sincronizada vira mensagem em até 1 minuto.
 *
 * Ao LIGAR um gatilho, o que já existia não vira mensagem (marca `ultimo_id`/`ativado_em`). Aviso com erro é tentado de
 * novo (até `TENTATIVAS`), só para os destinos que ainda não receberam.
 *
 * Gatilho novo: acrescente no `CATALOGO` e um método `detectar...` em `detectar()`.
 */
class GatilhosTeams
{
    public const CATALOGO = [
        'falta_produto_nova' => [
            'nome' => 'Falta de produto incluída',
            'descricao' => 'Falta de produtos (ZB5): avisa cada produto que entrou em falta.',
        ],
        'biblioteca_pedido' => [
            'nome' => 'Pedido de livro (biblioteca)',
            'descricao' => 'Biblioteca: avisa cada livro pedido, para a Gestão de RH separar.',
        ],
        'biblioteca_atrasos_semanal' => [
            'nome' => 'Livros atrasados (semanal)',
            'descricao' => 'Biblioteca: toda segunda às 08:00, a lista dos livros com devolução atrasada.',
        ],
        // Monitoramento de APIs (21/12/2026): incidentes das APIs externas e o resumo da semana.
        'api_incidente' => [
            'nome' => 'Incidente em API monitorada',
            'descricao' => 'Monitoramento de APIs: avisa quando uma API cai (ou o certificado vence) e quando volta.',
        ],
        'api_resumo_semanal' => [
            'nome' => 'Resumo semanal das APIs',
            'descricao' => 'Monitoramento de APIs: toda segunda às 07:30, disponibilidade e pontos de atenção.',
        ],
        'falta_produto_atendida' => [
            'nome' => 'Falta de produto atendida ou alterada',
            'descricao' => 'Falta de produtos (ZB5): avisa cada alteração (atendida, cancelada, reaberta, quantidade, pedido…).',
        ],
        // Gatilhos Teams SS (16/12/2026): destino = o SOLICITANTE de cada chamado (GatilhosChamadosTeams).
        'ss_aprovada' => [
            'nome' => 'Gatilho Teams SS – SS aprovada (virou OS)',
            'descricao' => 'Avisa o solicitante que a SS foi aprovada, com a OS, a área e os mantenedores.',
            'destino' => 'solicitante',
        ],
        'ss_recusada' => [
            'nome' => 'Gatilho Teams SS – SS rejeitada ou cancelada',
            'descricao' => 'Avisa o solicitante que a SS foi rejeitada ou cancelada, com o motivo.',
            'destino' => 'solicitante',
        ],
        'ss_aguardando_solicitante' => [
            'nome' => 'Gatilho Teams SS – aguardando o solicitante',
            'descricao' => 'Avisa o solicitante que a manutenção espera o retorno dele na conversa da OS.',
            'destino' => 'solicitante',
        ],
        'ss_os_concluida' => [
            'nome' => 'Gatilho Teams SS – OS concluída (pedir avaliação)',
            'descricao' => 'Avisa o solicitante da conclusão e pede a avaliação: botões no bot (ou links, sem o bot).',
            'destino' => 'solicitante',
        ],
        'ss_os_cancelada' => [
            'nome' => 'Gatilho Teams SS – OS cancelada',
            'descricao' => 'Avisa o solicitante que a OS foi cancelada, com o motivo.',
            'destino' => 'solicitante',
        ],
        'ss_lembrete_avaliacao' => [
            'nome' => 'Gatilho Teams SS – lembrete de avaliação',
            'descricao' => 'Um lembrete, 2 dias depois da conclusão, se a OS ainda não foi avaliada.',
            'destino' => 'solicitante',
        ],
    ];

    /** O destino do gatilho é o solicitante de cada chamado (sem escolher usuários nem grupos na tela)? */
    public static function paraSolicitante(string $chave): bool
    {
        return (self::CATALOGO[$chave]['destino'] ?? null) === 'solicitante';
    }

    public const TENTATIVAS = 3;

    /** Janela máxima para olhar mudanças (dias), mesmo com o gatilho ligado há mais tempo. */
    public const DIAS_JANELA = 7;

    public function __construct(private readonly MensageiroTeams $mensageiro, private readonly GatilhosChamadosTeams $chamados) {}

    /** Os gatilhos do catálogo (cria a linha de cada um na 1ª vez, desligado), com os destinos. @return Collection<int, GatilhoTeams> */
    public function todos(): Collection
    {
        foreach (array_keys(self::CATALOGO) as $chave) {
            GatilhoTeams::firstOrCreate(['chave' => $chave], ['ativo' => false]);
        }

        return GatilhoTeams::with(['destinos.usuario:id,nome,email'])->whereIn('chave', array_keys(self::CATALOGO))
            ->get()->sortBy(fn ($g) => array_search($g->chave, array_keys(self::CATALOGO), true))->values();
    }

    /**
     * Liga/desliga e troca os destinos. `$grupos` = [ref => nome] da lista de grupos do Teams.
     *
     * @param  list<int>  $usuarios
     * @param  array<string, string>  $grupos
     */
    public function salvar(GatilhoTeams $g, bool $ativo, array $usuarios, array $grupos, Usuario $quem): void
    {
        DB::transaction(function () use ($g, $ativo, $usuarios, $grupos, $quem) {
            if ($ativo && ! $g->ativo) {
                // Ligou agora: só o que acontecer daqui para frente vira mensagem.
                $g->ativado_em = now();
                $g->ultimo_id = $this->ultimoIdAtual($g->chave);
            }
            $g->ativo = $ativo;
            $g->atualizado_por_id = $quem->id;
            $g->save();

            $g->destinos()->delete();
            if (self::paraSolicitante($g->chave)) {
                return; // destino = o solicitante de cada chamado
            }
            $validos = MensageiroTeams::usuariosDestino()->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (array_unique(array_map('intval', $usuarios)) as $id) {
                if (in_array($id, $validos, true)) {
                    $g->destinos()->create(['tipo' => 'usuario', 'usuario_id' => $id]);
                }
            }
            foreach ($grupos as $ref => $nome) {
                if (preg_match('/^(canal:[^|]+\|.+|chat:.+)$/', (string) $ref)) {
                    $g->destinos()->create(['tipo' => 'grupo', 'grupo_ref' => Str::limit((string) $ref, 400, ''),
                        'grupo_nome' => Str::limit((string) ($nome ?: 'Grupo do Teams'), 300, '')]);
                }
            }
        });
    }

    /**
     * O que o agendador roda: detecta os acontecimentos dos gatilhos ligados e envia os avisos pendentes.
     *
     * @return array{detectados: int, enviados: int, erros: int}
     */
    public function verificar(): array
    {
        $total = ['detectados' => 0, 'enviados' => 0, 'erros' => 0];
        foreach (GatilhoTeams::where('ativo', true)->whereIn('chave', array_keys(self::CATALOGO))->get() as $g) {
            $total['detectados'] += $this->detectar($g);
            $g->forceFill(['verificado_em' => now()])->save();
        }
        $pendentes = AvisoGatilhoTeams::with(['gatilho.destinos.usuario', 'usuario'])->whereIn('situacao', ['pendente', 'erro'])
            ->where('tentativas', '<', self::TENTATIVAS)->orderBy('id')->limit(100)->get();
        foreach ($pendentes as $aviso) {
            if (! $aviso->gatilho?->ativo) {
                continue; // desligado depois de detectar: fica pendente até ligar de novo
            }
            $this->enviar($aviso) ? $total['enviados']++ : $total['erros']++;
        }

        return $total;
    }

    /** Cria os avisos do gatilho; devolve quantos. */
    public function detectar(GatilhoTeams $g): int
    {
        return match ($g->chave) {
            'falta_produto_nova' => $this->detectarFaltaNova($g),
            'falta_produto_atendida' => $this->detectarFaltaAtendida($g),
            'biblioteca_pedido' => $this->detectarPedidoLivro($g),
            'biblioteca_atrasos_semanal' => $this->detectarAtrasosSemanal($g),
            'api_incidente' => $this->detectarIncidenteApi($g),
            'api_resumo_semanal' => $this->detectarResumoApis($g),
            default => GatilhosChamadosTeams::ehDoSolicitante($g->chave) ? $this->chamados->detectar($g, $this) : 0,
        };
    }

    /** Gatilho 1: faltas que entraram depois do último id visto (ainda em falta: pendente ou parcial). */
    private function detectarFaltaNova(GatilhoTeams $g): int
    {
        $novos = 0;
        $faltas = FaltaProduto::validas()->where('id', '>', (int) $g->ultimo_id)->orderBy('id')->limit(500)->get();
        $descricoes = $this->descricoes($faltas);
        $clientes = $this->clientesDasFaltas($faltas);
        foreach ($faltas as $f) {
            if ($f->emAberto()) {
                $novos += $this->criarAviso($g, 'falta-'.$f->id, (int) $f->id, $this->textoFaltaNova($f, $descricoes[$f->produto()] ?? null, $clientes[$f->id] ?? null));
            }
            $g->ultimo_id = max((int) $g->ultimo_id, (int) $f->id);
        }
        $g->save();

        return $novos;
    }

    /**
     * Gatilho 2 (refeito em 21/12/2026, pedido do usuário: "sempre que houver qualquer alteração na ZB5, alertar o grupo
     * de acordo com a alteração"). Compara cada falta sincronizada com o último estado que o gatilho viu
     * (`teams_faltas_estado`): atendida parcial/total (mesma chave de antes: nunca repete o que já foi avisado),
     * cancelada, reaberta, excluída no Protheus ou alterada (quantidade solicitada, produto, pedido), com o "de → para".
     * Só lê as que ainda não batem com o estado guardado: cada execução avança, nunca fica presa nas mesmas 500
     * (antes eram as 500 mais ANTIGAS da janela, e as novas não eram vistas quando passava disso).
     */
    private function detectarFaltaAtendida(GatilhoTeams $g): int
    {
        if (! EstadoFaltaTeams::query()->exists()) {
            $this->fotografarFaltas(); // 1ª vez: guarda o estado de todas, sem avisar o passado

            return 0;
        }
        $desde = $g->ativado_em && $g->ativado_em->gt(now()->subDays(self::DIAS_JANELA)) ? $g->ativado_em : now()->subDays(self::DIAS_JANELA);
        $faltas = FaltaProduto::query()->from('faltas_produto as f')
            ->leftJoin('teams_faltas_estado as e', 'e.falta_id', '=', 'f.id')
            ->where('f.sincronizado_em', '>=', $desde)
            ->where(fn ($q) => $q->whereNull('e.falta_id')
                ->orWhereColumn('e.zb5_status', '<>', 'f.zb5_status')
                ->orWhereColumn('e.zb5_qtdsol', '<>', 'f.zb5_qtdsol')
                ->orWhereColumn('e.zb5_qtdate', '<>', 'f.zb5_qtdate')
                ->orWhereColumn('e.zb5_produt', '<>', 'f.zb5_produt')
                ->orWhereColumn('e.zb5_pedido', '<>', 'f.zb5_pedido')
                ->orWhereRaw("e.excluida <> CASE WHEN f.d_e_l_e_t_ = '*' THEN 1 ELSE 0 END"))
            ->orderBy('f.id')->limit(500)
            ->select('f.*', 'e.falta_id as e_id', 'e.zb5_status as e_status', 'e.zb5_qtdsol as e_qtdsol',
                'e.zb5_qtdate as e_qtdate', 'e.zb5_produt as e_produt', 'e.zb5_pedido as e_pedido', 'e.excluida as e_excluida')
            ->get();
        $descricoes = $this->descricoes($faltas);
        $clientes = $this->clientesDasFaltas($faltas);
        $novos = 0;
        foreach ($faltas as $f) {
            $evento = $this->eventoDaFalta($f);
            if ($evento) {
                [$chave, $texto] = $evento === 'atendida'
                    ? [$this->chaveAtendida($f), $this->textoFaltaAtendida($f, $descricoes[$f->produto()] ?? null, $clientes[$f->id] ?? null)]
                    : [$evento.'-'.$f->id.'-'.substr(md5(json_encode($this->estadoDa($f))), 0, 12),
                        $this->textoFaltaAlterada($f, $evento, $descricoes[$f->produto()] ?? null, $clientes[$f->id] ?? null)];
                $novos += $this->criarAviso($g, $chave, (int) $f->id, $texto);
            }
            EstadoFaltaTeams::updateOrCreate(['falta_id' => (int) $f->id], $this->estadoDa($f) + ['visto_em' => now()]);
        }

        return $novos;
    }

    /** atendida | cancelada | reaberta | excluida | alterada | null (só guardar o estado: falta nova ou nunca vista). */
    private function eventoDaFalta(FaltaProduto $f): ?string
    {
        $excluida = $f->d_e_l_e_t_ === '*';
        $status = $f->status();
        if ($f->e_id === null) {
            // Nunca vista (entrou depois da 1ª fotografia): a "Falta de produto incluída" avisa a pendente; aqui só a
            // que já chegou atendida.
            return ! $excluida && in_array($status, ['A', 'C'], true) ? 'atendida' : null;
        }
        $antes = strtoupper(trim((string) $f->e_status));
        if ($excluida !== (bool) $f->e_excluida) {
            return $excluida ? 'excluida' : 'alterada';
        }
        if ($excluida) {
            return null;
        }
        if ($status !== $antes || abs((float) $f->zb5_qtdate - (float) $f->e_qtdate) > 0.00001) {
            return match ($status) {
                'A', 'C' => 'atendida',
                'D' => 'cancelada',
                default => in_array($antes, ['A', 'C', 'D'], true) ? 'reaberta' : 'alterada',
            };
        }

        return 'alterada';
    }

    /** @return array<string, mixed> */
    private function estadoDa(FaltaProduto $f): array
    {
        return ['zb5_status' => (string) $f->zb5_status, 'zb5_qtdsol' => (float) $f->zb5_qtdsol, 'zb5_qtdate' => (float) $f->zb5_qtdate,
            'zb5_produt' => (string) $f->zb5_produt, 'zb5_pedido' => (string) $f->zb5_pedido, 'excluida' => $f->d_e_l_e_t_ === '*'];
    }

    /** A mesma chave de antes de 21/12/2026: o que já foi avisado não volta. */
    private function chaveAtendida(FaltaProduto $f): string
    {
        return 'atendida-'.$f->id.'-'.$f->status().'-'.rtrim(rtrim(number_format((float) $f->zb5_qtdate, 4, '.', ''), '0'), '.');
    }

    /** Guarda o estado de TODAS as faltas (1ª execução do gatilho alterado), em blocos (limite de 2.100 parâmetros do SQL Server). */
    private function fotografarFaltas(): void
    {
        FaltaProduto::query()->orderBy('id')->chunkById(200, function ($bloco) {
            EstadoFaltaTeams::insert($bloco->map(fn (FaltaProduto $f) => ['falta_id' => (int) $f->id] + $this->estadoDa($f)
                + ['visto_em' => now()])->all());
        });
    }

    /** O que mudou desde o último aviso, uma linha "de → para" por campo. @return list<string> */
    private function mudancas(FaltaProduto $f): array
    {
        if ($f->e_id === null) {
            return [];
        }
        $rotulo = fn (?string $s) => FaltaProduto::STATUS[strtoupper(trim((string) $s))]['curto'] ?? trim((string) $s);
        $vazio = fn (?string $t) => trim((string) $t) !== '' ? trim((string) $t) : '(vazio)';
        $linhas = [];
        if (strtoupper(trim((string) $f->e_status)) !== $f->status()) {
            $linhas[] = 'Situação: '.$rotulo($f->e_status).' → '.$rotulo($f->zb5_status);
        }
        foreach (['qtdsol' => 'Quantidade solicitada', 'qtdate' => 'Quantidade atendida'] as $campo => $nome) {
            if (abs((float) $f->{'zb5_'.$campo} - (float) $f->{'e_'.$campo}) > 0.00001) {
                $linhas[] = $nome.': '.Formato::quantidade((float) $f->{'e_'.$campo}).' → '.Formato::quantidade((float) $f->{'zb5_'.$campo});
            }
        }
        if (trim((string) $f->e_produt) !== trim((string) $f->zb5_produt)) {
            $linhas[] = 'Produto: '.$vazio($f->e_produt).' → '.$vazio($f->zb5_produt);
        }
        if (trim((string) $f->e_pedido) !== trim((string) $f->zb5_pedido)) {
            $linhas[] = 'Pedido: '.$vazio($f->e_pedido).' → '.$vazio($f->zb5_pedido);
        }

        return $linhas;
    }

    /** Mensagem formal, uma informação por linha (o MensageiroTeams converte **negrito** e as quebras). */
    public function textoFaltaNova(FaltaProduto $f, ?string $descricao, ?string $cliente = null): string
    {
        return $this->mensagem('Aviso de falta de produto', [
            '**Produto:** '.$this->produto($f, $descricao),
            ...$this->identificacao($f, $cliente),
            '**Quantidade solicitada:** '.Formato::quantidade($f->zb5_qtdsol),
            '**Solicitado por:** '.$this->nome($f->zb5_solici),
            '**Data da solicitação:** '.($f->solicitado_em ? $this->quando($f->solicitado_em) : 'não informada'),
        ], $this->linkFaltaProdutos());
    }

    public function textoFaltaAtendida(FaltaProduto $f, ?string $descricao, ?string $cliente = null): string
    {
        $total = $f->status() === 'C';

        return $this->mensagem($total ? 'Falta de produto atendida totalmente' : 'Falta de produto atendida parcialmente', [
            '**Produto:** '.$this->produto($f, $descricao),
            ...$this->identificacao($f, $cliente),
            '**Quantidade atendida:** '.Formato::quantidade($f->zb5_qtdate).' de '.Formato::quantidade($f->zb5_qtdsol)
                .($total ? '' : ' (faltam '.Formato::quantidade(max(0, $f->zb5_qtdsol - $f->zb5_qtdate)).')'),
            '**Atendido por:** '.$this->nome($f->zb5_atendi),
            '**Data do atendimento:** '.($f->atendido_em ? $this->quando($f->atendido_em) : 'não informada'),
        ], $this->linkFaltaProdutos());
    }

    /** Cancelada, reaberta, excluída no Protheus ou alterada: o que mudou (de → para) e a situação atual. */
    public function textoFaltaAlterada(FaltaProduto $f, string $evento, ?string $descricao, ?string $cliente = null): string
    {
        $titulo = match ($evento) {
            'cancelada' => 'Falta de produto cancelada',
            'reaberta' => 'Falta de produto reaberta',
            'excluida' => 'Falta de produto excluída no Protheus',
            default => 'Falta de produto alterada',
        };
        $mudou = $this->mudancas($f);

        return $this->mensagem($titulo, array_values(array_filter([
            '**Produto:** '.$this->produto($f, $descricao),
            ...$this->identificacao($f, $cliente),
            $mudou ? '**Alterações:** '.implode(' · ', $mudou) : null,
            '**Situação atual:** '.(FaltaProduto::STATUS[$f->status()]['rotulo'] ?? $f->status()),
            '**Quantidade atendida:** '.Formato::quantidade($f->zb5_qtdate).' de '.Formato::quantidade($f->zb5_qtdsol),
            '**Solicitado por:** '.$this->nome($f->zb5_solici),
            trim((string) $f->zb5_atendi) !== '' ? '**Atendido por:** '.trim((string) $f->zb5_atendi) : null,
        ])), $this->linkFaltaProdutos());
    }

    /** Número da falta (ZB5_DOC) e pedido com o cliente: avisos do mesmo produto não parecem repetidos. @return list<string> */
    private function identificacao(FaltaProduto $f, ?string $cliente): array
    {
        $doc = trim((string) $f->zb5_doc);
        $pedido = trim((string) $f->zb5_pedido);

        return array_values(array_filter([
            $doc !== '' ? '**Falta nº:** '.$doc : null,
            $pedido !== '' ? '**Pedido:** '.$pedido.($cliente ? ' – '.$cliente : '') : null,
        ]));
    }

    /**
     * Nome do cliente de cada falta (id => nome) pelo C5_CLIENTE + C5_LOJACLI gravado na falta e o cadastro "clientes".
     *
     * @return array<int, string>
     */
    private function clientesDasFaltas($faltas): array
    {
        $codigos = [];
        foreach ($faltas as $f) {
            $cod = trim((string) $f->getAttribute('c5_cliente'));
            if ($cod !== '') {
                $codigos[(int) $f->id] = [$cod, trim((string) $f->getAttribute('c5_lojacli'))];
            }
        }
        if (! $codigos || ! Schema::hasTable('clientes')) {
            return [];
        }
        $nomes = [];
        DB::table('clientes')->whereIn('a1_cod', collect($codigos)->pluck(0)->unique()->values()->all())
            ->orderByRaw("CASE WHEN a1_filial = '' THEN 0 ELSE 1 END")->orderBy('id')
            ->get(['a1_cod', 'a1_loja', 'a1_nome', 'a1_nreduz'])
            ->each(function ($c) use (&$nomes) {
                $nome = trim((string) $c->a1_nome) ?: trim((string) $c->a1_nreduz);
                if ($nome !== '') {
                    $nomes[trim((string) $c->a1_cod).'|'.trim((string) $c->a1_loja)] ??= $nome;
                    $nomes[trim((string) $c->a1_cod).'|*'] ??= $nome;
                }
            });

        return collect($codigos)->map(fn ($c) => $nomes[$c[0].'|'.$c[1]] ?? $nomes[$c[0].'|*'] ?? null)->filter()->all();
    }

    // ---------------------------------------------------------------- Biblioteca (15/12/2026, pedido do usuário)

    /** Dia e hora (local) em que sai o resumo semanal dos livros atrasados: segunda-feira, 08:00. */
    public const ATRASOS_DIA_SEMANA = CarbonInterface::MONDAY;

    public const ATRASOS_HORA = '08:00';

    /** Até onde o gatilho já viu (ao ligar): o maior id da tabela que ele olha. */
    private function ultimoIdAtual(string $chave): int
    {
        if (GatilhosChamadosTeams::ehDoSolicitante($chave)) {
            return GatilhosChamadosTeams::ultimoIdAtual();
        }

        return (int) (match ($chave) {
            'biblioteca_pedido' => Reserva::max('id'),
            'biblioteca_atrasos_semanal', 'api_resumo_semanal' => 0,
            'api_incidente' => DB::table('monitor_apis_alertas')->max('id'),
            default => FaltaProduto::max('id'),
        } ?? 0);
    }

    /** Monitoramento de APIs: um aviso por alerta (incidente aberto ou API restabelecida) depois de ligar. */
    private function detectarIncidenteApi(GatilhoTeams $g): int
    {
        $novos = 0;
        $alertas = DB::table('monitor_apis_alertas')->where('id', '>', (int) $g->ultimo_id)->orderBy('id')->limit(200)->get();
        foreach ($alertas as $a) {
            $link = rescue(fn () => route('admin.monitor-apis.ver', (int) $a->api_id), null, false);
            $novos += $this->criarAviso($g, 'alerta-'.$a->id, (int) $a->id, self::mensagem((string) $a->titulo, explode("\n", (string) $a->texto), $link));
            $g->ultimo_id = max((int) $g->ultimo_id, (int) $a->id);
        }
        $g->save();

        return $novos;
    }

    public const RESUMO_APIS_HORA = '07:30';

    /** Toda segunda a partir das 07:30 (local), uma vez por semana, se houver API monitorada. */
    private function detectarResumoApis(GatilhoTeams $g): int
    {
        $agora = now()->setTimezone((string) config('oee.fuso_exibicao'));
        if ($agora->dayOfWeek !== 1 || $agora->format('H:i') < self::RESUMO_APIS_HORA
            || ! DB::table('monitor_apis')->whereIn('situacao', ['ativa', 'depreciada'])->exists()) {
            return 0;
        }

        return $this->criarAviso($g, 'resumo-apis-'.$agora->format('o-\WW'), 0, $this->textoResumoApis());
    }

    public function textoResumoApis(): string
    {
        $monitor = app(MonitorApis::class);
        $geral = $monitor->resumo(null, 24 * 7);
        $pontos = $monitor->pontosDeAtencao();
        $linhas = [
            '**Disponibilidade (7 dias):** '.($geral['disponibilidade'] !== null ? number_format($geral['disponibilidade'], 2, ',', '.').'%' : 'sem verificações'),
            '**Latência p95:** '.($geral['p95'] !== null ? $geral['p95'].' ms' : '—'),
            '**Incidentes abertos:** '.DB::table('monitor_apis_incidentes')->whereNull('fechado_em')->count(),
            '**Pontos de atenção:** '.count($pontos),
        ];
        foreach (array_slice($pontos, 0, 15) as $p) {
            $linhas[] = '• **'.$p['api'].':** '.$p['texto'];
        }

        return self::mensagem('Resumo semanal das APIs', $linhas, rescue(fn () => route('admin.monitor-apis'), null, false));
    }

    /** Pedidos de livro feitos depois de ligar (um aviso por pedido). */
    private function detectarPedidoLivro(GatilhoTeams $g): int
    {
        $novos = 0;
        $pedidos = Reserva::query()->with(['livro.autor', 'livro.localizacao', 'usuario'])->where('id', '>', (int) $g->ultimo_id)
            ->orderBy('id')->limit(200)->get();
        foreach ($pedidos as $r) {
            if ($r->livro) {
                $novos += $this->criarAviso($g, 'reserva-'.$r->id, (int) $r->id, $this->textoPedidoLivro($r));
            }
            $g->ultimo_id = max((int) $g->ultimo_id, (int) $r->id);
        }
        $g->save();

        return $novos;
    }

    /** Uma vez por semana (segunda, a partir das 08:00 local), se houver livro atrasado. */
    private function detectarAtrasosSemanal(GatilhoTeams $g): int
    {
        $agora = now()->setTimezone((string) config('oee.fuso_exibicao'));
        if ($agora->dayOfWeek !== self::ATRASOS_DIA_SEMANA || $agora->format('H:i') < self::ATRASOS_HORA) {
            return 0;
        }
        $atrasados = app(GestaoBiblioteca::class)->atrasados();
        if ($atrasados->isEmpty()) {
            return 0;
        }

        return $this->criarAviso($g, 'atrasos-'.$agora->format('o-\WW'), 0, $this->textoAtrasos($atrasados));
    }

    /**
     * Botão "Enviar agora" do Balcão (só a Gestão de RH): o resumo dos atrasados já, pelos destinos do gatilho semanal.
     *
     * @return array{enviado: bool, motivo: string}
     */
    public function enviarAtrasosAgora(): array
    {
        $g = $this->todos()->firstWhere('chave', 'biblioteca_atrasos_semanal');
        if (! $g->ativo || $g->destinos->isEmpty()) {
            return ['enviado' => false, 'motivo' => 'O gatilho "Livros atrasados (semanal)" está desligado ou sem destinatários. '
                .'Peça ao Administrador de Tecnologia para ligá-lo em Segurança › Parâmetros do Teams.'];
        }
        $atrasados = app(GestaoBiblioteca::class)->atrasados();
        if ($atrasados->isEmpty()) {
            return ['enviado' => false, 'motivo' => 'Nenhum livro com devolução atrasada: nada foi enviado.'];
        }
        $this->criarAviso($g, 'atrasos-agora-'.now()->format('YmdHis'), 0, $this->textoAtrasos($atrasados));
        $aviso = AvisoGatilhoTeams::with('gatilho.destinos.usuario')->where('gatilho_id', $g->id)->latest('id')->first();
        $ok = $this->enviar($aviso);

        return ['enviado' => $ok, 'motivo' => $ok
            ? 'Resumo de '.$atrasados->count().' '.($atrasados->count() === 1 ? 'livro atrasado enviado' : 'livros atrasados enviado').' pelo Teams.'
            : 'O Teams recusou o envio: '.Str::limit((string) $aviso->fresh()->erro, 200)];
    }

    public function textoPedidoLivro(Reserva $r): string
    {
        $livro = $r->livro;

        return $this->mensagem('Pedido de livro na biblioteca', array_values(array_filter([
            '**Livro:** '.$livro->tituloCompleto().' (nº '.$livro->codigoFormatado().')',
            $livro->autor ? '**Autor:** '.$livro->autor->nome : null,
            '**Onde está:** '.($livro->localizacao?->nome ?? 'localização não informada'),
            '**Pedido por:** '.($r->usuario?->nome ?? 'não informado'),
            '**Data do pedido:** '.$this->quando($r->criado_em ?? now()),
            $r->observacao ? '**Observação:** '.$r->observacao : null,
        ])), rescue(fn () => route('biblioteca.livro', $livro), null, false));
    }

    /** @param  \Illuminate\Support\Collection<int, Emprestimo>  $atrasados */
    public function textoAtrasos($atrasados): string
    {
        $linhas = $atrasados->take(30)->map(fn (Emprestimo $e) => '• **'.Str::limit($e->livro->titulo, 60).'** (nº '.$e->livro->codigoFormatado()
            .') — '.$e->nomeLeitor().' — devia voltar em '.$e->devolucao_prevista->format('d/m/Y').' ('.$e->diasDeAtraso().' '
            .($e->diasDeAtraso() === 1 ? 'dia' : 'dias').' de atraso)')->all();
        if ($atrasados->count() > 30) {
            $linhas[] = '… e mais '.($atrasados->count() - 30);
        }

        return $this->mensagem('Livros com devolução atrasada ('.$atrasados->count().')', $linhas,
            rescue(fn () => route('biblioteca.gestao.painel'), null, false));
    }

    /** @param  list<string>  $linhas */
    public static function mensagem(string $titulo, array $linhas, ?string $link = null): string
    {
        return '**'.$titulo.'**'."\n\n".implode("\n", $linhas)
            .($link ? "\n\n".'**Mais informações:** '.$link : '');
    }

    /** Endereço da tela Produção › Falta de produtos (no servidor, APP_URL = https://www.alumbra.com.br/oee). */
    private function linkFaltaProdutos(): ?string
    {
        return rescue(fn () => route('falta-produtos.index'), null, false);
    }

    private function nome(?string $nome): string
    {
        $nome = trim((string) $nome);

        return $nome !== '' ? $nome : 'não informado';
    }

    /** Envia um aviso a todos os destinos do gatilho que ainda não receberam; true = todos receberam. */
    public function enviar(AvisoGatilhoTeams $aviso): bool
    {
        $g = $aviso->gatilho;
        if ($aviso->usuario_id !== null) {
            return $this->enviarAoUsuario($aviso);
        }
        $ja = array_map('intval', (array) ($aviso->enviados ?? []));
        $erros = [];
        foreach ($g->destinos as $d) {
            if (in_array((int) $d->id, $ja, true)) {
                continue;
            }
            try {
                $msg = $d->tipo === 'usuario'
                    ? ($d->usuario ? $this->mensageiro->paraUsuario($d->usuario, $aviso->texto, null, (int) $g->id) : null)
                    : $this->mensageiro->paraGrupo((string) $d->grupo_ref, (string) $d->grupo_nome, $aviso->texto, null, (int) $g->id);
            } catch (Throwable $e) {
                $msg = null;
                $erros[] = $d->nome().': '.$e->getMessage();
            }
            if ($msg?->status === 'enviada') {
                $ja[] = (int) $d->id;
            } elseif ($msg) {
                $erros[] = $d->nome().': '.$msg->erro;
            }
        }
        $semDestino = $g->destinos->isEmpty();
        $aviso->fill([
            'enviados' => $ja,
            'tentativas' => $aviso->tentativas + 1,
            'situacao' => $erros || $semDestino ? 'erro' : 'enviado',
            'erro' => $semDestino ? 'Gatilho sem destinatários.' : ($erros ? Str::limit(implode(' | ', $erros), 990) : null),
            'enviado_em' => $erros || $semDestino ? $aviso->enviado_em : now(),
        ])->save();

        return ! $erros && ! $semDestino;
    }

    /** Aviso com destino próprio (o solicitante do chamado): uma pessoa só, sem a lista do gatilho. */
    private function enviarAoUsuario(AvisoGatilhoTeams $aviso): bool
    {
        // Conclusão e lembrete da avaliação: com o bot configurado, vai o cartão com os botões (18/12/2026). Se o bot
        // falhar, o erro fica no histórico e a mensagem segue com os links, como antes.
        if ($this->enviarPeloBot($aviso)) {
            return $this->marcarEnvio($aviso, null);
        }
        try {
            $msg = $aviso->usuario ? $this->mensageiro->paraUsuario($aviso->usuario, $aviso->texto, null, (int) $aviso->gatilho_id) : null;
            $erro = $msg ? ($msg->status === 'enviada' ? null : (string) $msg->erro) : 'Destinatário não encontrado.';
        } catch (Throwable $e) {
            $erro = $e->getMessage();
        }

        return $this->marcarEnvio($aviso, $erro);
    }

    private function marcarEnvio(AvisoGatilhoTeams $aviso, ?string $erro): bool
    {
        $aviso->fill([
            'tentativas' => $aviso->tentativas + 1,
            'situacao' => $erro ? 'erro' : 'enviado',
            'erro' => $erro ? Str::limit($erro, 990) : null,
            'enviado_em' => $erro ? $aviso->enviado_em : now(),
        ])->save();

        return $erro === null;
    }

    /** true = o cartão com os botões Ótimo · Bom · Ruim foi entregue pelo bot (`BotTeams`, `AvaliacaoPeloTeams`). */
    private function enviarPeloBot(AvisoGatilhoTeams $aviso): bool
    {
        $chave = $aviso->gatilho?->chave;
        if (! BotTeams::configurado() || ! $aviso->usuario
            || ! BotTeams::servicoDoGatilho((string) $chave) instanceof AvaliacaoPeloTeams) {
            return false;
        }
        $os = OrdemServico::withoutGlobalScopes()->find((int) $aviso->registro_id);
        if (! $os || $os->status !== 'concluida') {
            return false;
        }
        $msg = new MensagemTeams(['destino_tipo' => 'usuario', 'usuario_id' => $aviso->usuario->id, 'destino_nome' => $aviso->usuario->nome,
            'texto' => Str::limit(trim($aviso->texto), MensageiroTeams::TEXTO_MAX, ''), 'remetente_email' => BotTeams::NOME,
            'gatilho_id' => (int) $aviso->gatilho_id]);
        try {
            $id = app(BotTeams::class)->enviarCartao($aviso->usuario, app(AvaliacaoPeloTeams::class)->cartaoDoAviso($os, $aviso->texto),
                MensageiroTeams::resumo($aviso->texto));
            $msg->fill(['status' => 'enviada', 'mensagem_id' => $id])->save();

            return true;
        } catch (Throwable $e) {
            $msg->fill(['status' => 'erro', 'erro' => Str::limit(BotTeams::NOME.': '.$e->getMessage(), 990)])->save();

            return false;
        }
    }

    /**
     * Cria o aviso (chave única por gatilho). `$usuarioId` = destino próprio (o solicitante); `$ignorado` = motivo para
     * não enviar (fica na lista da tela como "Não enviado", sem tentar de novo).
     */
    public function criarAviso(GatilhoTeams $g, string $chave, int $registroId, string $texto, ?int $usuarioId = null, ?string $ignorado = null): int
    {
        if (AvisoGatilhoTeams::where('gatilho_id', $g->id)->where('chave', $chave)->exists()) {
            return 0;
        }
        try {
            AvisoGatilhoTeams::create(['gatilho_id' => $g->id, 'chave' => $chave, 'registro_id' => $registroId,
                'texto' => $texto, 'situacao' => $ignorado ? 'ignorado' : 'pendente', 'tentativas' => 0,
                'usuario_id' => $usuarioId, 'erro' => $ignorado]);
        } catch (QueryException) {
            return 0; // outro processo criou o mesmo aviso ao mesmo tempo (chave única)
        }

        return 1;
    }

    /** @return array<string, string> código do produto => descrição (SB1) */
    private function descricoes($faltas): array
    {
        $codigos = $faltas->map(fn ($f) => $f->produto())->unique()->values();
        if ($codigos->isEmpty()) {
            return [];
        }

        return ProdutoProtheus::whereIn('b1_cod', $codigos->all())->get()
            ->mapWithKeys(fn ($p) => [rtrim((string) $p->b1_cod) => $p->descricao()])->all();
    }

    private function produto(FaltaProduto $f, ?string $descricao): string
    {
        return $f->produto().($descricao ? ' – '.trim($descricao) : '');
    }

    private function quando(CarbonInterface $em): string
    {
        return $em->copy()->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y \à\s H:i');
    }
}
