<?php

namespace App\Services\Biblioteca;

use App\Models\Biblioteca\Autor;
use App\Models\Biblioteca\CadastroApoio;
use App\Models\Biblioteca\Categoria;
use App\Models\Biblioteca\Doador;
use App\Models\Biblioteca\Editora;
use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use App\Models\Biblioteca\Localizacao;
use App\Models\Biblioteca\Reserva;
use App\Models\Usuario;
use App\Services\Integra\PublicacaoIntegra;
use App\Services\Manutencao\AnexosSolicitacao;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Biblioteca — regra ÚNICA de tudo o que grava (pedido do usuário em 14/12/2026):
 * - a consulta do acervo e as reservas ("Quero ler") são de todo usuário ativo (`biblioteca`);
 * - cadastrar e editar livros, emprestar, prorrogar, devolver e os cadastros de apoio só a gestão da biblioteca
 *   (`biblioteca_gerenciar`, que EXIGE o perfil Gestão de RH);
 * - um empréstimo em aberto por livro (o livro é travado na transação); prazos e multa em RegrasBiblioteca;
 * - livro novo cadastrado no portal vira postagem "Livro novo na biblioteca" no Integra (público Todos, assunto
 *   Biblioteca), com a capa quando houver; sem capa, o portal tenta achar na web antes.
 */
class GestaoBiblioteca
{
    public const ASSUNTO_INTEGRA = 'Biblioteca';

    public const TIPOS_CAPA = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /** Cadastros de apoio: chave da tela => [classe, rótulo no singular, rótulo no plural]. */
    public const APOIO = [
        'autores' => [Autor::class, 'Autor', 'Autores'],
        'editoras' => [Editora::class, 'Editora', 'Editoras'],
        'categorias' => [Categoria::class, 'Categoria', 'Categorias'],
        'localizacoes' => [Localizacao::class, 'Localização', 'Localizações'],
        'doadores' => [Doador::class, 'Doador', 'Doadores'],
    ];

    public function __construct(private readonly RegrasBiblioteca $regras, private readonly BuscaAcervo $busca,
        private readonly CapaLivroWeb $web, private readonly PublicacaoIntegra $publicacao) {}

    public function podeGerenciar(?Usuario $u): bool
    {
        return $u !== null && $u->pode('biblioteca_gerenciar');
    }

    public function disco(): string
    {
        return (string) config('biblioteca.disco', 'local');
    }

    public function proximoCodigo(): int
    {
        return (int) Livro::query()->max('codigo') + 1;
    }

    // ------------------------------------------------------------------------------------------------------ livros

