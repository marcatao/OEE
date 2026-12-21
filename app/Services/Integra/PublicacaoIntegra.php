<?php

namespace App\Services\Integra;

use App\Models\Integra\EventoIntegra;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Integra\Tag;
use App\Models\Integra\TagDesativada;
use App\Models\Usuario;
use App\Services\Manutencao\AnexosSolicitacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Publicação no Integra (fase 4): regra ÚNICA de criar, salvar (rascunho automático), publicar ou agendar, voltar para
 * rascunho, excluir (STATUS 9, nada apagado), fixar, imagens e tags. Quem pode = AcessoIntegra; cada operação fica em
 * `integra_eventos`. O texto é gravado já LIMPO (HtmlPostagem, sem trocar as imagens da Intranet).
 */
class PublicacaoIntegra
{
    public const TITULO_MAX = 150;

    public const TAG_MAX = 100;

    /** Tamanho máximo do HTML de uma postagem (as imagens vão como arquivo, não dentro do texto). */
    public const TEXTO_MAX = 200000;

    public const TIPOS_IMAGEM = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /** Postagem sendo publicada por outro módulo que já conferiu a permissão (publicarAutomatica com `autorizado`). */
    private ?int $postagemAutorizada = null;

    public function __construct(private readonly AcessoIntegra $acesso, private readonly HtmlPostagem $html) {}

