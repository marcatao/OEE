<?php

namespace App\Services\Sugestoes;

use App\Models\Sugestoes\Sugestao;
use App\Models\Usuario;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Support\ModuloAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sugestões e melhorias (pedido do usuário em 12/12/2026) — regra ÚNICA:
 * - todo usuário ATIVO (permissão `sugestoes`, de `oee.permissoes_todos_ativos`, mesmo sem perfil) envia sugestão,
 *   melhoria ou problema, com o módulo, uma imagem opcional (print da tela) e a página de onde veio, e acompanha as suas;
 * - quem tem `sugestoes_gerenciar` (RESTRITA: o Administrador de Tecnologia ou quem recebe num grupo/direto) vê todas,
 *   muda a situação e responde; nada é excluído;
 * - sino (NotificacoesUsuario): quem gerencia é avisado das NOVAS (até alguém mudar a situação); o autor é avisado de cada
 *   resposta ou mudança de situação até abrir a sugestão.
 */
class SugestoesMelhorias
{
    public const TIPOS = ['sugestao' => 'Sugestão', 'melhoria' => 'Melhoria', 'problema' => 'Problema / erro'];

    public const SITUACOES = ['nova' => 'Nova', 'em_analise' => 'Em análise', 'planejada' => 'Planejada', 'feita' => 'Feita',
        'recusada' => 'Não será feita'];

    /** Classe do selo de cada situação (cores do portal.css). */
    public const SELOS = ['nova' => 'info', 'em_analise' => 'alerta', 'planejada' => 'info', 'feita' => 'ok', 'recusada' => 'neutro'];

    public const TITULO_MAX = 150;

    public const DESCRICAO_MAX = 4000;

    public const RESPOSTA_MAX = 4000;

    public const IMAGEM_MAX_KB = 10240;

    private const TIPOS_IMAGEM = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function podeGerenciar(Usuario $u): bool
    {
        return $u->pode('sugestoes_gerenciar');
    }

    /** @return array<string, string> chave => nome dos módulos do portal (+ Portal em geral, Aplicativo e Outro) */
    public function modulos(): array
    {
        $lista = ['geral' => 'Portal em geral'];
        foreach (ModuloAtual::MODULOS as $chave => [$nome]) {
            if ($chave !== 'sugestoes') {
                $lista[$chave] = $nome;
            }
        }

        return $lista + ['aplicativo' => 'Aplicativo (celular)', 'outro' => 'Outro'];
    }

    public function nomeModulo(?string $chave): string
    {
        // Sugestões antigas com os módulos que viraram Recursos Humanos (16/12/2026).
        $antigos = ['cardapio' => 'Cardápio', 'biblioteca' => 'Biblioteca', 'igualdade-salarial' => 'Igualdade Salarial'];

        return $this->modulos()[(string) $chave] ?? $antigos[(string) $chave] ?? ($chave ?: 'Não informado');
    }

    /** @param  array{tipo: string, modulo?: string|null, titulo: string, descricao: string, pagina?: string|null}  $dados */
    public function criar(Usuario $u, array $dados, ?UploadedFile $imagem = null): Sugestao
    {
        $tipo = (string) ($dados['tipo'] ?? '');
        $modulo = (string) ($dados['modulo'] ?? '');
        $titulo = trim((string) ($dados['titulo'] ?? ''));
        $descricao = trim((string) ($dados['descricao'] ?? ''));
        $erros = [];
        if (! isset(self::TIPOS[$tipo])) {
            $erros['tipo'] = 'Escolha o tipo.';
        }
        if ($modulo !== '' && ! isset($this->modulos()[$modulo])) {
            $erros['modulo'] = 'Escolha um módulo da lista.';
        }
        if ($titulo === '') {
            $erros['titulo'] = 'Informe o título.';
        }
        if ($descricao === '') {
            $erros['descricao'] = 'Conte a sua ideia.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        $caminho = $tipoArquivo = null;
        if ($imagem) {
            [$caminho, $tipoArquivo] = $this->guardarImagem($imagem);
        }

        try {
            return Sugestao::create([
                'usuario_id' => $u->id, 'tipo' => $tipo, 'modulo' => $modulo !== '' ? $modulo : null,
                'titulo' => Str::limit($titulo, self::TITULO_MAX, ''), 'descricao' => Str::limit($descricao, self::DESCRICAO_MAX, ''),
                'arquivo' => $caminho, 'arquivo_tipo' => $tipoArquivo, 'pagina' => $this->paginaInterna($dados['pagina'] ?? null),
                'situacao' => 'nova',
            ]);
        } catch (\Throwable $e) {
            if ($caminho) {
                Storage::disk('local')->delete($caminho);
            }

            throw $e;
        }
    }

    /** Quem gerencia muda a situação e/ou responde. Sem mudança = nada gravado (o autor não é avisado à toa). */
    public function responder(Sugestao $s, Usuario $u, string $situacao, ?string $resposta): Sugestao
    {
        if (! $this->podeGerenciar($u)) {
            abort(403);
        }
        if (! isset(self::SITUACOES[$situacao])) {
            throw ValidationException::withMessages(['situacao' => 'Escolha a situação.']);
        }
        $resposta = trim((string) $resposta) !== '' ? Str::limit(trim((string) $resposta), self::RESPOSTA_MAX, '') : null;
        if ($situacao === $s->situacao && $resposta === $s->resposta) {
            return $s;
        }

        return DB::transaction(function () use ($s, $u, $situacao, $resposta) {
            $s->forceFill([
                'situacao' => $situacao, 'resposta' => $resposta, 'respondido_por_id' => $u->id, 'respondido_em' => now(),
            ])->save();

            return $s;
        });
    }

    public function podeVer(Usuario $u, Sugestao $s): bool
    {
        return (int) $s->usuario_id === (int) $u->id || $this->podeGerenciar($u);
    }

    /** O autor abriu a sugestão: a resposta deixa de aparecer no sino. */
    public function marcarLida(Usuario $u, Sugestao $s): void
    {
        if ((int) $s->usuario_id === (int) $u->id && $s->respondido_em && (! $s->autor_leu_em || $s->autor_leu_em->lt($s->respondido_em))) {
            Sugestao::whereKey($s->id)->update(['autor_leu_em' => now()]);
        }
    }

    /** @param  array{situacao?: string|null, tipo?: string|null, busca?: string|null}  $filtros */
    public function consulta(Usuario $u, bool $todas, array $filtros = []): Builder
    {
        $q = Sugestao::query()->with(['autor', 'respondidoPor']);
        if (! ($todas && $this->podeGerenciar($u))) {
            $q->where('usuario_id', $u->id);
        }
        if (isset(self::SITUACOES[(string) ($filtros['situacao'] ?? '')])) {
            $q->where('situacao', $filtros['situacao']);
        }
        if (isset(self::TIPOS[(string) ($filtros['tipo'] ?? '')])) {
            $q->where('tipo', $filtros['tipo']);
        }
        $busca = trim((string) ($filtros['busca'] ?? ''));
        if ($busca !== '') {
            foreach (preg_split('/\s+/', $busca) as $palavra) {
                $termo = '%'.(DB::getDriverName() === 'sqlsrv' ? str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $palavra) : $palavra).'%';
                $q->where(fn ($w) => $w->where('titulo', 'like', $termo)->orWhere('descricao', 'like', $termo)
                    ->orWhereHas('autor', fn ($a) => $a->where('nome', 'like', $termo)));
            }
        }

        return $q->orderByDesc('id');
    }