    /**
     * Cadastra ou altera um livro. Autor, editora, categoria, localização e doador vêm pelo NOME (o que não existe é
     * cadastrado). Capa: arquivo enviado, endereço escolhido na busca da web ou, no livro novo sem capa, a busca
     * automática.
     *
     * @param  array<string, mixed>  $dados
     */
    public function salvarLivro(Usuario $u, array $dados, ?Livro $livro = null, ?UploadedFile $capa = null, ?string $capaUrl = null,
        bool $publicarIntegra = true, ?string $ip = null): Livro
    {
        $this->exigir($this->podeGerenciar($u));
        $novo = $livro === null;
        $codigo = (int) ($dados['codigo'] ?? 0) ?: ($livro?->codigo ?? $this->proximoCodigo());
        $repetido = Livro::query()->where('codigo', $codigo)->when($livro, fn ($q) => $q->whereKeyNot($livro->id))->first();
        if ($repetido) {
            throw ValidationException::withMessages(['codigo' => 'O número '.$codigo.' já é do livro "'.$repetido->titulo.'". Próximo livre: '.$this->proximoCodigo().'.']);
        }
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        if ($titulo === '') {
            throw ValidationException::withMessages(['titulo' => 'Informe o título do livro.']);
        }

        $livro = DB::transaction(function () use ($dados, $livro, $codigo, $titulo, $novo) {
            $livro ??= new Livro(['origem' => 'portal', 'cadastrado_em' => now()]);
            $livro->fill([
                'codigo' => $codigo,
                'titulo' => Str::limit($titulo, 300, ''),
                'subtitulo' => $this->textoOuNulo($dados['subtitulo'] ?? null, 300),
                'autor_id' => $this->apoio(Autor::class, $dados['autor'] ?? null)?->id,
                'editora_id' => $this->apoio(Editora::class, $dados['editora'] ?? null)?->id,
                'categoria_id' => $this->apoio(Categoria::class, $dados['categoria'] ?? null)?->id,
                'localizacao_id' => $this->apoio(Localizacao::class, $dados['localizacao'] ?? null)?->id,
                'doador_id' => $this->apoio(Doador::class, $dados['doador'] ?? null)?->id,
                'isbn' => $this->textoOuNulo(preg_replace('/[^0-9Xx]/', '', (string) ($dados['isbn'] ?? '')), 20),
                'ano' => ($dados['ano'] ?? null) ? (int) $dados['ano'] : null,
                'paginas' => ($dados['paginas'] ?? null) ? (int) $dados['paginas'] : null,
                'sinopse' => $this->textoOuNulo($dados['sinopse'] ?? null, 8000),
            ]);
            if ($novo) {
                $livro->ativo = true;
            }
            $livro->save();

            return $livro;
        });

        // Capa (fora da transação: download e compactação podem demorar).
        try {
            if ($capa !== null) {
                $this->gravarCapaEnviada($livro, $capa);
            } elseif ($capaUrl) {
                $this->gravarCapa($livro, $this->web->baixar($capaUrl), 'web');
            } elseif ($novo && ! $livro->capa) {
                $this->buscarCapaAutomatica($livro);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
        }

        if ($novo && $publicarIntegra) {
            $this->publicarNoIntegra($u, $livro->fresh(['autor', 'categoria', 'editora']), $ip);
        }
        $this->busca->esquecer();

        return $livro->fresh();
    }

    /** Tira do acervo (indisponível, com motivo) ou volta para o acervo. Emprestado não sai do acervo. */
    public function alterarSituacao(Usuario $u, Livro $livro, bool $ativo, ?string $motivo = null): Livro
    {
        $this->exigir($this->podeGerenciar($u));
        if (! $ativo) {
            if (Emprestimo::query()->abertos()->where('livro_id', $livro->id)->exists()) {
                throw ValidationException::withMessages(['motivo' => 'O livro está emprestado: registre a devolução antes de tirá-lo do acervo.']);
            }
            if (trim((string) $motivo) === '') {
                throw ValidationException::withMessages(['motivo' => 'Informe o motivo (ex.: extraviado, danificado, doado).']);
            }
        }
        $livro->update(['ativo' => $ativo, 'motivo_indisponivel' => $ativo ? null : Str::limit(trim((string) $motivo), 200, '')]);
        $this->busca->esquecer();

        return $livro;
    }

    /** Busca a capa na web e grava se achar uma que pareça mesmo ser o livro (também preenche ISBN/ano/páginas/sinopse vazios). */
    public function buscarCapaAutomatica(Livro $livro): bool
    {
        if (! $this->web->ligada()) {
            return false;
        }
        $livro->forceFill(['capa_buscada_em' => now()])->saveQuietly();
        $c = $this->web->melhor($livro->titulo, $livro->autor?->nome, $livro->isbn);
        if ($c === null) {
            return false;
        }
        try {
            $this->gravarCapa($livro, $this->web->baixar($c['capa_url']), 'web');
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $livro->fill(array_filter([
            'isbn' => $livro->isbn ? null : (preg_replace('/[^0-9Xx]/', '', $c['isbn']) ?: null),
            'ano' => $livro->ano ? null : $c['ano'],
            'paginas' => $livro->paginas ? null : $c['paginas'],
            'sinopse' => $livro->sinopse ? null : ($c['sinopse'] ?: null),
        ]))->save();

        return true;
    }

    public function gravarCapaEnviada(Livro $livro, UploadedFile $arquivo): void
    {
        $tipo = (string) $arquivo->getMimeType();
        if (! isset(self::TIPOS_CAPA[$tipo])) {
            throw ValidationException::withMessages(['capa' => 'Envie a capa em JPG, PNG, GIF ou WebP.']);
        }
        if ($arquivo->getSize() > (int) config('biblioteca.capa_max_kb', 5120) * 1024) {
            throw ValidationException::withMessages(['capa' => 'A imagem da capa passa de '.round(config('biblioteca.capa_max_kb', 5120) / 1024).' MB.']);
        }
        $this->gravarCapa($livro, (string) file_get_contents($arquivo->getRealPath()), 'upload');
    }

    /** Grava a capa (compactada em JPEG, lado maior até 1600 px) no disco privado. */
    public function gravarCapa(Livro $livro, string $bytes, string $origem): void
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info) {
            throw ValidationException::withMessages(['capa' => 'O arquivo da capa não é uma imagem.']);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'capa');
        file_put_contents($tmp, $bytes);
        try {
            $compacta = $info['mime'] !== 'image/gif' ? app(AnexosSolicitacao::class)->compactarImagem($tmp) : null;
        } finally {
            @unlink($tmp);
        }
        $extensao = $compacta !== null ? 'jpg' : (self::TIPOS_CAPA[$info['mime']] ?? 'jpg');
        $caminho = 'biblioteca/capas/'.$livro->id.'-'.Str::random(8).'.'.$extensao;
        Storage::disk($this->disco())->put($caminho, $compacta ?? $bytes);
        $antiga = $livro->capa;
        $livro->forceFill(['capa' => $caminho, 'capa_origem' => $origem])->save();
        if ($antiga && $antiga !== $caminho) {
            Storage::disk($this->disco())->delete($antiga); // só a cópia antiga da capa (arquivo do portal), nenhum registro
        }
    }

