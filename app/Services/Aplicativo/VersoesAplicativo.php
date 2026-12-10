<?php

namespace App\Services\Aplicativo;

use App\Models\VersaoAplicativo;
use App\Support\LeitorApk;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Atualização do aplicativo pelo portal: o administrador publica o APK (a versão é lida do próprio arquivo), o app
 * pergunta a versão mais nova (/api/app/versao), baixa o APK pelo portal (/api/app/versao/apk) e pede a instalação.
 * O APK fica no disco "local" (storage/app/private/aplicativo), nunca na pasta pública.
 */
class VersoesAplicativo
{
    public const PASTA = 'aplicativo';

    public function publicar(UploadedFile $arquivo, bool $obrigatoria, ?string $observacao): VersaoAplicativo
    {
        return $this->publicarArquivo($arquivo->getRealPath(), $obrigatoria, $observacao);
    }

    /**
     * Publica o APK de um caminho no servidor (upload da tela ou o APK do repositório, `publicarDoRepositorio`). A versão
     * vem do próprio arquivo; o arquivo é COPIADO para o disco "local" (o original fica onde está).
     */
    public function publicarArquivo(string $caminho, bool $obrigatoria, ?string $observacao): VersaoAplicativo
    {
        try {
            $apk = LeitorApk::ler($caminho);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['apk' => $e->getMessage()]);
        }
        $pacote = (string) config('oee.app.pacote', 'br.com.alumbra.oee');
        if ($apk['pacote'] !== $pacote) {
            throw ValidationException::withMessages(['apk' => "Este APK é de outro aplicativo ({$apk['pacote']}), não do {$pacote}."]);
        }
        if ($apk['codigo'] <= 0 || $apk['nome'] === '') {
            throw ValidationException::withMessages(['apk' => 'O APK não informa a versão.']);
        }
        $existente = VersaoAplicativo::withoutGlobalScopes()->where('codigo', $apk['codigo'])->first();
        if ($existente) {
            throw ValidationException::withMessages(['apk' => "A versão {$existente->nome} (build {$existente->codigo}) já foi publicada."]);
        }

        $versao = new VersaoAplicativo(['codigo' => $apk['codigo'], 'nome' => $apk['nome']]);
        $destino = Storage::disk('local')->putFileAs(self::PASTA, new File($caminho), $versao->nomeArquivo());
        if ($destino === false) {
            throw ValidationException::withMessages(['apk' => 'Não foi possível gravar o arquivo no servidor.']);
        }
        $versao->fill([
            'arquivo' => $destino,
            'tamanho' => (int) filesize($caminho),
            'sha256' => hash_file('sha256', $caminho),
            'obrigatoria' => $obrigatoria,
            'ativo' => true,
            'observacao' => $observacao !== null && trim($observacao) !== '' ? trim($observacao) : null,
            'unidade' => 'ambos',
        ])->save();