    /** Nova postagem: reaproveita o rascunho VAZIO do autor (como a Intranet) para não acumular rascunhos em branco. */
    public function novoRascunho(Usuario $u, ?string $ip = null): Postagem
    {
        $this->exigir($this->acesso->podePublicar($u));
        $vazio = Postagem::query()->where('AUTOR', $u->id)->where('STATUS', Postagem::RASCUNHO)
            ->where(fn ($q) => $q->whereNull('MENSAGEM')->orWhere('MENSAGEM', ''))
            ->whereNotIn('ID_POST', PostagemPortal::query()->select('id_post')->whereNotNull('titulo')->where('titulo', '<>', ''))
            ->orderByDesc('ID_POST')->first();
        if ($vazio) {
            return $vazio;
        }

        return DB::transaction(function () use ($u, $ip) {
            $p = Postagem::create(['AUTOR' => $u->id, 'STATUS' => Postagem::RASCUNHO, 'MENSAGEM' => '', 'DT_POST' => now(), 'DT_DESTAQUE' => now()]);
            PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal', 'avisar_email' => false]);
            PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]); // padrão: Todos
            $this->evento($u, $p, 'criar', [], $ip);

            return $p;
        });
    }

    /**
     * Postagem publicada por outro módulo (Cardápio, 12/12/2026): cria uma postagem NOVA (nunca reaproveita o rascunho
     * vazio, que pode estar aberto no editor), com a imagem, o assunto (criado se não existir) e o público Todos, e
     * publica na hora — o sino avisa todo mundo como qualquer postagem nova. `autorizado` = o módulo já conferiu a
     * permissão dele (ex.: Gestão de RH no Cardápio): vale só para ESTA postagem, que depois segue as regras do Integra.
     * Sem imagem (Biblioteca: livro novo sem capa, 14/12/2026) = só o texto.
     */
    public function publicarAutomatica(Usuario $u, string $titulo, string $textoHtml, ?UploadedFile $imagem, string $assunto,
        string $modulo, ?string $ip = null, bool $autorizado = false): Postagem
    {
        $this->exigir($autorizado || $this->acesso->podePublicar($u));
        $tag = $this->tagDoAssunto($u, $assunto, $ip);

        return DB::transaction(function () use ($u, $titulo, $textoHtml, $imagem, $tag, $modulo, $ip, $autorizado) {
            $p = Postagem::create(['AUTOR' => $u->id, 'STATUS' => Postagem::RASCUNHO, 'MENSAGEM' => '', 'DT_POST' => now(), 'DT_DESTAQUE' => now()]);
            PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal', 'avisar_email' => false]);
            PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]);
            $this->evento($u, $p, 'criar', ['modulo' => $modulo], $ip);
            $this->postagemAutorizada = $autorizado ? (int) $p->ID_POST : null;
            try {
                $html = $textoHtml;
                if ($imagem !== null) {
                    $img = $this->enviarImagem($u, $p, $imagem);
                    $html .= '<p><img src="'.e(route('integra.imagem', $img->id)).'" alt="'.e($titulo).'"></p>';
                }
                $this->salvar($u, $p, ['titulo' => $titulo, 'mensagem' => $html, 'tag' => (int) $tag->ID_TAG, 'todos' => true], $ip);

                return $this->publicar($u, $p->fresh(), null, $ip);
            } finally {
                $this->postagemAutorizada = null;
            }
        });
    }

    /**
     * Grava título, texto, tag e público (rascunho automático e "Salvar alterações" da publicada).
     *
     * @param  array{titulo?: ?string, mensagem?: ?string, tag?: ?int, todos?: bool, grupos?: list<int>}  $dados
     */
    public function salvar(Usuario $u, Postagem $p, array $dados, ?string $ip = null): Postagem
    {
        $this->exigirEdicao($u, $p);
        $mensagem = $this->html->limpar((string) ($dados['mensagem'] ?? ''), paraGravar: true);
        if (strlen($mensagem) > self::TEXTO_MAX) {
            throw ValidationException::withMessages(['mensagem' => 'O texto ficou grande demais. Envie as imagens pelo botão de imagem (não coladas dentro do texto).']);
        }
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        if (mb_strlen($titulo) > self::TITULO_MAX) {
            throw ValidationException::withMessages(['titulo' => 'O título passa de '.self::TITULO_MAX.' caracteres.']);
        }
        $tag = (int) ($dados['tag'] ?? 0) ?: null;
        if ($tag && ! Tag::query()->ativas()->whereKey($tag)->exists() && (int) $p->TAG !== $tag) {
            throw ValidationException::withMessages(['tag' => 'Escolha um assunto ativo.']);
        }
        $publico = $this->publicoValido($dados);
        $publicada = (int) $p->STATUS === Postagem::PUBLICADA;
        // Cegonha (21/12/2026): assunto "Cegonha" e título "Bem-vindo, Fulano!" quando quem publica não escolhe.
        $cegonha = array_key_exists('cegonha', $dados) ? $dados['cegonha'] : false;
        if (is_array($cegonha)) {
            $tag ??= (int) $this->tagDoAssunto($u, CegonhaIntegra::ASSUNTO, $ip)->ID_TAG;
            if ($titulo === '') {
                $titulo = (string) app(CegonhaIntegra::class)->tituloPadrao($cegonha);
            }
        }

        DB::transaction(function () use ($u, $p, $mensagem, $titulo, $tag, $publico, $publicada, $ip, $cegonha) {
            $antes = ['titulo' => $p->portal?->titulo, 'tag' => $p->TAG, 'mensagem' => $p->MENSAGEM];
            $p->fill(['MENSAGEM' => $mensagem, 'TAG' => $tag]);
            if (! $publicada) {
                $p->DT_POST = now(); // rascunho: data da última edição (como a Intranet)
            }
            $p->save();
            $portal = $this->portal($p);
            $portal->titulo = $titulo !== '' ? $titulo : null;
            $mudou = $antes['titulo'] !== $portal->titulo || (int) $antes['tag'] !== (int) $tag || (string) $antes['mensagem'] !== $mensagem;
            if ($publicada && $mudou) {
                $portal->editado_em = now();
                $portal->editado_por_id = $u->id;
                $this->evento($u, $p, 'editar', [], $ip);
            }
            $portal->save();
            $this->gravarPublico($p, $publico);
            if ($cegonha !== false) {
                app(CegonhaIntegra::class)->gravar($p, $cegonha);
            }
        });

        return $p->fresh(['portal', 'publicos']);
    }

    /** Publica agora ou agenda (data futura). Exige texto, assunto e público. */
    public function publicar(Usuario $u, Postagem $p, ?Carbon $quando = null, ?string $ip = null): Postagem
    {
        $this->exigirEdicao($u, $p);
        $erros = $this->pendencias($p);
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
        if ($quando !== null && $quando->lessThanOrEqualTo(now())) {
            $quando = null; // data passada = publicar agora
        }
        if ($quando !== null && $quando->greaterThan(now()->addYear())) {
            throw ValidationException::withMessages(['publicar_em' => 'Agende para no máximo um ano.']);
        }
        DB::transaction(function () use ($u, $p, $quando, $ip) {
            $momento = $quando ?? now();
            $p->fill(['STATUS' => Postagem::PUBLICADA, 'DT_POST' => $momento, 'DT_DESTAQUE' => $momento])->save();
            $portal = $this->portal($p);
            $portal->fill(['publicar_em' => $quando, 'publicado_em' => now(), 'publicado_por_id' => $u->id])->save();
            $this->evento($u, $p, $quando ? 'agendar' : 'publicar', $quando ? ['publicar_em' => $quando->toIso8601String()] : [], $ip);
        });

        return $p->fresh(['portal', 'publicos']);
    }

    /** Agendada volta a ser rascunho (some do agendamento). A já no ar não volta: edite ou exclua. */
    public function voltarParaRascunho(Usuario $u, Postagem $p, ?string $ip = null): Postagem
    {
        $this->exigirEdicao($u, $p);
        if (! $p->agendada()) {
            throw ValidationException::withMessages(['postagem' => 'Só uma postagem agendada volta para rascunho.']);
        }
        DB::transaction(function () use ($u, $p, $ip) {
            $p->fill(['STATUS' => Postagem::RASCUNHO])->save();
            $this->portal($p)->fill(['publicar_em' => null, 'publicado_em' => null, 'publicado_por_id' => null])->save();
            $this->evento($u, $p, 'voltar_rascunho', [], $ip);
        });

        return $p->fresh(['portal']);
    }

    /** Excluir = STATUS 9 (some do mural; nada é apagado). */
    public function excluir(Usuario $u, Postagem $p, ?string $motivo = null, ?string $ip = null): void
    {
        if (! $this->acesso->podeExcluir($u, $p)) {
            throw new NotFoundHttpException;
        }
        DB::transaction(function () use ($u, $p, $motivo, $ip) {
            $statusAnterior = (int) $p->STATUS;
            $p->fill(['STATUS' => Postagem::EXCLUIDA])->save();
            $this->portal($p)->fill(['excluido_em' => now(), 'excluido_por_id' => $u->id, 'fixado_ate' => null])->save();
            $this->evento($u, $p, 'excluir', ['status_anterior' => $statusAnterior, 'motivo' => $motivo ? Str::limit($motivo, 250) : null], $ip);
        });
    }

    /** Fixar no topo até a data (null = desafixar). Só moderador e postagem publicada. */
    public function fixar(Usuario $u, Postagem $p, ?Carbon $ate, ?string $ip = null): Postagem
    {
        if (! $this->acesso->podeFixar($u, $p)) {
            throw new NotFoundHttpException;
        }
        if ($ate !== null && $ate->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['fixado_ate' => 'Escolha uma data futura para manter fixada.']);
        }
        $this->portal($p)->fill(['fixado_ate' => $ate])->save();
        $this->evento($u, $p, $ate ? 'fixar' : 'desafixar', $ate ? ['ate' => $ate->toIso8601String()] : [], $ip);

        return $p->fresh(['portal']);
    }

    /** Imagem enviada no editor (arrastar, colar ou escolher): recompactada e guardada no disco privado. */
    public function enviarImagem(Usuario $u, Postagem $p, UploadedFile $arquivo): ImagemIntegra
    {
        $this->exigirEdicao($u, $p);
        $tipo = (string) $arquivo->getMimeType();
        if (! isset(self::TIPOS_IMAGEM[$tipo])) {
            throw ValidationException::withMessages(['imagem' => 'Envie uma imagem JPG, PNG, GIF ou WebP.']);
        }
        if ($arquivo->getSize() > (int) config('integra.imagem_max_kb', 10240) * 1024) {
            throw ValidationException::withMessages(['imagem' => 'A imagem passa de '.round(config('integra.imagem_max_kb', 10240) / 1024).' MB.']);
        }
        $conteudo = null;
        if ($tipo !== 'image/gif') { // GIF pode ser animado: fica como veio
            $conteudo = app(AnexosSolicitacao::class)->compactarImagem($arquivo->getRealPath());
        }
        $extensao = $conteudo !== null ? 'jpg' : self::TIPOS_IMAGEM[$tipo];
        $conteudo ??= (string) file_get_contents($arquivo->getRealPath());
        $caminho = trim((string) config('integra.pasta', 'integra'), '/').'/portal/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extensao;
        Storage::disk(config('integra.disco', 'local'))->put($caminho, $conteudo);

        return ImagemIntegra::create([
            'id_post' => $p->ID_POST, 'arquivo' => $caminho, 'nome_original' => Str::limit($arquivo->getClientOriginalName(), 200, ''),
            'tipo' => $extensao === 'jpg' ? 'image/jpeg' : $tipo, 'tamanho' => strlen($conteudo), 'origem' => 'portal',
            'enviado_por_id' => $u->id, 'enviado_em' => now(),
        ]);
    }

    /** O que falta para publicar. @return array<string, string> */
    public function pendencias(Postagem $p): array
    {
        $erros = [];
        if (trim($this->html->texto($p->MENSAGEM, 10)) === '' && ! str_contains((string) $p->MENSAGEM, '<img')) {
            $erros['mensagem'] = 'Escreva o texto da postagem (ou inclua uma imagem).';
        }
        if (! $p->TAG) {
            $erros['tag'] = 'Escolha o assunto.';
        }
        if (! PublicoPostagem::query()->where('id_post', $p->ID_POST)->exists()) {
            $erros['publico'] = 'Escolha quem vê a postagem: Todos ou pelo menos um grupo.';
        }

        return $erros + app(CegonhaIntegra::class)->pendencias($p);
    }

    /**
     * Quantas pessoas ATIVAS veriam com este público (Todos ou a soma sem repetição dos membros dos grupos).
     *
     * @param  list<int>  $grupos
     */
    public function tamanhoDoPublico(bool $todos, array $grupos): int
    {
        if ($todos) {
            return Usuario::query()->where('ativo', true)->count();
        }
        if ($grupos === []) {
            return 0;
        }

        return (int) DB::table('grupo_usuario')->join('usuarios', 'usuarios.id', '=', 'grupo_usuario.usuario_id')
            ->join('grupos', 'grupos.id', '=', 'grupo_usuario.grupo_id')
            ->whereIntegerInRaw('grupo_usuario.grupo_id', $grupos)->where('grupos.ativo', true)->where('usuarios.ativo', true)
            ->distinct()->count('grupo_usuario.usuario_id');
    }

    public function criarTag(Usuario $u, string $nome, ?string $ip = null): Tag
    {
        $this->exigir($this->acesso->podePublicar($u));

        return $this->tagDoAssunto($u, $nome, $ip);
    }

    /** O assunto com esse nome (criado se não existir), sem conferir a permissão: quem chama já conferiu. */
    private function tagDoAssunto(Usuario $u, string $nome, ?string $ip): Tag
    {
        $nome = $this->nomeTag($nome);
        $existente = $this->tagComNome($nome);
        if ($existente) {
            if (! $existente->ativa()) {
                throw ValidationException::withMessages(['nome' => "O assunto \"{$nome}\" existe, mas está desativado. Peça a um moderador para reativar."]);
            }

            return $existente;
        }
        $tag = Tag::create(['NOME_TAG' => $nome, 'DN_USUARIO' => $u->id]);
        EventoIntegra::create(['id_tag' => $tag->ID_TAG, 'acao' => 'criar_tag', 'detalhes' => ['nome' => $nome], 'usuario_id' => $u->id, 'ip' => $ip, 'em' => now()]);

        return $tag;
    }

    public function renomearTag(Usuario $u, Tag $tag, string $nome, ?string $ip = null): Tag
    {
        $this->exigir($this->acesso->podeModerar($u));
        $nome = $this->nomeTag($nome);
        $repetida = $this->tagComNome($nome, exceto: (int) $tag->ID_TAG);
        if ($repetida) {
            throw ValidationException::withMessages(['nome' => "Já existe o assunto \"{$nome}\"."]);
        }
        $antes = $tag->NOME_TAG;
        $tag->fill(['NOME_TAG' => $nome])->save();
        EventoIntegra::create(['id_tag' => $tag->ID_TAG, 'acao' => 'renomear_tag', 'detalhes' => ['de' => $antes, 'para' => $nome], 'usuario_id' => $u->id, 'ip' => $ip, 'em' => now()]);

        return $tag;
    }

    /** Desativar (some da escolha; postagens antigas mantêm) ou reativar. */
    public function alternarTag(Usuario $u, Tag $tag, ?string $ip = null): bool
    {
        $this->exigir($this->acesso->podeModerar($u));
        $ativa = $tag->ativa();
        if ($ativa) {
            TagDesativada::create(['id_tag' => $tag->ID_TAG, 'desativada_em' => now(), 'desativada_por_id' => $u->id]);
        } else {
            TagDesativada::query()->whereKey($tag->ID_TAG)->delete();
        }
        EventoIntegra::create(['id_tag' => $tag->ID_TAG, 'acao' => $ativa ? 'desativar_tag' : 'reativar_tag', 'usuario_id' => $u->id, 'ip' => $ip, 'em' => now()]);

        return ! $ativa;
    }

    /** @return array{todos: bool, grupos: list<int>} */
    private function publicoValido(array $dados): array
    {
        $todos = (bool) ($dados['todos'] ?? false);
        $grupos = array_values(array_unique(array_filter(array_map('intval', (array) ($dados['grupos'] ?? [])), fn ($g) => $g > 0)));
        if (! $todos && $grupos !== []) {
            $validos = DeParaIntegra::gruposEntra()->whereIntegerInRaw('id', $grupos)->pluck('id')->map(fn ($i) => (int) $i)->all();
            if (count($validos) !== count($grupos)) {
                throw ValidationException::withMessages(['grupos' => 'Escolha só grupos do Entra ID ativos.']);
            }
        }

        return ['todos' => $todos, 'grupos' => $todos ? [] : $grupos];
    }

    /** Troca o público (Todos ou os grupos). */
    private function gravarPublico(Postagem $p, array $publico): void
    {
        $desejados = $publico['todos'] ? [null] : $publico['grupos'];
        $atuais = PublicoPostagem::query()->where('id_post', $p->ID_POST)->get();
        foreach ($atuais as $a) {
            if (! in_array($a->grupo_id === null ? null : (int) $a->grupo_id, $desejados, true)) {
                $a->delete();
            }
        }
        $ja = $atuais->map(fn ($a) => $a->grupo_id === null ? null : (int) $a->grupo_id)->all();
        foreach ($desejados as $g) {
            if (! in_array($g, $ja, true)) {
                PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => $g]);
            }
        }
    }

    /** Assunto com o mesmo nome, sem diferença de maiúsculas, acentos em caixa e espaços (comparado em PHP: o SQLite não sobe acentos). */
    private function tagComNome(string $nome, ?int $exceto = null): ?Tag
    {
        $chave = mb_strtoupper(trim($nome));

        return Tag::query()->when($exceto, fn ($q) => $q->whereKeyNot($exceto))->get(['ID_TAG', 'NOME_TAG'])
            ->first(fn ($t) => mb_strtoupper(trim((string) $t->NOME_TAG)) === $chave);
    }

    private function nomeTag(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', ltrim($nome, '# ')) ?? '');
        if ($nome === '') {
            throw ValidationException::withMessages(['nome' => 'Escreva o nome do assunto.']);
        }
        if (mb_strlen($nome) > self::TAG_MAX) {
            throw ValidationException::withMessages(['nome' => 'O nome passa de '.self::TAG_MAX.' caracteres.']);
        }

        return $nome;
    }

    private function portal(Postagem $p): PostagemPortal
    {
        return PostagemPortal::query()->firstOrNew(['id_post' => $p->ID_POST], ['origem' => 'portal', 'avisar_email' => false]);
    }

    private function evento(Usuario $u, Postagem $p, string $acao, array $detalhes, ?string $ip): void
    {
        EventoIntegra::create(['id_post' => $p->ID_POST, 'acao' => $acao, 'detalhes' => $detalhes ?: null, 'usuario_id' => $u->id, 'ip' => $ip, 'em' => now()]);
    }

    private function exigirEdicao(Usuario $u, Postagem $p): void
    {
        if ($this->postagemAutorizada !== null && $this->postagemAutorizada === (int) $p->ID_POST && (int) $p->AUTOR === (int) $u->id) {
            return; // postagem automática em andamento, já autorizada pelo módulo que a pediu
        }
        $this->exigir($this->acesso->podeEditar($u, $p));
    }

    private function exigir(bool $pode): void
    {
        if (! $pode) {
            throw new NotFoundHttpException;
        }
    }
}