    /** Postagem "Livro novo na biblioteca" no Integra (a gestão é do RH, que também publica no Integra). */
    public function publicarNoIntegra(Usuario $u, Livro $livro, ?string $ip = null): void
    {
        $texto = '<p>Chegou à biblioteca: <strong>'.e($livro->tituloCompleto()).'</strong>'
            .($livro->autor ? ', de '.e($livro->autor->nome) : '').'.</p>'
            .($livro->sinopse ? '<p>'.e(Str::limit(trim($livro->sinopse), 600)).'</p>' : '')
            .'<p>'.collect([$livro->categoria?->nome ? 'Categoria: '.e($livro->categoria->nome) : null,
                $livro->editora?->nome ? 'Editora: '.e($livro->editora->nome) : null,
                $livro->ano ? 'Ano: '.$livro->ano : null, 'Livro nº '.e($livro->codigoFormatado())])->filter()->join(' · ').'</p>'
            .'<p>Quer ler? Reserve no módulo Biblioteca: '.e(route('biblioteca.livro', $livro)).'</p>';

        $arquivo = null;
        $tmp = null;
        if ($livro->capa && Storage::disk($this->disco())->exists($livro->capa)) {
            $tmp = tempnam(sys_get_temp_dir(), 'capa');
            file_put_contents($tmp, Storage::disk($this->disco())->get($livro->capa));
            $arquivo = new UploadedFile($tmp, 'capa-'.$livro->codigo.'.'.pathinfo($livro->capa, PATHINFO_EXTENSION), null, null, true);
        }
        try {
            $post = $this->publicacao->publicarAutomatica($u, 'Livro novo na biblioteca: '.Str::limit($livro->titulo, 120, '…'), $texto, $arquivo,
                self::ASSUNTO_INTEGRA, 'biblioteca', $ip, autorizado: true);
            $livro->forceFill(['id_post' => (int) $post->ID_POST])->saveQuietly();
        } catch (Throwable $e) {
            report($e); // o livro fica cadastrado mesmo se o Integra falhar
        } finally {
            if ($tmp) {
                @unlink($tmp);
            }
        }
    }

    // ------------------------------------------------------------------------------------------------- empréstimos

