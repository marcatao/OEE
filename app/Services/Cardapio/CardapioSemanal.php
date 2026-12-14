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
 * - o cardápio da semana é uma imagem; quem publica no Integra (`integra_publicar`/`integra_moderar`) troca. Cada
 *   troca grava uma linha nova (a mais recente é a da tela) e publica no Integra a postagem "Cardápio" (público Todos,
 *   assunto "Cardápio"): o sino avisa todo mundo;
 * - prato light: cada pessoa faz UM pedido por dia, escolhendo uma opção ativa, até `LIGHT_ATE` (08:30,
 *   horário local); até lá pode trocar ou cancelar. A lista do dia fica para quem publica, e quem postou o cardápio
 *   mais recente recebe o aviso no sino (NotificacoesUsuario).
 */
class CardapioSemanal
{
    public const TITULO_POSTAGEM = 'Cardápio';

    public const ASSUNTO = 'Cardápio';

    public const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public const OBSERVACAO_MAX = 200;

    /**
     * Pedidos de prato light de cada dia até este horário (local; 08:30 desde 14/12/2026, pedido do usuário). Fica no
     * código, não no config: o config:cache do servidor guardava o horário antigo.
     */
    public const LIGHT_ATE = '08:30';

    public function __construct(private readonly AcessoIntegra $acesso, private readonly PublicacaoIntegra $publicacao) {}

    public function atual(): ?Cardapio
    {
        return Cardapio::query()->with('postadoPor')->orderByDesc('id')->first();
    }

    /**
     * Quem troca o cardápio, as opções do prato light e vê a lista de pedidos: a permissão `cardapio_gerenciar` (perfil
     * Gestão de RH, grupo ou direto; 14/12/2026) ou quem publica (ou modera) no Integra.
     */
    public function podeGerenciar(?Usuario $u): bool
    {
        return $u !== null && ($u->pode('cardapio_gerenciar') || $this->acesso->podePublicar($u));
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
            .'<p>Pedidos de prato light até as '.e($this->horaLimite()).' de cada dia, no módulo Cardápio.</p>';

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

    // ----------------------------------------------------------------- prato light

    /** Dia LOCAL de hoje (AAAA-MM-DD). */
    public function hoje(): string
    {
        return $this->agoraLocal()->toDateString();
    }

    public function horaLimite(): string
    {
        return self::LIGHT_ATE;
    }

    /** Pedidos de hoje ainda abertos (antes do horário limite, horário local)? */
    public function prazoAberto(): bool
    {
        [$h, $m] = array_map('intval', explode(':', $this->horaLimite().':0'));
        $agora = $this->agoraLocal();

        return $agora->lessThan($agora->copy()->setTime($h, $m));
    }

    /** @return Collection<int, OpcaoLight> */
    public function opcoesAtivas(): Collection
    {
        return OpcaoLight::query()->ativas()->ordenadas()->get();
    }

    public function pedidoDe(Usuario $u, ?string $dia = null): ?PedidoLight
    {
        return PedidoLight::query()->with('opcao')->where('dia', $dia ?? $this->hoje())->where('usuario_id', $u->id)->first();
    }

    /** Faz (ou troca) o pedido de hoje. */
    public function pedir(Usuario $u, int $opcaoId, ?string $observacao = null): PedidoLight
    {
        $this->exigirPrazo();
        $opcao = OpcaoLight::query()->ativas()->whereKey($opcaoId)->first();
        if (! $opcao) {
            throw ValidationException::withMessages(['opcao_id' => 'Escolha uma das opções do prato light.']);
        }
        $observacao = trim((string) $observacao);
        if (mb_strlen($observacao) > self::OBSERVACAO_MAX) {
            throw ValidationException::withMessages(['observacao' => 'A observação passa de '.self::OBSERVACAO_MAX.' caracteres.']);
        }

        return DB::transaction(function () use ($u, $opcao, $observacao) {
            $pedido = PedidoLight::query()->where('dia', $this->hoje())->where('usuario_id', $u->id)->lockForUpdate()->first()
                ?? new PedidoLight(['dia' => $this->hoje(), 'usuario_id' => $u->id]);
            $pedido->fill(['opcao_id' => (int) $opcao->id, 'observacao' => $observacao !== '' ? $observacao : null, 'cancelado_em' => null])->save();

            return $pedido->load('opcao');
        });
    }

    public function cancelar(Usuario $u): void
    {
        $this->exigirPrazo();
        $pedido = PedidoLight::query()->validos()->where('dia', $this->hoje())->where('usuario_id', $u->id)->first();
        if (! $pedido) {
            throw ValidationException::withMessages(['pedido' => 'Você não tem pedido de prato light hoje.']);
        }
        $pedido->fill(['cancelado_em' => now()])->save();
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

    public function criarOpcao(Usuario $u, string $nome): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $nome = Str::limit(trim(preg_replace('/\s+/u', ' ', $nome) ?? ''), 100, '');
        if ($nome === '') {
            throw ValidationException::withMessages(['nome' => 'Informe o nome da opção.']);
        }
        $existente = OpcaoLight::query()->get()->first(fn ($o) => Str::lower($o->nome) === Str::lower($nome));
        if ($existente) {
            if (! $existente->ativo) {
                $existente->fill(['ativo' => true])->save(); // a mesma opção volta a valer
            }

            return $existente;
        }

        return OpcaoLight::create(['nome' => $nome, 'ativo' => true, 'ordem' => (int) OpcaoLight::query()->max('ordem') + 1]);
    }

    public function alternarOpcao(Usuario $u, OpcaoLight $opcao): OpcaoLight
    {
        $this->exigir($this->podeGerenciar($u));
        $opcao->fill(['ativo' => ! $opcao->ativo])->save();

        return $opcao;
    }

    private function agoraLocal(): Carbon
    {
        return now()->setTimezone(config('oee.fuso_exibicao', 'America/Sao_Paulo'));
    }

    private function exigirPrazo(): void
    {
        if (! $this->prazoAberto()) {
            throw ValidationException::withMessages(['opcao_id' => 'Os pedidos de prato light de hoje fecharam às '.$this->horaLimite().'.']);
        }
    }

    private function exigir(bool $pode): void
    {
        abort_unless($pode, 403, 'Só a Gestão de RH ou quem publica no Integra cuida do cardápio. Fale com um administrador.');
    }
}