        return $versao;
    }

    /**
     * Publicação AUTOMÁTICA (pedido do usuário em 10/12/2026): o APK gerado vai para `oee.app.apk_repositorio`
     * (app-movel/apk/oee-alumbra.apk, copiado pelo Gradle no assembleRelease) e chega ao servidor com o código. Se o
     * build dele é MAIOR que todos os publicados, ele é publicado como versão ATIVA e OBRIGATÓRIA, com o texto da versão
     * tirado do app-movel/VERSOES.md. Build já publicado (ou menor) não faz nada. Roda pelo agendador a cada minuto
     * (comando aplicativo:publicar-repositorio); o arquivo só é lido de novo quando muda (tamanho + data).
     *
     * @return VersaoAplicativo|null a versão publicada agora; null = nada novo
     */
    public function publicarDoRepositorio(bool $forcar = false): ?VersaoAplicativo
    {
        $caminho = base_path((string) config('oee.app.apk_repositorio', 'app-movel/apk/oee-alumbra.apk'));
        if (! is_file($caminho)) {
            return null;
        }
        clearstatcache(true, $caminho);
        $assinatura = filesize($caminho).'-'.filemtime($caminho);
        if (! $forcar && Cache::get('aplicativo.repositorio.visto') === $assinatura) {
            return null; // o mesmo arquivo da última conferência
        }
        try {
            $apk = LeitorApk::ler($caminho);
        } catch (RuntimeException $e) {
            Log::warning('Aplicativo: o APK do repositório não pôde ser lido', ['arquivo' => $caminho, 'erro' => $e->getMessage()]);
            Cache::forever('aplicativo.repositorio.visto', $assinatura);

            return null;
        }
        $maior = (int) VersaoAplicativo::withoutGlobalScopes()->max('codigo');
        if ($apk['codigo'] <= $maior) {
            Cache::forever('aplicativo.repositorio.visto', $assinatura);

            return null; // já publicado (pela tela ou antes) ou mais velho que o publicado
        }
        $versao = Cache::lock('aplicativo-publicar-repositorio', 120)->get(function () use ($caminho, $apk) {
            if (VersaoAplicativo::withoutGlobalScopes()->where('codigo', $apk['codigo'])->exists()) {
                return null;
            }

            return $this->publicarArquivo($caminho, true, $this->notasDaVersao($apk['nome'], $apk['codigo']));
        });
        Cache::forever('aplicativo.repositorio.visto', $assinatura);
        if ($versao) {
            Log::info('Aplicativo: versão publicada automaticamente do repositório', ['versao' => $versao->nome, 'build' => $versao->codigo]);
        }

        return $versao ?: null;
    }

    /**
     * Texto da versão para o celular: a seção "## <nome> (build <código>)" do app-movel/VERSOES.md, sem as marcas do
     * Markdown, até 1000 caracteres. Sem a seção, um texto padrão.
     */
    public function notasDaVersao(string $nome, int $codigo): string
    {
        $arquivo = base_path('app-movel/VERSOES.md');
        $texto = is_file($arquivo) ? (string) file_get_contents($arquivo) : '';
        $padrao = "Versão {$nome} (build {$codigo}), publicada automaticamente.";
        if (! preg_match('/^##\s+'.preg_quote($nome, '/').'\s+\(build\s+'.$codigo.'\)\s*$(.*?)(?=^##\s|\z)/ms', $texto, $m)) {
            return $padrao;
        }
        $limpo = trim(preg_replace(['/\*\*|`/', '/[ \t]*\r?\n[ \t]+/', '/\n{2,}/'], ['', ' ', "\n"], $m[1]));

        return $limpo === '' ? $padrao : Str::limit($limpo, 1000, '…');
    }

    /** A versão mais nova oferecida ao app (ativa e com o arquivo no servidor). */
    public function atual(): ?VersaoAplicativo
    {
        return VersaoAplicativo::withoutGlobalScopes()->ativas()->orderByDesc('codigo')->get()
            ->first(fn (VersaoAplicativo $v) => Storage::disk('local')->exists($v->arquivo));
    }

    /** Build mínimo exigido: a maior versão ativa marcada como obrigatória (0 = nenhuma). */
    public function minimaObrigatoria(): int
    {
        return (int) VersaoAplicativo::withoutGlobalScopes()->ativas()->where('obrigatoria', true)->max('codigo');
    }

    /** Resposta de /api/app/versao para o build instalado no celular. */
    public function paraOApp(?int $instalado): array
    {
        $atual = $this->atual();
        $minima = min($this->minimaObrigatoria(), $atual?->codigo ?? 0);

        return [
            'atual' => $atual ? [
                'codigo' => $atual->codigo,
                'nome' => $atual->nome,
                'tamanho' => $atual->tamanho,
                'sha256' => $atual->sha256,
                'observacao' => $atual->observacao,
                'publicada_em' => $atual->criado_em?->toIso8601String(),
            ] : null,
            'minima' => $minima,
            'tem_nova' => $atual !== null && $instalado !== null && $atual->codigo > $instalado,
            'obrigatoria' => $instalado !== null && $instalado < $minima,
        ];
    }
}