    /** Empresta o livro para o leitor. Devolução prevista pela regra (ou a escolhida, nunca antes de hoje). */
    public function emprestar(Usuario $u, Livro $livro, Usuario $leitor, ?string $observacao = null, ?Carbon $prevista = null): Emprestimo
    {
        $this->exigir($this->podeGerenciar($u));
        if (! $leitor->ativo) {
            throw ValidationException::withMessages(['usuario_id' => 'Escolha um usuário ativo do portal.']);
        }
        $hoje = Emprestimo::hoje();
        if ($prevista !== null && $prevista->copy()->startOfDay()->lt($hoje)) {
            throw ValidationException::withMessages(['devolucao_prevista' => 'A devolução prevista não pode ser antes de hoje.']);
        }

        $emprestimo = DB::transaction(function () use ($u, $livro, $leitor, $observacao, $prevista, $hoje) {
            $livro = Livro::query()->lockForUpdate()->findOrFail($livro->id);
            if (! $livro->ativo) {
                throw ValidationException::withMessages(['livro' => 'O livro está fora do acervo ('.($livro->motivo_indisponivel ?: 'indisponível').').']);
            }
            $aberto = Emprestimo::query()->abertos()->with('usuario')->where('livro_id', $livro->id)->first();
            if ($aberto) {
                throw ValidationException::withMessages(['livro' => 'O livro já está emprestado para '.$aberto->nomeLeitor().'. Registre a devolução antes.']);
            }
            $e = Emprestimo::create([
                'livro_id' => $livro->id, 'usuario_id' => $leitor->id, 'saida_em' => now(),
                'devolucao_prevista' => ($prevista ? Carbon::parse($prevista->format('Y-m-d')) : $this->regras->devolucaoPrevista($hoje))->format('Y-m-d'),
                'observacao' => $this->textoOuNulo($observacao, 500), 'emprestado_por_id' => $u->id, 'bibliotecaria' => Str::limit((string) $u->nome, 120, ''),
            ]);
            // A reserva de quem pegou o livro está atendida.
            Reserva::query()->aguardando()->where('livro_id', $livro->id)->where('usuario_id', $leitor->id)
                ->update(['situacao' => Reserva::ATENDIDA, 'atendida_em' => now(), 'emprestimo_id' => $e->id]);

            return $e;
        });

        return $emprestimo;
    }

    public function prorrogar(Usuario $u, Emprestimo $e): Emprestimo
    {
        $this->exigir($this->podeGerenciar($u));
        if (($motivo = $this->impedimentoProrrogar($e)) !== null) {
            throw ValidationException::withMessages(['prorrogar' => $motivo]);
        }
        $e->update(['devolucao_prevista' => $this->regras->devolucaoProrrogada($e->devolucao_prevista)->format('Y-m-d'), 'prorrogacoes' => $e->prorrogacoes + 1]);

        return $e;
    }

    /** Por que não dá para prorrogar (null = pode). */
    public function impedimentoProrrogar(Emprestimo $e): ?string
    {
        if (! $e->aberto()) {
            return 'Este empréstimo já foi devolvido.';
        }
        if ($e->prorrogacoes >= RegrasBiblioteca::MAX_PRORROGACOES) {
            return 'Este empréstimo já foi prorrogado ('.RegrasBiblioteca::MAX_PRORROGACOES.' vez no máximo).';
        }
        if ($e->atrasado()) {
            return 'O empréstimo está atrasado: registre a devolução (e um novo empréstimo, se for o caso).';
        }
        $fila = Reserva::query()->aguardando()->where('livro_id', $e->livro_id)->where('usuario_id', '<>', (int) $e->usuario_id)->count();
        if ($fila > 0) {
            return $fila === 1 ? 'Há uma pessoa esperando este livro.' : "Há {$fila} pessoas esperando este livro.";
        }

        return null;
    }

    /** Prévia da devolução hoje: dias de atraso e multa (com os dias abonados). @return array{dias_atraso: int, cobrados: int, multa: float} */
    public function previaDevolucao(Emprestimo $e, int $abonados = 0): array
    {
        $dias = $e->diasDeAtraso(Emprestimo::hoje());
        $cobrados = max(0, $dias - max(0, $abonados));

        return ['dias_atraso' => $dias, 'cobrados' => $cobrados, 'multa' => $this->regras->multa($cobrados)];
    }

    public function devolver(Usuario $u, Emprestimo $e, int $abonados = 0, ?string $observacao = null): Emprestimo
    {
        $this->exigir($this->podeGerenciar($u));

        return DB::transaction(function () use ($u, $e, $abonados, $observacao) {
            $e = Emprestimo::query()->lockForUpdate()->findOrFail($e->id);
            if (! $e->aberto()) {
                throw ValidationException::withMessages(['devolver' => 'Este empréstimo já foi devolvido.']);
            }
            $previa = $this->previaDevolucao($e, $abonados);
            $e->update([
                'devolvido_em' => now(), 'dias_atraso' => $previa['dias_atraso'], 'dias_abonados' => min(max(0, $abonados), $previa['dias_atraso']),
                'multa' => $previa['multa'], 'observacao_devolucao' => $this->textoOuNulo($observacao, 500), 'devolvido_por_id' => $u->id,
            ]);

            return $e;
        });
    }