    /** @return array<string, int> situação => quantidade (todas ou só as do usuário) */
    public function contagens(Usuario $u, bool $todas): array
    {
        $q = Sugestao::query();
        if (! ($todas && $this->podeGerenciar($u))) {
            $q->where('usuario_id', $u->id);
        }
        $por = $q->selectRaw('situacao, count(*) as total')->groupBy('situacao')->pluck('total', 'situacao');

        return collect(self::SITUACOES)->map(fn ($r, $k) => (int) ($por[$k] ?? 0))->all();
    }

    /** Sino de quem gerencia: as NOVAS de outras pessoas. @return Collection<int, Sugestao> */
    public function novasParaGerenciar(Usuario $u): Collection
    {
        if (! $this->podeGerenciar($u)) {
            return collect();
        }

        return Sugestao::query()->with('autor')->where('situacao', 'nova')->where('usuario_id', '<>', $u->id)
            ->orderByDesc('id')->limit(20)->get();
    }

    /** Sino do autor: respostas/mudanças de situação que ele ainda não abriu. @return Collection<int, Sugestao> */
    public function respostasNaoLidas(Usuario $u): Collection
    {
        return Sugestao::query()->where('usuario_id', $u->id)->whereNotNull('respondido_em')
            ->where(fn ($q) => $q->whereNull('autor_leu_em')->orWhereColumn('autor_leu_em', '<', 'respondido_em'))
            ->orderByDesc('respondido_em')->limit(20)->get();
    }

    /** @return array{0: string, 1: string} caminho no disco e tipo */
    private function guardarImagem(UploadedFile $imagem): array
    {
        $tipo = (string) $imagem->getMimeType();
        if (! isset(self::TIPOS_IMAGEM[$tipo])) {
            throw ValidationException::withMessages(['imagem' => 'Envie uma imagem JPG, PNG, GIF ou WebP.']);
        }
        if ($imagem->getSize() > self::IMAGEM_MAX_KB * 1024) {
            throw ValidationException::withMessages(['imagem' => 'A imagem passa de '.round(self::IMAGEM_MAX_KB / 1024).' MB.']);
        }
        $conteudo = $tipo !== 'image/gif' ? app(AnexosSolicitacao::class)->compactarImagem($imagem->getRealPath()) : null;
        $extensao = $conteudo !== null ? 'jpg' : self::TIPOS_IMAGEM[$tipo];
        $conteudo ??= (string) file_get_contents($imagem->getRealPath());
        $caminho = 'sugestoes/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extensao;
        Storage::disk('local')->put($caminho, $conteudo);

        return [$caminho, $extensao === 'jpg' ? 'image/jpeg' : $tipo];
    }

    /** Só endereço do próprio portal (caminho), nunca de fora. */
    private function paginaInterna(?string $pagina): ?string
    {
        $caminho = (string) parse_url((string) $pagina, PHP_URL_PATH);
        $consulta = (string) parse_url((string) $pagina, PHP_URL_QUERY);
        if ($caminho === '' || ! str_starts_with($caminho, '/oee')) {
            return null;
        }

        return Str::limit($caminho.($consulta !== '' ? '?'.$consulta : ''), 300, '');
    }
}