    // ---------------------------------------------------------------------------------------------------- reservas

    /**
     * "Quero ler": pede o livro à Gestão de RH (uma reserva aguardando por pessoa e livro). Só livro DISPONÍVEL (pedido do
     * usuário em 15/12/2026: emprestado não se pede; espera voltar).
     */
    public function reservar(Usuario $leitor, Livro $livro, ?string $observacao = null): Reserva
    {
        if (! $livro->ativo) {
            throw ValidationException::withMessages(['reserva' => 'Este livro não está disponível no acervo.']);
        }
        $aberto = Emprestimo::query()->abertos()->where('livro_id', $livro->id)->first();
        if ($aberto && (int) $aberto->usuario_id === (int) $leitor->id) {
            throw ValidationException::withMessages(['reserva' => 'Este livro já está com você.']);
        }
        if ($aberto) {
            throw ValidationException::withMessages(['reserva' => 'Este livro está emprestado (volta prevista em '
                .$aberto->devolucao_prevista->format('d/m/Y').'). Você pode pedi-lo quando ele voltar.']);
        }
        $existente = Reserva::query()->aguardando()->where('livro_id', $livro->id)->where('usuario_id', $leitor->id)->first();
        if ($existente) {
            return $existente;
        }

        // O aviso à Gestão de RH sai pelo gatilho do Teams "Pedido de livro" (GatilhosTeams, agendador a cada minuto).
        return Reserva::create(['livro_id' => $livro->id, 'usuario_id' => $leitor->id, 'observacao' => $this->textoOuNulo($observacao, 300)]);
    }

    /** Empréstimos atrasados, o mais antigo primeiro (resumo semanal do Teams e Balcão). @return Collection<int, Emprestimo> */
    public function atrasados(): Collection
    {
        return Emprestimo::query()->abertos()->with(['livro', 'usuario'])
            ->where('devolucao_prevista', '<', Emprestimo::hoje()->format('Y-m-d'))
            ->orderBy('devolucao_prevista')->get();
    }

    /** Cancela a reserva: o próprio leitor ou a gestão. */
    public function cancelarReserva(Usuario $u, Reserva $r): void
    {
        $this->exigir((int) $r->usuario_id === (int) $u->id || $this->podeGerenciar($u));
        if ($r->situacao !== Reserva::AGUARDANDO) {
            return;
        }
        $r->update(['situacao' => Reserva::CANCELADA, 'cancelada_em' => now(), 'cancelada_por_id' => $u->id]);
    }

    /** Posição do leitor na fila do livro (1 = o próximo), ou null. */
    public function posicaoNaFila(Livro $livro, Usuario $leitor): ?int
    {
        $fila = Reserva::query()->aguardando()->where('livro_id', $livro->id)->orderBy('criado_em')->orderBy('id')->pluck('usuario_id')
            ->map(fn ($id) => (int) $id)->values();
        $i = $fila->search((int) $leitor->id);

        return $i === false ? null : $i + 1;
    }

    /** Reservas esperando a gestão (sino e painel). @return Collection<int, Reserva> */
    public function reservasPendentes(): Collection
    {
        return Reserva::query()->aguardando()->with(['livro.emprestimoAberto', 'usuario'])->orderBy('criado_em')->orderBy('id')->get();
    }

    /**
     * Avisos do leitor no sino: livro reservado que ficou disponível (ele é o 1º da fila), devolução chegando ou atrasada.
     *
     * @return list<array{id: string, titulo: string, texto: string, livro: Livro, quando: mixed, urgente: bool}>
     */
    public function avisosDoLeitor(Usuario $u): array
    {
        $avisos = [];
        foreach (Emprestimo::query()->abertos()->with('livro')->where('usuario_id', $u->id)->get() as $e) {
            $faltam = $e->diasParaDevolver();
            if ($faltam < 0) {
                $avisos[] = ['id' => 'bib-atraso-'.$e->id.'-'.Emprestimo::hoje()->format('Ymd'), 'titulo' => 'Livro atrasado',
                    'texto' => '"'.Str::limit($e->livro->titulo, 60).'" devia ter voltado em '.$e->devolucao_prevista->format('d/m').'. Devolva ao RH.',
                    'livro' => $e->livro, 'quando' => null, 'urgente' => true];
            } elseif ($faltam <= RegrasBiblioteca::DIAS_AVISO_DEVOLUCAO) {
                $avisos[] = ['id' => 'bib-devolver-'.$e->id.'-'.$e->devolucao_prevista->format('Ymd'), 'titulo' => 'Devolução do livro chegando',
                    'texto' => '"'.Str::limit($e->livro->titulo, 60).'": devolva '.($faltam === 0 ? 'hoje' : ($faltam === 1 ? 'amanhã' : 'até '.$e->devolucao_prevista->format('d/m'))).'.',
                    'livro' => $e->livro, 'quando' => null, 'urgente' => false];
            }
        }
        $reservas = Reserva::query()->aguardando()->with('livro.emprestimoAberto')->where('usuario_id', $u->id)->get();
        foreach ($reservas as $r) {
            if ($r->livro && $r->livro->disponivel() && $this->posicaoNaFila($r->livro, $u) === 1) {
                $avisos[] = ['id' => 'bib-reserva-'.$r->id, 'titulo' => 'O livro que você reservou está disponível',
                    'texto' => '"'.Str::limit($r->livro->titulo, 60).'": retire com a Gestão de RH.', 'livro' => $r->livro, 'quando' => $r->criado_em, 'urgente' => false];
            }
        }

        return $avisos;
    }

    // ------------------------------------------------------------------------------------------- cadastros de apoio

    /** Acha pelo nome (sem diferença de maiúsculas/acentos de espaço) ou cadastra. Vazio = null. */
    public function apoio(string $classe, mixed $nome): ?CadastroApoio
    {
        $nome = trim((string) preg_replace('/\s+/', ' ', (string) $nome));
        if ($nome === '') {
            return null;
        }
        $nome = Str::limit($nome, 200, '');
        /** @var class-string<CadastroApoio> $classe */
        $existente = $classe::query()->whereRaw('LOWER(nome) = ?', [Str::lower($nome)])->orderByDesc('ativo')->orderBy('id')->first();
        if ($existente) {
            if (! $existente->ativo) {
                $existente->update(['ativo' => true]);
            }

            return $existente;
        }

        return $classe::create(['nome' => $nome]);
    }

    public function salvarApoio(Usuario $u, string $tipo, ?CadastroApoio $item, string $nome, bool $ativo = true): CadastroApoio
    {
        $this->exigir($this->podeGerenciar($u));
        [$classe] = self::APOIO[$tipo] ?? throw ValidationException::withMessages(['tipo' => 'Cadastro desconhecido.']);
        $nome = trim((string) preg_replace('/\s+/', ' ', $nome));
        if ($nome === '') {
            throw ValidationException::withMessages(['nome' => 'Informe o nome.']);
        }
        $repetido = $classe::query()->whereRaw('LOWER(nome) = ?', [Str::lower($nome)])->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists();
        if ($repetido) {
            throw ValidationException::withMessages(['nome' => 'Já existe "'.$nome.'" neste cadastro.']);
        }
        $item ??= new $classe;
        $item->fill(['nome' => Str::limit($nome, 200, ''), 'ativo' => $ativo])->save();
        $this->busca->esquecer();

        return $item;
    }

    /** Leitores que podem pegar livro: usuários ativos. @return Collection<int, Usuario> */
    public function leitores(): Collection
    {
        return Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'email']);
    }

    // ----------------------------------------------------------------------------------------------------- apoio

    private function textoOuNulo(mixed $valor, int $max): ?string
    {
        $t = trim((string) $valor);

        return $t === '' ? null : Str::limit($t, $max, '');
    }

    private function exigir(bool $pode): void
    {
        if (! $pode) {
            throw new AuthorizationException('Só quem tem o perfil Controle da Biblioteca (Gestão de RH) faz esta operação.');
        }
    }
}
